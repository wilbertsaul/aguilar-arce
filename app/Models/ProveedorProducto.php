<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Recuerda qué producto propio corresponde a cada código del proveedor. */
class ProveedorProducto extends Model
{
    protected $table = 'proveedor_productos';

    protected $fillable = ['proveedor_id', 'codigo', 'producto_id', 'presentacion_id'];
}
