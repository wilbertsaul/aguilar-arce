<?php

namespace App\Services\Pos;

use App\Models\Abono;
use App\Models\Caja;
use App\Models\CajaMovimiento;
use App\Models\CajaTurno;
use App\Models\Devolucion;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turnos de caja: apertura con monto inicial, ingresos y egresos con motivo,
 * y cierre con conteo por medio de pago. Un turno cerrado no se edita.
 */
class CajaService
{
    /** Cajas activas de la empresa; si no tiene ninguna, crea "Caja 1". */
    public function cajas(Empresa $empresa)
    {
        if (! $empresa->cajas()->exists()) {
            $empresa->cajas()->firstOrCreate(['nombre' => 'Caja 1']);
        }

        return $empresa->cajas()->where('activa', true)->orderBy('nombre')->get();
    }

    /** Turno abierto del usuario en la empresa, si tiene uno. */
    public function turnoDe(Empresa $empresa, User $user): ?CajaTurno
    {
        return CajaTurno::where('empresa_id', $empresa->id)->where('user_id', $user->id)->whereNull('cerrado_at')->with('caja')->first();
    }

    public function abrir(Empresa $empresa, User $user, int $cajaId, float $montoInicial): CajaTurno
    {
        if (! $user->puede('vender', $empresa)) {
            $this->fallar('caja', 'Tu usuario no puede usar la caja de esta empresa.');
        }
        if ($montoInicial < 0 || $montoInicial > 1000000) {
            $this->fallar('monto', 'Ingresa un monto inicial válido.');
        }

        $caja = $empresa->cajas()->where('activa', true)->find($cajaId) ?? $this->fallar('caja', 'Elige una caja.');

        if ($this->turnoDe($empresa, $user)) {
            $this->fallar('caja', 'Ya tienes una caja abierta en esta empresa.');
        }

        try {
            return CajaTurno::create([
                'empresa_id' => $empresa->id, 'caja_id' => $caja->id, 'user_id' => $user->id, 'abierta_caja_id' => $caja->id,
                'monto_inicial' => round($montoInicial, 2), 'abierto_at' => now(),
            ]);
        } catch (QueryException) {
            // La base impide dos turnos abiertos en la misma caja.
            $this->fallar('caja', "{$caja->nombre} ya está abierta por otro usuario.");
        }
    }

    public function movimiento(CajaTurno $turno, User $user, string $tipo, float $monto, string $motivo): CajaMovimiento
    {
        if (! $turno->abierto()) {
            $this->fallar('monto', 'El turno ya está cerrado.');
        }
        if (! in_array($tipo, ['ingreso', 'egreso'], true) || $monto <= 0 || $monto > 1000000) {
            $this->fallar('monto', 'Ingresa un monto mayor que cero.');
        }
        if (trim($motivo) === '') {
            $this->fallar('motivo', 'Indica el motivo.');
        }
        if ($tipo === 'egreso' && $monto > ($this->esperado($turno)['efectivo'] ?? 0) + 0.001) {
            $this->fallar('monto', 'No hay tanto efectivo en la caja.');
        }

        return CajaMovimiento::create([
            'empresa_id' => $turno->empresa_id, 'turno_id' => $turno->id, 'user_id' => $user->id,
            'tipo' => $tipo, 'monto' => round($monto, 2), 'motivo' => mb_substr(trim($motivo), 0, 200),
        ]);
    }

    /**
     * Lo que debería haber por medio de pago. Efectivo: apertura + ventas en
     * efectivo + ingresos − egresos (el vuelto ya está descontado del pago).
     * Los reembolsos de devoluciones restan en el turno en que se pagaron, por eso
     * las ventas anuladas no se quitan aquí (se contarían dos veces).
     *
     * @return array<string, float>
     */
    public function esperado(CajaTurno $turno): array
    {
        $esperado = array_fill_keys(array_keys(CajaTurno::MEDIOS), 0.0);
        $pagos = $turno->pagos()->selectRaw('medio, sum(monto) as total')->groupBy('medio')->pluck('total', 'medio');

        foreach ($pagos as $medio => $total) {
            $esperado[$medio] = round((float) $total, 2);
        }

        // Abonos de ventas al crédito cobrados en este turno.
        $abonos = Abono::where('turno_id', $turno->id)->selectRaw('medio, sum(monto) as total')->groupBy('medio')->pluck('total', 'medio');
        foreach ($abonos as $medio => $total) {
            $esperado[$medio] = round(($esperado[$medio] ?? 0) + (float) $total, 2);
        }

        $reembolsos = Devolucion::where('turno_id', $turno->id)->whereNotNull('medio')->selectRaw('medio, sum(reembolso) as total')->groupBy('medio')->pluck('total', 'medio');
        foreach ($reembolsos as $medio => $total) {
            $esperado[$medio] = round(($esperado[$medio] ?? 0) - (float) $total, 2);
        }

        $mov = $turno->movimientos()->selectRaw('tipo, sum(monto) as total')->groupBy('tipo')->pluck('total', 'tipo');
        $esperado['efectivo'] = round($turno->monto_inicial + $esperado['efectivo'] + (float) ($mov['ingreso'] ?? 0) - (float) ($mov['egreso'] ?? 0), 2);

        return $esperado;
    }

    /** @param  array<string, float|string|null>  $contado */
    public function cerrar(CajaTurno $turno, User $user, array $contado, ?string $observacion = null): CajaTurno
    {
        if ($turno->user_id !== $user->id) {
            $this->fallar('caja', 'Solo quien abrió la caja puede cerrarla.');
        }

        return DB::transaction(function () use ($turno, $user, $contado, $observacion) {
            $t = CajaTurno::whereKey($turno->id)->lockForUpdate()->firstOrFail();
            if (! $t->abierto()) {
                $this->fallar('caja', 'El turno ya está cerrado.');
            }

            $esperado = $this->esperado($t);
            $conteo = [];
            foreach (array_keys(CajaTurno::MEDIOS) as $medio) {
                $v = $contado[$medio] ?? null;
                if ($v !== null && $v !== '' && (! is_numeric($v) || $v < 0)) {
                    $this->fallar("contado.{$medio}", 'Ingresa un monto válido.');
                }
                // Si no se cuenta un medio, se toma lo esperado (útil para Yape o tarjeta).
                $conteo[$medio] = $v === null || $v === '' ? $esperado[$medio] : round((float) $v, 2);
            }

            $t->update([
                'abierta_caja_id' => null, 'cerrado_at' => now(), 'cerrado_por' => $user->id,
                'esperado' => $esperado, 'contado' => $conteo,
                'diferencia' => round(array_sum($conteo) - array_sum($esperado), 2),
                'observacion' => $observacion ? mb_substr(trim($observacion), 0, 500) : null,
            ]);

            return $t;
        });
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
