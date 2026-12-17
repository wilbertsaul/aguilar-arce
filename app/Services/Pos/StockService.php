<?php

namespace App\Services\Pos;

use App\Models\Producto;
use App\Models\StockMovimiento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Stock con kardex: cada cambio deja un movimiento que no se edita, y el saldo
 * del producto se actualiza con bloqueo para que dos cajas no vendan la última
 * unidad. Las cantidades van en la unidad base del producto.
 */
class StockService
{
    public const TIPOS_SALIDA = ['venta', 'merma'];

    /**
     * Registra un movimiento. Si ya existe uno con el mismo tipo y origen, no
     * hace nada (nunca se descuenta dos veces lo mismo) y devuelve el existente.
     * Debe llamarse dentro de una transacción si forma parte de algo mayor.
     */
    public function mover(Producto $producto, string $tipo, float $cantidad, ?string $origen = null, ?User $user = null,
        ?string $nota = null, ?float $costo = null, bool $permitirNegativo = false): StockMovimiento
    {
        if (! array_key_exists($tipo, StockMovimiento::TIPOS)) {
            throw new RuntimeException('Tipo de movimiento no válido.');
        }

        return DB::transaction(function () use ($producto, $tipo, $cantidad, $origen, $user, $nota, $costo, $permitirNegativo) {
            $p = Producto::whereKey($producto->id)->lockForUpdate()->firstOrFail();

            if ($origen !== null && $previo = StockMovimiento::where('producto_id', $p->id)->where('tipo', $tipo)->where('origen', $origen)->first()) {
                return $previo;
            }

            $saldo = round($p->stock + $cantidad, 4);
            if ($saldo < 0 && ! $permitirNegativo) {
                throw new RuntimeException("Stock insuficiente de {$p->descripcion}: quedan ".self::formato($p->stock).'.');
            }

            // Costo promedio ponderado: solo lo cambian las entradas con costo.
            if ($cantidad > 0 && $costo !== null && $costo >= 0 && in_array($tipo, ['inicial', 'compra'], true)) {
                $base = max($p->stock, 0);
                $p->costo = $base + $cantidad > 0 ? round(($base * $p->costo + $cantidad * $costo) / ($base + $cantidad), 4) : $costo;
            }

            $p->stock = $saldo;
            $p->save();

            return StockMovimiento::create([
                'empresa_id' => $p->empresa_id, 'producto_id' => $p->id, 'user_id' => $user?->id, 'tipo' => $tipo,
                'cantidad' => round($cantidad, 4), 'saldo' => $saldo, 'costo' => $costo ?? $p->costo,
                'origen' => $origen, 'nota' => $nota ? mb_substr($nota, 0, 200) : null,
            ]);
        });
    }

    /** Lleva el saldo a una cantidad contada (inventario). */
    public function ajustarA(Producto $producto, float $contado, User $user, string $motivo): ?StockMovimiento
    {
        $diferencia = round($contado - (float) Producto::whereKey($producto->id)->value('stock'), 4);

        return $diferencia == 0.0 ? null : $this->mover($producto, 'ajuste', $diferencia, null, $user, $motivo, null, true);
    }

    public static function formato(float $cantidad): string
    {
        return rtrim(rtrim(number_format($cantidad, 4, '.', ''), '0'), '.') ?: '0';
    }
}
