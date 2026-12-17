<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pago a cuenta de una venta al crédito. Entra a la caja abierta de quien lo registra. */
class Abono extends Model
{
    protected $table = 'abonos';

    protected $fillable = ['empresa_id', 'venta_id', 'turno_id', 'user_id', 'medio', 'monto', 'operacion'];

    protected $casts = ['monto' => 'float'];

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function medioNombre(): string
    {
        return CajaTurno::MEDIOS[$this->medio] ?? $this->medio;
    }
}
