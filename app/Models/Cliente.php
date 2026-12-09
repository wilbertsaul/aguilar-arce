<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    protected $table = 'clientes';

    /** Catálogo 06 (los que se usan en facturas, boletas y notas). */
    public const TIPOS_DOC = ['6' => 'RUC', '1' => 'DNI', '4' => 'Carné de extranjería', '7' => 'Pasaporte', '0' => 'Sin documento'];

    protected $fillable = ['empresa_id', 'tipo_doc', 'num_doc', 'nombre', 'direccion', 'email', 'telefono'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }
}
