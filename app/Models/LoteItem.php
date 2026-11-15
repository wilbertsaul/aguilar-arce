<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoteItem extends Model
{
    protected $table = 'lote_items';

    protected $fillable = [
        'lote_id', 'ruc_emisor', 'ruc_receptor', 'tipo_comprobante',
        'serie', 'correlativo', 'fecha_emision', 'total', 'estado',
        'origen', 'creditos_jsonpe', 'error', 'hash_cache',
    ];

    protected $casts = [
        'fecha_emision' => 'date',
        'total' => 'decimal:2',
        'creditos_jsonpe' => 'integer',
    ];

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }
}