<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuscripcionCupo extends Model
{
    protected $table = 'suscripcion_cupos';

    public const RECURSOS = [
        'comprobantes' => 'Comprobantes emitidos',
        'consultas_doc' => 'Consultas DNI/RUC',
        'compras' => 'Descargas de compras',
    ];

    protected $fillable = ['suscripcion_id', 'recurso', 'periodo', 'incluido', 'usado'];

    protected $casts = [
        'incluido' => 'integer',
        'usado' => 'integer',
    ];

    public function suscripcion(): BelongsTo
    {
        return $this->belongsTo(Suscripcion::class);
    }

    public function disponible(): int
    {
        return max(0, $this->incluido - $this->usado);
    }
}
