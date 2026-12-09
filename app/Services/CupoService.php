<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Plan;
use App\Models\Suscripcion;
use App\Models\SuscripcionCupo;

/**
 * Cupos mensuales de los planes de facturación (comprobantes, consultas DNI/RUC
 * y descargas de compras). Los planes anuales renuevan cupos cada mes.
 *
 * El consumo es atómico: un UPDATE condicionado evita pasarse del cupo aunque
 * lleguen varias peticiones a la vez.
 */
class CupoService
{
    public function periodoActual(): string
    {
        return now()->format('Y-m');
    }

    /**
     * Clave del periodo de cupos: el mes en curso, salvo en la prueba gratuita,
     * cuyos cupos valen para toda la prueba aunque cambie el mes.
     */
    public function periodoDe(Suscripcion $suscripcion): string
    {
        return $suscripcion->plan()->first()?->esPrueba() ? Plan::PERIODICIDAD_PRUEBA : $this->periodoActual();
    }

    /**
     * Consume $cantidad del recurso. Devuelve false si la cuenta no tiene plan
     * vigente o no le alcanza el cupo del mes.
     */
    public function consumir(Cuenta $cuenta, string $recurso, int $cantidad = 1): bool
    {
        $suscripcion = $cuenta->estaSuspendida() ? null : $cuenta->suscripcionVigente();

        if (! $suscripcion || $cantidad < 1) {
            return false;
        }

        $fila = $this->fila($suscripcion, $recurso);

        return SuscripcionCupo::whereKey($fila->id)
            ->whereRaw('usado + ? <= incluido', [$cantidad])
            ->increment('usado', $cantidad) > 0;
    }

    /** Devuelve cupo (p. ej. si la operación no llegó a realizarse). */
    public function devolver(Cuenta $cuenta, string $recurso, int $cantidad = 1): void
    {
        $suscripcion = $cuenta->suscripcionVigente();

        if (! $suscripcion) {
            return;
        }

        SuscripcionCupo::where('suscripcion_id', $suscripcion->id)
            ->where('recurso', $recurso)
            ->where('periodo', $this->periodoDe($suscripcion))
            ->where('usado', '>=', $cantidad)
            ->decrement('usado', $cantidad);
    }

    public function disponible(Cuenta $cuenta, string $recurso): int
    {
        $suscripcion = $cuenta->suscripcionVigente();

        return $suscripcion ? $this->fila($suscripcion, $recurso)->disponible() : 0;
    }

    /**
     * Resumen del mes para el panel.
     *
     * @return array<string, array{etiqueta: string, incluido: int, usado: int, disponible: int}>
     */
    public function resumen(Cuenta $cuenta): array
    {
        $suscripcion = $cuenta->suscripcionVigente();
        $resumen = [];

        foreach (SuscripcionCupo::RECURSOS as $recurso => $etiqueta) {
            $fila = $suscripcion ? $this->fila($suscripcion, $recurso) : null;
            $resumen[$recurso] = [
                'etiqueta' => $etiqueta,
                'incluido' => $fila?->incluido ?? 0,
                'usado' => $fila?->usado ?? 0,
                'disponible' => $fila?->disponible() ?? 0,
            ];
        }

        return $resumen;
    }

    /**
     * Ajusta el cupo incluido del mes al plan actual (al activar o cambiar de
     * plan), conservando lo ya usado.
     */
    public function sincronizarMes(Suscripcion $suscripcion): void
    {
        $plan = $suscripcion->plan()->first();

        foreach (array_keys(SuscripcionCupo::RECURSOS) as $recurso) {
            SuscripcionCupo::updateOrCreate(
                ['suscripcion_id' => $suscripcion->id, 'recurso' => $recurso, 'periodo' => $this->periodoDe($suscripcion)],
                ['incluido' => $plan?->cupo($recurso) ?? 0],
            );
        }
    }

    private function fila(Suscripcion $suscripcion, string $recurso): SuscripcionCupo
    {
        $clave = ['suscripcion_id' => $suscripcion->id, 'recurso' => $recurso, 'periodo' => $this->periodoDe($suscripcion)];

        // Primer uso del mes: se crea con el cupo del plan. insertOrIgnore evita
        // duplicados si dos peticiones llegan a la vez.
        if (! SuscripcionCupo::where($clave)->exists()) {
            SuscripcionCupo::insertOrIgnore([$clave + [
                'incluido' => $suscripcion->plan()->first()?->cupo($recurso) ?? 0,
                'usado' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]]);
        }

        return SuscripcionCupo::where($clave)->firstOrFail();
    }
}
