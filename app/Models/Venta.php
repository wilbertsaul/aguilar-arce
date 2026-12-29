<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Venta del punto de venta. Tiene cero (nota de venta interna) o un
 * comprobante. Una venta cobrada no se borra.
 */
class Venta extends Model
{
    protected $table = 'ventas';

    public const DOCUMENTOS = ['03' => 'Boleta', '01' => 'Factura', 'NV' => 'Nota de venta'];

    protected $fillable = [
        'empresa_id', 'user_id', 'turno_id', 'numero', 'clave', 'documento', 'origen', 'estado',
        'cli_tipo_doc', 'cli_num_doc', 'cli_nombre', 'subtotal', 'descuento', 'total', 'pagado', 'vuelto', 'comprobante_id',
        'forma_pago', 'saldo', 'cotizacion_id', 'devuelto',
    ];

    protected $casts = [
        'subtotal' => 'float', 'descuento' => 'float', 'total' => 'float', 'pagado' => 'float', 'vuelto' => 'float', 'saldo' => 'float', 'devuelto' => 'float',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function turno(): BelongsTo
    {
        return $this->belongsTo(CajaTurno::class, 'turno_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(VentaItem::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(VentaPago::class);
    }

    public function abonos(): HasMany
    {
        return $this->hasMany(Abono::class);
    }

    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(Devolucion::class);
    }

    /** Lo que aún se puede devolver (total menos lo ya devuelto). */
    public function porDevolver(): float
    {
        return max(0, round($this->total - $this->devuelto, 2));
    }

    public function documentoNombre(): string
    {
        return self::DOCUMENTOS[$this->documento] ?? $this->documento;
    }

    /** El estado que ve el usuario: si SUNAT rechazó el comprobante, la venta requiere corrección. */
    public function estadoNombre(): string
    {
        if ($this->estado === 'anulada') {
            return 'Anulada';
        }
        if ($this->devuelto > 0) {
            return 'Devolución parcial';
        }

        return match ($this->comprobante?->estado) {
            'rechazado' => 'Requiere corrección',
            null => 'Cobrada',
            default => 'Cobrada · '.mb_strtolower($this->comprobante->estadoNombre()),
        };
    }

    public function numeroInterno(): string
    {
        return 'V-'.str_pad((string) $this->numero, 6, '0', STR_PAD_LEFT);
    }
}
