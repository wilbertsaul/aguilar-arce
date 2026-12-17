<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Turno de caja: desde que un usuario la abre hasta que la cierra con el conteo. Cerrado no se edita. */
class CajaTurno extends Model
{
    protected $table = 'caja_turnos';

    public const MEDIOS = [
        'efectivo' => 'Efectivo', 'yape' => 'Yape', 'plin' => 'Plin', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia',
    ];

    protected $fillable = [
        'empresa_id', 'caja_id', 'user_id', 'abierta_caja_id', 'monto_inicial', 'abierto_at', 'cerrado_at', 'cerrado_por',
        'esperado', 'contado', 'diferencia', 'observacion',
    ];

    protected $casts = [
        'monto_inicial' => 'float', 'abierto_at' => 'datetime', 'cerrado_at' => 'datetime',
        'esperado' => 'array', 'contado' => 'array', 'diferencia' => 'float',
    ];

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(VentaPago::class, 'turno_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(CajaMovimiento::class, 'turno_id');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'turno_id');
    }

    public function abierto(): bool
    {
        return $this->cerrado_at === null;
    }
}
