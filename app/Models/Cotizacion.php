<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cotización con número propio y vigencia. No reserva stock. */
class Cotizacion extends Model
{
    protected $table = 'cotizaciones';

    public const ESTADOS = ['vigente' => 'Vigente', 'convertida' => 'Vendida', 'anulada' => 'Anulada'];

    protected $fillable = [
        'empresa_id', 'user_id', 'numero', 'cli_tipo_doc', 'cli_num_doc', 'cli_nombre', 'cli_telefono', 'vence', 'estado',
        'subtotal', 'descuento', 'total', 'observacion', 'venta_id',
    ];

    protected $casts = ['vence' => 'date', 'subtotal' => 'float', 'descuento' => 'float', 'total' => 'float'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CotizacionItem::class);
    }

    public function numeroInterno(): string
    {
        return 'COT-'.str_pad((string) $this->numero, 6, '0', STR_PAD_LEFT);
    }

    public function vencida(): bool
    {
        return $this->vence->lt(today());
    }

    /** Se puede convertir en venta: vigente y sin vencer. */
    public function convertible(): bool
    {
        return $this->estado === 'vigente' && ! $this->vencida();
    }

    public function estadoNombre(): string
    {
        return $this->estado === 'vigente' && $this->vencida() ? 'Vencida' : (self::ESTADOS[$this->estado] ?? $this->estado);
    }
}
