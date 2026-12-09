<?php

namespace App\Http\Controllers;

use App\Jobs\EmitirComprobanteByt;
use App\Models\Pedido;
use App\Models\Plan;
use App\Models\User;
use App\Services\Culqi\CulqiRechazo;
use App\Services\Culqi\CulqiService;
use App\Services\SuscripcionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pagos con Culqi (tarjeta / Yape) en dos pasos:
 *  1. POST /pagos/pedido  → crea el pedido y devuelve lo que necesita el
 *     Checkout Custom de Culqi en el navegador (monto, si se permite Yape).
 *  2. POST /pagos/cobrar  → recibe el token de Culqi, crea el cargo y, si
 *     Culqi lo aprueba, activa el plan en el mismo request.
 */
class PagoController extends Controller
{
    public function __construct(
        private readonly CulqiService $culqi,
        private readonly SuscripcionService $suscripcionService,
    ) {}

    public function crearPedido(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $v = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:planes,id'],
        ]);

        $plan = Plan::find($v['plan_id']);

        if (! $plan || ! $plan->activo) {
            return response()->json(['ok' => false, 'mensaje' => 'El plan solicitado no está disponible.'], 404);
        }

        if ($plan->esPrueba()) {
            return response()->json(['ok' => false, 'mensaje' => 'La prueba gratuita no se paga: actívala desde Plan y pagos.'], 422);
        }

        $cuenta = null;

        if ($plan->esFacturacion()) {
            $cuenta = $user->cuenta();

            if ($cuenta?->interna) {
                return response()->json(['ok' => false, 'mensaje' => 'La cuenta interna de BYT SOLUTION no lleva planes.'], 422);
            }
            if (! $cuenta || $user->rolEnCuenta() !== 'dueno') {
                return response()->json(['ok' => false, 'mensaje' => 'Solo el dueño de la cuenta puede pagar el plan.'], 403);
            }
            if (! $user->hasVerifiedEmail()) {
                return response()->json(['ok' => false, 'mensaje' => 'Primero verifica tu correo electrónico.'], 403);
            }
            if ($cuenta->estaSuspendida()) {
                return response()->json(['ok' => false, 'mensaje' => 'Tu cuenta está suspendida. Contáctanos.'], 403);
            }
        } elseif (! $user->esCliente()) {
            return response()->json(['ok' => false, 'mensaje' => 'Solo clientes autenticados pueden comprar.'], 403);
        }

        if (! $this->culqi->isConfigured()) {
            return response()->json(['ok' => false, 'mensaje' => 'Los pagos en línea no están disponibles en este momento. Contáctanos.'], 503);
        }

        $monto = (int) round((float) $plan->precio * 100);

        if ($monto <= 0) {
            return response()->json(['ok' => false, 'mensaje' => 'El plan no tiene un precio válido.'], 422);
        }

        $pedido = Pedido::create([
            'user_id' => $user->id,
            'cuenta_id' => $cuenta?->id,
            'plan_id' => $plan->id,
            'monto' => $plan->precio,
            'moneda' => 'PEN',
            'estado' => 'pendiente',
        ]);

        return response()->json([
            'ok' => true,
            'pedido_id' => $pedido->id,
            'public_key' => $this->culqi->publicKey(),
            'monto' => $monto,
            'titulo' => 'BYT SOLUTION',
            'descripcion' => 'Plan '.$plan->nombre.' ('.$plan->periodicidad.')',
            'email' => $user->email,
            'yape' => $this->culqi->permiteYape($monto),
        ]);
    }

    public function cobrar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $v = $request->validate([
            'pedido_id' => ['required', 'integer'],
            'token' => ['required', 'string', 'max:100'],
        ]);

        // Reserva el pedido: un mismo pedido solo se cobra una vez aunque
        // lleguen dos envíos (doble clic, reintento del navegador).
        $pedido = DB::transaction(function () use ($v, $user) {
            $fila = Pedido::whereKey($v['pedido_id'])
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $fila || $fila->estado !== 'pendiente') {
                return null;
            }

            $fila->update(['estado' => 'procesando']);

            return $fila;
        });

        if (! $pedido) {
            return response()->json(['ok' => false, 'mensaje' => 'Este pedido ya fue procesado o no existe. Recarga la página.'], 409);
        }

        try {
            $cargo = $this->culqi->cobrar(
                (int) round((float) $pedido->monto * 100),
                $v['token'],
                $user->email,
                'BYT SOLUTION - '.$pedido->plan?->nombre,
                ['pedido_id' => $pedido->id],
            );
        } catch (CulqiRechazo $e) {
            // Rechazo definitivo: el cliente puede reintentar con otro medio.
            $pedido->update(['estado' => 'pendiente', 'notas' => mb_substr($e->detalle ?: $e->getMessage(), 0, 500)]);

            return response()->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            // No sabemos si Culqi cobró (timeout, red): queda "procesando"
            // para revisión manual en el panel de Culqi; no se reintenta solo.
            report($e);
            $pedido->update(['notas' => mb_substr('Sin respuesta de Culqi: '.$e->getMessage(), 0, 500)]);

            return response()->json([
                'ok' => false,
                'mensaje' => 'No pudimos confirmar el pago. No vuelvas a pagar: revisaremos tu pedido #'.$pedido->id.' y te contactaremos.',
            ], 502);
        }

        try {
            $this->activar($pedido, $cargo);
        } catch (Throwable $e) {
            // Culqi ya cobró: se guarda el cargo para activar a mano.
            report($e);
            $pedido->update(['referencia' => $cargo['id'], 'metodo' => $cargo['metodo'], 'notas' => 'Cobrado; falló la activación: '.mb_substr($e->getMessage(), 0, 300)]);

            return response()->json([
                'ok' => false,
                'mensaje' => 'Recibimos tu pago, pero no pudimos activar el plan automáticamente. Lo activaremos a la brevedad (pedido #'.$pedido->id.').',
            ], 500);
        }

        return response()->json([
            'ok' => true,
            'mensaje' => 'Pago aprobado. Tu plan está activo.',
            'redirect' => $pedido->cuenta_id ? route('app.inicio') : route('cliente.panel'),
        ]);
    }

    /**
     * La confirmación del pago llega en la respuesta del cargo (cobrar()).
     * El webhook solo se registra y se responde 200 para que Culqi no reintente:
     * su contenido no es de confiar (cualquiera puede llamar a esta URL).
     */
    public function webhook(Request $request): JsonResponse
    {
        Log::info('Webhook Culqi recibido (sin acción).', [
            'tipo' => $request->input('type'),
            'objeto' => $request->input('object'),
        ]);

        return response()->json(['status' => 'ok']);
    }

    /**
     * Marca el pedido como pagado y activa la suscripción (una sola vez).
     */
    private function activar(Pedido $pedido, array $cargo): void
    {
        DB::transaction(function () use ($pedido, $cargo) {
            $fila = Pedido::whereKey($pedido->id)->lockForUpdate()->first();

            if (! $fila || $fila->estado === 'pagado') {
                return;
            }

            $fila->update([
                'estado' => 'pagado',
                'referencia' => $cargo['id'],
                'metodo' => $cargo['metodo'],
                'data' => $cargo['respuesta'],
                // El comprobante de BYT SOLUTION se emite cuando se active esa función.
                'comprobante_estado' => 'pendiente',
            ]);

            $suscripcion = $this->suscripcionService->activar(
                $fila->user_id,
                $fila->plan_id,
                $fila->plan?->periodicidad,
                $fila->cuenta_id,
            );

            if ($suscripcion) {
                $fila->update(['suscripcion_id' => $suscripcion->id]);
            }
        });

        $pedido->refresh();

        // Comprobante de BYT SOLUTION: aparte de la activación, nunca la bloquea.
        if ($pedido->estado === 'pagado' && $pedido->comprobante_estado === 'pendiente') {
            EmitirComprobanteByt::dispatch($pedido->id);
        }
    }
}
