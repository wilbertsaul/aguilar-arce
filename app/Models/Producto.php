<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Producto o servicio del catálogo de una empresa. El precio incluye IGV. */
class Producto extends Model
{
    protected $table = 'productos';

    protected $fillable = [
        'empresa_id', 'tipo', 'codigo', 'codigo_barras', 'categoria_id', 'marca', 'descripcion', 'unidad', 'moneda', 'precio',
        'costo', 'controla_stock', 'stock', 'stock_minimo', 'boton_rapido', 'afectacion', 'activo',
    ];

    protected $casts = [
        'precio' => 'float',
        'activo' => 'boolean',
        'costo' => 'float',
        'controla_stock' => 'boolean',
        'stock' => 'float',
        'stock_minimo' => 'float',
        'boton_rapido' => 'boolean',
    ];

    /** Unidades que se venden con decimales (peso, longitud, volumen). */
    public const UNIDADES_DECIMALES = ['KGM', 'MTR', 'LTR'];

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function admiteDecimales(): bool
    {
        return in_array($this->unidad, self::UNIDADES_DECIMALES, true);
    }

    public function stockBajo(): bool
    {
        return $this->controla_stock && $this->stock <= $this->stock_minimo;
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function simboloMoneda(): string
    {
        return $this->moneda === 'USD' ? 'US$' : 'S/';
    }
}
