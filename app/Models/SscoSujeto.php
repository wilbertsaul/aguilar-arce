<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Contribuyente que figura en una lista SSCO publicada por SUNAT. */
class SscoSujeto extends Model
{
    protected $table = 'ssco_sujetos';

    public const LISTAS = [
        'ssco' => 'Sujeto sin capacidad operativa (resolución firme)',
        'relacion' => 'Empresa cuyo titular o socio es SSCO',
    ];

    protected $fillable = [
        'ruc', 'lista', 'razon_social', 'resolucion', 'fecha_firme', 'fecha_publicacion',
        'activo', 'confirmado_at', 'retirado_at',
    ];

    protected $casts = [
        'fecha_firme' => 'date', 'fecha_publicacion' => 'date', 'activo' => 'boolean',
        'confirmado_at' => 'datetime', 'retirado_at' => 'datetime',
    ];

    public function scopeActivos(Builder $q): Builder
    {
        return $q->where('activo', true);
    }

    public function listaNombre(): string
    {
        return self::LISTAS[$this->lista] ?? $this->lista;
    }
}
