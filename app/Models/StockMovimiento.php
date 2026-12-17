<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kardex: cada entrada o salida de stock. No se edita ni se borra. */
class StockMovimiento extends Model
{
    protected $table = 'stock_movimientos';

    public const TIPOS = [
        'inicial' => 'Stock inicial', 'compra' => 'Compra', 'venta' => 'Venta', 'devolucion' => 'Devolución',
        'ajuste' => 'Ajuste', 'merma' => 'Merma', 'anulacion' => 'Anulación',
    ];

    protected $fillable = ['empresa_id', 'producto_id', 'user_id', 'tipo', 'cantidad', 'saldo', 'costo', 'origen', 'nota'];

    protected $casts = ['cantidad' => 'float', 'saldo' => 'float', 'costo' => 'float'];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
