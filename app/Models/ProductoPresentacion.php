<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Forma de vender un producto en otra cantidad: 1 caja = 100 unidades, con su código y su precio. */
class ProductoPresentacion extends Model
{
    protected $table = 'producto_presentaciones';

    protected $fillable = ['empresa_id', 'producto_id', 'nombre', 'unidad', 'factor', 'codigo_barras', 'precio', 'activa'];

    protected $casts = ['factor' => 'float', 'precio' => 'float', 'activa' => 'boolean'];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
