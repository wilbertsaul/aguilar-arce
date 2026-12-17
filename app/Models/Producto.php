<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Producto o servicio del catálogo de una empresa. El precio incluye IGV. */
class Producto extends Model
{
    protected $table = 'productos';

    protected $fillable = [
        'empresa_id', 'tipo', 'codigo', 'codigo_barras', 'categoria_id', 'marca', 'modelo', 'medida', 'ubicacion', 'descripcion', 'unidad', 'moneda', 'precio',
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
    public const UNIDADES_DECIMALES = ['KGM', 'MTR', 'LTR', 'GLL', 'MTK'];

    public function presentaciones(): HasMany
    {
        return $this->hasMany(ProductoPresentacion::class)->orderBy('factor');
    }

    public function preciosMayor(): HasMany
    {
        return $this->hasMany(ProductoPrecio::class)->orderBy('desde');
    }

    /** Precio unitario con IGV para esa cantidad: el de mayor más alto alcanzado, o el normal. */
    public function precioPara(float $cantidad): float
    {
        $mayor = $this->relationLoaded('preciosMayor')
            ? $this->preciosMayor->filter(fn ($p) => $p->desde <= $cantidad + 0.00001)->sortByDesc('desde')->first()
            : $this->preciosMayor()->where('desde', '<=', $cantidad + 0.00001)->reorder('desde', 'desc')->first();

        return $mayor ? $mayor->precio : $this->precio;
    }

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
