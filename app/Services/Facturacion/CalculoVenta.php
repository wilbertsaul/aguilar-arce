<?php

namespace App\Services\Facturacion;

/**
 * Montos de un comprobante a partir del precio unitario CON IGV, la cantidad y
 * la afectación (catálogo 07). Lo usan el formulario (vista previa) y la
 * emisión, para que ambos den exactamente lo mismo.
 */
class CalculoVenta
{
    /** Porcentaje general; la tasa real de cada empresa sale de Empresa::tasaIgv(). */
    public const TASA_GENERAL = 18.0;

    /**
     * @return array{valor_unitario: float, base: float, igv: float, total: float, tasa_igv: float}
     */
    public static function linea(float $cantidad, float $precioConIgv, string $afectacion, float $tasa = self::TASA_GENERAL): array
    {
        $total = round($cantidad * $precioConIgv, 2);

        if ($afectacion !== '10') {
            return [
                'valor_unitario' => round($precioConIgv, 6),
                'base' => $total,
                'igv' => 0.0,
                'total' => $total,
                'tasa_igv' => 0.0,
            ];
        }

        $base = round($total / (1 + $tasa / 100), 2);

        return [
            // Consistente con la base: SUNAT valida cantidad × valor unitario ≈ valor de venta.
            'valor_unitario' => $cantidad > 0 ? round($base / $cantidad, 6) : 0.0,
            'base' => $base,
            'igv' => round($total - $base, 2),
            'total' => $total,
            'tasa_igv' => $tasa,
        ];
    }

    /**
     * @param  list<array{cantidad: float|int|string, precio_unitario: float|int|string, afectacion: string}>  $items
     * @return array{op_gravadas: float, op_exoneradas: float, op_inafectas: float, igv: float, total: float, lineas: list<array>}
     */
    public static function totales(array $items, float $tasa = self::TASA_GENERAL): array
    {
        $t = ['op_gravadas' => 0.0, 'op_exoneradas' => 0.0, 'op_inafectas' => 0.0, 'igv' => 0.0, 'total' => 0.0, 'lineas' => []];

        foreach ($items as $item) {
            $l = self::linea((float) $item['cantidad'], (float) $item['precio_unitario'], (string) $item['afectacion'], $tasa);
            $campo = match ((string) $item['afectacion']) {
                '20' => 'op_exoneradas',
                '30' => 'op_inafectas',
                default => 'op_gravadas',
            };
            $t[$campo] += $l['base'];
            $t['igv'] += $l['igv'];
            $t['total'] += $l['total'];
            $t['lineas'][] = $l;
        }

        foreach (['op_gravadas', 'op_exoneradas', 'op_inafectas', 'igv', 'total'] as $k) {
            $t[$k] = round($t[$k], 2);
        }

        return $t;
    }
}
