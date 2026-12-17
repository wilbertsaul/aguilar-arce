<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CotizacionItem extends Model
{
    protected $table = 'cotizacion_items';

    protected $fillable = ['cotizacion_id', 'producto_id', 'presentacion_id', 'descripcion', 'unidad', 'cantidad', 'precio_lista',
        'descuento', 'precio_unitario', 'total'];

    protected $casts = ['cantidad' => 'float', 'precio_lista' => 'float', 'descuento' => 'float', 'precio_unitario' => 'float', 'total' => 'float'];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
