<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VentaItem extends Model
{
    protected $table = 'venta_items';

    protected $fillable = [
        'venta_id', 'producto_id', 'presentacion_id', 'factor', 'codigo', 'descripcion', 'unidad', 'cantidad', 'precio_lista', 'descuento',
        'precio_unitario', 'total', 'afectacion', 'costo',
    ];

    protected $casts = [
        'cantidad' => 'float', 'factor' => 'float', 'precio_lista' => 'float', 'descuento' => 'float', 'precio_unitario' => 'float',
        'total' => 'float', 'costo' => 'float',
    ];

    public function devoluciones(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DevolucionItem::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
