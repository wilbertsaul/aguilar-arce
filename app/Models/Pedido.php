<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pedido extends Model
{
    protected $table = 'pedidos';

    protected $fillable = [
        'user_id',
        'cuenta_id',
        'suscripcion_id',
        'plan_id',
        'monto',
        'moneda',
        'estado',
        'referencia',
        'metodo',
        'data',
        'notas',
        'comprobante_estado',
        'comprobante_id',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'data' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function suscripcion(): BelongsTo
    {
        return $this->belongsTo(Suscripcion::class);
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Comprobante de BYT SOLUTION por este cobro. */
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    public function scopeEstado($query, string $estado)
    {
        return $query->where('estado', $estado);
    }
}
