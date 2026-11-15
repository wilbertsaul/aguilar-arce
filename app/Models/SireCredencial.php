<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SireCredencial extends Model
{
    protected $table = 'sire_credenciales';

    protected $fillable = [
        'user_id', 'ruc', 'sol_usuario', 'sol_clave',
        'sol_principal_usuario', 'sol_principal_clave',
        'client_id', 'client_secret', 'verificado_at',
    ];

    protected $casts = [
        'sol_clave' => 'encrypted',
        'sol_principal_clave' => 'encrypted',
        'client_id' => 'encrypted',
        'client_secret' => 'encrypted',
        'verificado_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}