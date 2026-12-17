<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VentaPago extends Model
{
    protected $table = 'venta_pagos';

    protected $fillable = ['venta_id', 'turno_id', 'medio', 'monto', 'operacion'];

    protected $casts = ['monto' => 'float'];

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function medioNombre(): string
    {
        return CajaTurno::MEDIOS[$this->medio] ?? $this->medio;
    }
}
