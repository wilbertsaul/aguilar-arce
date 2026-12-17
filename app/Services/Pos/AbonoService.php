<?php

namespace App\Services\Pos;

use App\Models\Abono;
use App\Models\CajaTurno;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Abonos de ventas al crédito. Entran a la caja abierta de quien los registra. */
class AbonoService
{
    public function __construct(private readonly CajaService $cajas) {}

    public function registrar(Venta $venta, User $user, string $medio, float $monto, ?string $operacion = null): Abono
    {
        $empresa = $venta->empresa;
        if (! $user->puede('vender', $empresa)) {
            $this->fallar('abono', 'Tu usuario no puede cobrar en esta empresa.');
        }
        $turno = $this->cajas->turnoDe($empresa, $user) ?? $this->fallar('abono', 'Abre tu caja para registrar el abono.');
        if (! array_key_exists($medio, CajaTurno::MEDIOS)) {
            $this->fallar('medio', 'Elige el medio de pago.');
        }
        $monto = round($monto, 2);

        return DB::transaction(function () use ($venta, $user, $medio, $monto, $operacion, $turno) {
            $v = Venta::whereKey($venta->id)->lockForUpdate()->firstOrFail();
            if ($v->forma_pago !== 'credito' || $v->estado === 'anulada') {
                $this->fallar('abono', 'Solo se abona a ventas al crédito vigentes.');
            }
            if ($monto <= 0 || $monto > $v->saldo + 0.001) {
                $this->fallar('monto', 'El abono debe ser mayor que cero y no superar el saldo (S/ '.number_format($v->saldo, 2).').');
            }

            $abono = Abono::create([
                'empresa_id' => $v->empresa_id, 'venta_id' => $v->id, 'turno_id' => $turno->id, 'user_id' => $user->id,
                'medio' => $medio, 'monto' => $monto,
                'operacion' => filled($operacion) ? mb_substr(trim($operacion), 0, 40) : null,
            ]);
            $v->update(['saldo' => round($v->saldo - $monto, 2), 'pagado' => round($v->pagado + $monto, 2)]);

            return $abono;
        });
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
