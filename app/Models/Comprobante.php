<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Comprobante extends Model
{
    protected $table = 'comprobantes';

    public const TIPOS = ['01' => 'Factura', '03' => 'Boleta', '07' => 'Nota de crédito'];

    /** Catálogo 09: motivos de nota de crédito. */
    public const MOTIVOS_NC = [
        '01' => 'Anulación de la operación',
        '02' => 'Anulación por error en el RUC',
        '03' => 'Corrección por error en la descripción',
        '06' => 'Devolución total',
        '07' => 'Devolución por ítem',
        '09' => 'Disminución en el valor',
    ];

    /** Motivos en los que la nota repite todo el comprobante afectado. */
    public const MOTIVOS_TOTALES = ['01', '02', '06'];

    public const ESTADOS = [
        'pendiente' => 'Pendiente de envío',
        'enviado' => 'Enviado',
        'aceptado' => 'Aceptado',
        'observado' => 'Aceptado con observaciones',
        'rechazado' => 'Rechazado',
        'error' => 'Error de envío',
        'anulado' => 'Anulado',
    ];

    /** Estados en los que el comprobante tiene validez ante SUNAT. */
    public const VALIDOS = ['aceptado', 'observado'];

    /** Estados que el reintento automático vuelve a enviar. */
    public const REINTENTABLES = ['pendiente', 'enviado', 'error'];

    protected $fillable = [
        'empresa_id', 'venta_id', 'cliente_id', 'user_id', 'tipo_doc', 'serie', 'numero', 'ambiente', 'fecha_emision',
        'fecha_vencimiento', 'moneda', 'forma_pago', 'cli_tipo_doc', 'cli_num_doc', 'cli_nombre', 'cli_direccion',
        'cli_email', 'op_gravadas', 'op_exoneradas', 'op_inafectas', 'igv', 'total', 'observacion',
        'afectado_id', 'motivo_codigo', 'motivo_descripcion', 'estado', 'sunat_codigo', 'sunat_descripcion',
        'sunat_notas', 'hash', 'nombre_xml', 'xml_path', 'cdr_path', 'intentos', 'enviado_at',
        'cli_telefono', 'whatsapp_estado', 'whatsapp_numero', 'whatsapp_enviado_at', 'whatsapp_error',
        'correo_estado', 'correo_email', 'correo_enviado_at', 'correo_error',
    ];

    protected $casts = [
        'fecha_emision' => 'date',
        'fecha_vencimiento' => 'date',
        'enviado_at' => 'datetime',
        'whatsapp_enviado_at' => 'datetime',
        'correo_enviado_at' => 'datetime',
        'op_gravadas' => 'float', 'op_exoneradas' => 'float', 'op_inafectas' => 'float',
        'igv' => 'float', 'total' => 'float',
        'numero' => 'integer', 'intentos' => 'integer',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ComprobanteItem::class)->orderBy('orden');
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(ComprobanteCuota::class)->orderBy('numero');
    }

    public function afectado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'afectado_id');
    }

    public function notas(): HasMany
    {
        return $this->hasMany(self::class, 'afectado_id');
    }

    public function anulaciones(): HasMany
    {
        return $this->hasMany(SunatOperacion::class);
    }

    /** Última anulación intentada (en curso, aceptada o fallida). */
    public function ultimaAnulacion(): HasOne
    {
        return $this->hasOne(SunatOperacion::class)->latestOfMany();
    }

    /** Tasa de IGV con que se emitió (la de sus líneas gravadas); null si no tiene. */
    public function tasaIgv(): ?float
    {
        return $this->items->firstWhere('afectacion', '10')?->tasa_igv;
    }

    public function numeroCompleto(): string
    {
        return $this->serie.'-'.$this->numero;
    }

    public function tipoNombre(): string
    {
        return self::TIPOS[$this->tipo_doc] ?? $this->tipo_doc;
    }

    public function estadoNombre(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function esValido(): bool
    {
        return in_array($this->estado, self::VALIDOS, true);
    }

    public function simboloMoneda(): string
    {
        return $this->moneda === 'USD' ? 'US$' : 'S/';
    }
}
