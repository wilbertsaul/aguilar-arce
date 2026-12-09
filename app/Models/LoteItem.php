<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoteItem extends Model
{
    protected $table = 'lote_items';

    protected $fillable = [
        'lote_id', 'ruc_emisor', 'razon_social_emisor', 'ruc_receptor', 'tipo_comprobante',
        'serie', 'correlativo', 'fecha_emision', 'total', 'moneda', 'estado',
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

    /** Estados de Compras: listado (solo en SIRE), pendiente (en cola), ok, error, sin_credito. */
    public const DESCARGABLES = ['listado', 'error', 'sin_credito'];

    public const TIPOS = ['01' => 'Factura', '03' => 'Boleta', '07' => 'Nota de crédito', '08' => 'Nota de débito'];

    /** Carpeta donde se guardan sus archivos (misma convención que los lotes del portal). */
    public function carpeta(): string
    {
        return "descargas/{$this->lote_id}/{$this->ruc_emisor}/{$this->serie}-".(ltrim((string) $this->correlativo, '0') ?: '0');
    }

    /** Ruta relativa en el disco local de su XML, CDR o PDF. */
    public function archivo(string $tipo): string
    {
        $nombre = "{$this->serie}-{$this->correlativo}";

        return match ($tipo) {
            'xml' => $this->carpeta()."/{$nombre}.xml",
            'cdr' => $this->carpeta()."/R-{$nombre}.xml",
            'pdf' => $this->carpeta()."/{$nombre}.pdf",
        };
    }

    public function numero(): string
    {
        return $this->serie.'-'.$this->correlativo;
    }

    public function tipoNombre(): string
    {
        return self::TIPOS[$this->tipo_comprobante] ?? 'Tipo '.$this->tipo_comprobante;
    }
}
