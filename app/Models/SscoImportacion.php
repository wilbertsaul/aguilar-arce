<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cada revisión de una lista SSCO de SUNAT y su resultado. */
class SscoImportacion extends Model
{
    protected $table = 'ssco_importaciones';

    public const RESULTADOS = [
        'ok' => 'Actualizada', 'sin_cambios' => 'Sin cambios', 'rechazado' => 'Rechazada (se conservó la anterior)', 'error' => 'Error',
    ];

    protected $fillable = ['lista', 'resultado', 'archivo_fecha', 'filas', 'sujetos', 'retirados', 'mensaje'];

    protected $casts = ['archivo_fecha' => 'datetime', 'filas' => 'integer', 'sujetos' => 'integer', 'retirados' => 'integer'];
}
