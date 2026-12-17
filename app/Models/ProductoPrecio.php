<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Precio por mayor: desde cierta cantidad (en la unidad base). */
class ProductoPrecio extends Model
{
    protected $table = 'producto_precios';

    protected $fillable = ['producto_id', 'desde', 'precio'];

    protected $casts = ['desde' => 'float', 'precio' => 'float'];
}
