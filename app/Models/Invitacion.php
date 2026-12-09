<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Invitación a una cuenta de facturación. El token solo existe en el enlace enviado. */
class Invitacion extends Model
{
    protected $table = 'invitaciones';

    public const DIAS_VIGENCIA = 7;

    protected $fillable = ['cuenta_id', 'email', 'rol', 'token_hash', 'invitado_por', 'expira_at', 'aceptada_at'];

    protected $casts = [
        'expira_at' => 'datetime',
        'aceptada_at' => 'datetime',
    ];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    public function invitador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invitado_por');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function porToken(string $token): ?self
    {
        return self::where('token_hash', self::hash($token))->first();
    }

    /** Sin aceptar y sin vencer: ocupa un lugar del equipo. */
    public function scopePendientes(Builder $q): Builder
    {
        return $q->whereNull('aceptada_at')->where('expira_at', '>', now());
    }

    public function vigente(): bool
    {
        return $this->aceptada_at === null && $this->expira_at->isFuture();
    }
}
