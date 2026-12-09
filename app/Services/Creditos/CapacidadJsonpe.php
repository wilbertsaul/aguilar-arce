<?php

namespace App\Services\Creditos;

use App\Models\Suscripcion;

/**
 * Capacidad mensual de json.pe frente a lo vendido: si todas las cuentas con
 * plan vigente usaran su cupo completo, ¿cuántos créditos harían falta?
 * (compras = 10 créditos por descarga, DNI/RUC = 1 por consulta).
 */
class CapacidadJsonpe
{
    public const UMBRAL_ALERTA = 80;

    public function __construct(private readonly JsonpeLedger $ledger) {}

    public function capacidad(): int
    {
        return max(0, (int) config('jsonpe.capacidad_mes', 0));
    }

    /** Créditos comprometidos por los cupos de los planes vigentes (cuentas no suspendidas). */
    public function comprometido(): int
    {
        $costoXml = (int) config('jsonpe.costo_xml', 10);

        return (int) Suscripcion::query()
            ->join('planes', 'planes.id', '=', 'suscripciones.plan_id')
            ->join('cuentas', 'cuentas.id', '=', 'suscripciones.cuenta_id')
            ->where('suscripciones.estado', 'activa')
            ->where('suscripciones.expira_at', '>', now())
            ->where('cuentas.estado', '!=', 'suspendida')
            ->where('cuentas.interna', false)
            ->selectRaw('COALESCE(SUM(planes.cupo_compras * ? + planes.cupo_consultas_doc), 0) as total', [$costoXml])
            ->value('total');
    }

    /** Presupuestos que fija config/jsonpe.php por función (incluye las funciones públicas). */
    public function presupuestado(): int
    {
        return (int) array_sum((array) config('jsonpe.presupuesto', []));
    }

    /**
     * @return array{capacidad: int, comprometido: int, presupuestado: int, consumido: int, porcentaje: float, nivel: string}
     */
    public function resumen(): array
    {
        $capacidad = $this->capacidad();
        $comprometido = $this->comprometido();
        $porcentaje = $capacidad > 0 ? round($comprometido / $capacidad * 100, 1) : 0.0;

        return [
            'capacidad' => $capacidad,
            'comprometido' => $comprometido,
            'presupuestado' => $this->presupuestado(),
            'consumido' => $this->ledger->totalConsumidoMes(),
            'porcentaje' => $porcentaje,
            'nivel' => match (true) {
                $porcentaje > 100 => 'excedido',
                $porcentaje >= self::UMBRAL_ALERTA => 'alerta',
                default => 'ok',
            },
        ];
    }
}
