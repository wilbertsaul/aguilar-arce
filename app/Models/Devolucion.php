<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Anulación o devolución (parcial) de una venta del punto de venta. No se edita ni se borra. */
class Devolucion extends Model
{
    protected $table = 'devoluciones';

    public const TIPOS = ['anulacion' => 'Anulación', 'devolucion' => 'Devolución'];

    protected $fillable = [
        'empresa_id', 'venta_id', 'user_id', 'turno_id', 'tipo', 'motivo', 'monto', 'a_saldo', 'reembolso', 'medio',
        'repone_stock', 'comprobante_id',
    ];

    protected $casts = ['monto' => 'float', 'a_saldo' => 'float', 'reembolso' => 'float', 'repone_stock' => 'boolean'];

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DevolucionItem::class);
    }

    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    public function tipoNombre(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }
}
