<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Anulación enviada a SUNAT: comunicación de baja (RA) o resumen diario de baja (RC). */
class SunatOperacion extends Model
{
    protected $table = 'sunat_operaciones';

    public const BAJA = 'RA';

    public const RESUMEN = 'RC';

    /** Estados en los que la anulación sigue en curso (bloquea otra). */
    public const EN_CURSO = ['pendiente', 'enviado'];

    protected $fillable = [
        'empresa_id', 'comprobante_id', 'user_id', 'tipo', 'referencia', 'ambiente', 'fecha_referencia', 'fecha_envio',
        'motivo', 'estado', 'ticket', 'sunat_codigo', 'sunat_descripcion', 'xml_path', 'cdr_path', 'consultas', 'resuelto_at',
    ];

    protected $casts = [
        'fecha_referencia' => 'date',
        'fecha_envio' => 'date',
        'resuelto_at' => 'datetime',
        'consultas' => 'integer',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function enCurso(): bool
    {
        return in_array($this->estado, self::EN_CURSO, true);
    }

    public function tipoNombre(): string
    {
        return $this->tipo === self::BAJA ? 'Comunicación de baja' : 'Resumen diario de anulación';
    }
}
