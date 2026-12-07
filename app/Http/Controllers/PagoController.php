<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Models\Plan;
use App\Services\Culqi\CulqiService;
use App\Services\SuscripcionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PagoController extends Controller
{
    public function __construct(
        private readonly CulqiService $culqi,
        private readonly SuscripcionService $suscripcionService,
    ) {
    }

    /**
     * Crear el checkout de pago (Culqi: Yape / tarjeta) para un plan.
     */
    public function crearCheckout(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof \App\Models\User || ! $user->esCliente()) {
            return response()->json(['ok' => false, 'mensaje' => 'Solo clientes autenticados pueden comprar.'], 403);
        }

        $v = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:planes,id'],
        ]);

        /** @var Plan $plan */
        $plan = Plan::find($v['plan_id']);

        if (! $plan || ! $plan->activo) {
            return response()->json(['ok' => false, 'mensaje' => 'El plan solicitado no está disponible.'], 404);
        }

        $monto = (int) round((float) $plan->precio * 100); // centavos (PEN)

        if ($monto <= 0 || $monto > $this->culqi->montoLimite()) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'El monto del plan supera el tope de pago de Yape (S/ 2.000).',
            ], 422);
        }

        $pedido = Pedido::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'monto' => $plan->precio,
            'moneda' => 'PEN',
            'estado' => 'pendiente',
        ]);

        $returnUrl = route('pagos.retorno', ['pedido' => $pedido->id]);

        try {
            $checkout = $this->culqi->crearCheckout(
                $monto,
                'Paquete '.$plan->nombre.' - BYT SOLUTION',
                $returnUrl,
                [
                    'ruc' => $user->ruc,
                    'names' => $user->name,
                    'email' => $user->email,
                ]
            );
        } catch (\Throwable $e) {
            $pedido->update(['estado' => 'fallido', 'notas' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'mensaje' => 'No se pudo iniciar el checkout con Culqi: '.$e->getMessage(),
            ], 502);
        }

        $pedido->update(['referencia' => $checkout['id']]);

        return response()->json([
            'ok' => true,
            'pedido_id' => $pedido->id,
            'checkout_id' => $checkout['id'],
            'token' => $checkout['token'],
            'url' => $checkout['url'],
            'monto' => $monto,
            'estado' => $checkout['status'] ?? 'pending',
        ]);
    }

    /**
     * Retorno del checkout de Culqi (redireccion del navegador).
     */
    public function retorno(Request $request)
    {
        $pedidoId = (int) ($request->query('pedido') ?? $request->query('id') ?? 0);
        $transactionId = (string) ($request->query('transaction') ?? $request->query('checkout_id') ?? '');

        $pedido = Pedido::query()
            ->where('user_id', $request->user()->id)
            ->where(function ($q) use ($pedidoId, $transactionId) {
                if ($pedidoId > 0) {
                    $q->where('id', $pedidoId);
                }
                if (filled($transactionId)) {
                    $q->orWhere('referencia', $transactionId);
                }
            })
            ->first();

        if (! $pedido) {
            return redirect()->route('cliente.panel')->with('error', 'No encontramos el pedido de pago correspondiente.');
        }

        if ($pedido->estado !== 'pagado') {
            $status = 'pending';
            try {
                $status = strtolower($this->culqi->estadoTransaccion((string) $pedido->referencia));
            } catch (\Throwable $e) {
                $status = 'pending';
            }

            if ($status === 'approved') {
                $this->activar($pedido);
            } else {
                return redirect()->route('cliente.panel')
                    ->with('error', 'El pago está pendiente de confirmación. Te activamos el acceso apenas se confirme el pago.');
            }
        }

        if ($pedido->estado === 'pagado') {
            return redirect()->route('cliente.panel')->with('status', 'Pago aprobado · Suscripción activada.');
        }

        return redirect()->route('cliente.panel');
    }

    /**
     * Webhook de Culqi (notificaciones de pago).
     */
    public function webhook(Request $request): JsonResponse
    {
        // El contenido del webhook NO es de confiar: cualquiera puede llamar a
        // esta URL. Solo se usa para ubicar el pedido; el estado real del pago
        // se confirma siempre consultando la API de Culqi.
        $payload = $request->json('data', $request->all());
        $payload = is_array($payload) ? $payload : [];

        $transactionId = (string) (
            $payload['id']
            ?? $payload['transaction_id']
            ?? $payload['charge']['id']
            ?? $request->input('id')
            ?? $request->input('transaction_id')
            ?? ''
        );

        if (blank($transactionId)) {
            return response()->json(['status' => 'ok', 'procesado' => false]);
        }

        // Solo por referencia de Culqi (nunca por el id interno del pedido).
        $pedido = Pedido::where('referencia', $transactionId)->first();

        if (! $pedido || $pedido->estado === 'pagado') {
            return response()->json(['status' => 'ok', 'procesado' => false]);
        }

        try {
            $status = strtolower($this->culqi->estadoTransaccion((string) $pedido->referencia));
        } catch (\Throwable $e) {
            report($e);

            // 5xx para que Culqi reintente la notificación más tarde.
            return response()->json(['status' => 'error', 'procesado' => false], 503);
        }

        if ($status !== 'approved') {
            return response()->json(['status' => 'ok', 'procesado' => false]);
        }

        $this->activar($pedido);

        return response()->json(['status' => 'ok', 'procesado' => true]);
    }

    /**
     * Marca el pedido como pagado y activa la suscripción.
     */
    private function activar(Pedido $pedido): void
    {
        // Retorno y webhook pueden llegar a la vez: se bloquea la fila para
        // activar la suscripción una sola vez.
        DB::transaction(function () use ($pedido) {
            $fila = Pedido::whereKey($pedido->id)->lockForUpdate()->first();

            if (! $fila || $fila->estado === 'pagado') {
                return;
            }

            $fila->update([
                'estado' => 'pagado',
                'metodo' => $fila->metodo ?: 'culqi',
            ]);

            $suscripcion = $this->suscripcionService->activar(
                $fila->user_id,
                $fila->plan_id,
                $fila->plan?->periodicidad
            );

            if ($suscripcion) {
                $fila->update(['suscripcion_id' => $suscripcion->id]);
            }
        });

        $pedido->refresh();
    }
}
