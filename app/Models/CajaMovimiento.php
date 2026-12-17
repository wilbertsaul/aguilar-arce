<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ingreso o egreso de efectivo con su motivo. No se edita ni se borra. */
class CajaMovimiento extends Model
{
    protected $table = 'caja_movimientos';

    protected $fillable = ['empresa_id', 'turno_id', 'user_id', 'tipo', 'monto', 'motivo'];

    protected $casts = ['monto' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
