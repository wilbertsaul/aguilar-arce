<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IngresoItem extends Model
{
    protected $table = 'ingreso_items';

    protected $fillable = ['ingreso_id', 'producto_id', 'presentacion_id', 'descripcion_proveedor', 'cantidad', 'factor', 'costo_unitario'];

    protected $casts = ['cantidad' => 'float', 'factor' => 'float', 'costo_unitario' => 'float'];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
