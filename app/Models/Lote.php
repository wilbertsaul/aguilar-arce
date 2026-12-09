<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lote extends Model
{
    protected $table = 'lotes';

    protected $fillable = [
        'user_id', 'empresa_id', 'ruc', 'periodo', 'tipo_libro', 'estado',
        'total_items', 'items_ok', 'items_error', 'archivo_path',
        'archivo_nombre', 'archivo_size', 'creditos_cliente',
        'creditos_jsonpe', 'error', 'iniciado_at', 'finalizado_at',
    ];

    protected $casts = [
        'total_items' => 'integer',
        'items_ok' => 'integer',
        'items_error' => 'integer',
        'creditos_cliente' => 'integer',
        'creditos_jsonpe' => 'integer',
        'archivo_size' => 'integer',
        'iniciado_at' => 'datetime',
        'finalizado_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** Lote de Compras del sistema de facturación (no del portal de descargas). */
    public function esCompras(): bool
    {
        return $this->empresa_id !== null;
    }

    public function items(): HasMany
    {
        return $this->hasMany(LoteItem::class);
    }

    public function porcentaje(): int
    {
        if ($this->total_items <= 0) {
            return 0;
        }

        return (int) round(($this->items_ok + $this->items_error) / $this->total_items * 100);
    }

    public function terminado(): bool
    {
        return in_array($this->estado, ['listo', 'parcial', 'error'], true);
    }

    public function zipDisponible(): bool
    {
        return $this->archivo_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($this->archivo_path);
    }
}