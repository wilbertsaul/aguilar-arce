<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Models\Plan;
use App\Services\Culqi\CulqiService;
use App\Services\SuscripcionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        $payload = $request->json('data', $request->all());

        $transactionId = (string) (
            $payload['id']
            ?? $payload['transaction_id']
            ?? $payload['charge']['id']
            ?? $request->input('id')
            ?? $request->input('transaction_id')
            ?? ''
        );

        $status = strtolower((string) ($payload['status'] ?? 'approved'));

        if ($status === 'approved' && filled($transactionId)) {
            $pedido = Pedido::where('referencia', $transactionId)->first()
                ?? Pedido::where('id', (int) $transactionId)->first();

            if ($pedido) {
                $this->activar($pedido);
            }
        }

        return response()->json(['status' => 'ok', 'procesado' => true]);
    }

    /**
     * Marca el pedido como pagado y activa la suscripción.
     */
    private function activar(Pedido $pedido): void
    {
        if ($pedido->estado === 'pagado') {
            return;
        }

        $pedido->update([
            'estado' => 'pagado',
            'metodo' => $pedido->metodo ?: 'culqi',
        ]);

        $suscripcion = $this->suscripcionService->activar(
            $pedido->user_id,
            $pedido->plan_id,
            $pedido->plan?->periodicidad
        );

        if ($suscripcion) {
            $pedido->update(['suscripcion_id' => $suscripcion->id]);
        }
    }
}
