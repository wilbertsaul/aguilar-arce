<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Caja registradora de una empresa. */
class Caja extends Model
{
    protected $table = 'cajas';

    protected $fillable = ['empresa_id', 'nombre', 'activa'];

    protected $casts = ['activa' => 'boolean'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function turnos(): HasMany
    {
        return $this->hasMany(CajaTurno::class);
    }

    public function turnoAbierto(): HasOne
    {
        return $this->hasOne(CajaTurno::class)->whereNull('cerrado_at');
    }
}
