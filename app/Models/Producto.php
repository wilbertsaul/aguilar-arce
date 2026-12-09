<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Producto o servicio del catálogo de una empresa. El precio incluye IGV. */
class Producto extends Model
{
    protected $table = 'productos';

    protected $fillable = ['empresa_id', 'codigo', 'descripcion', 'unidad', 'moneda', 'precio', 'afectacion', 'activo'];

    protected $casts = [
        'precio' => 'float',
        'activo' => 'boolean',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function simboloMoneda(): string
    {
        return $this->moneda === 'USD' ? 'US$' : 'S/';
    }
}
