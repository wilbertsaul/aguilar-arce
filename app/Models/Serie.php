<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Serie extends Model
{
    protected $table = 'series';

    public const TIPOS = ['01' => 'Factura', '03' => 'Boleta', '07' => 'Nota de crédito'];

    protected $fillable = ['empresa_id', 'tipo_doc', 'serie', 'ambiente', 'siguiente', 'activa'];

    protected $casts = [
        'siguiente' => 'integer',
        'activa' => 'boolean',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function tipoNombre(): string
    {
        return self::TIPOS[$this->tipo_doc] ?? $this->tipo_doc;
    }
}
