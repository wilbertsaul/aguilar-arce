<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $table = 'planes';

    protected $fillable = [
        'nombre', 'slug', 'tipo', 'periodicidad', 'consultas', 'precio',
        'beneficios', 'destacado', 'orden', 'activo',
        'max_empresas', 'max_usuarios', 'cupo_comprobantes', 'cupo_consultas_doc',
        'cupo_compras', 'permite_lote', 'permite_whatsapp', 'soporte',
    ];

    public const TIPO_DESCARGAS = 'descargas';
    public const TIPO_FACTURACION = 'facturacion';

    /** Prueba gratuita: no se paga ni se renueva; solo se emite en beta. */
    public const PERIODICIDAD_PRUEBA = 'prueba';

    public const SLUG_PRUEBA = 'fact-prueba';

    public const DIAS_PRUEBA = 15;

    protected $casts = [
        'beneficios' => 'array',
        'destacado' => 'boolean',
        'activo' => 'boolean',
        'precio' => 'decimal:2',
        'max_empresas' => 'integer',
        'max_usuarios' => 'integer',
        'cupo_comprobantes' => 'integer',
        'cupo_consultas_doc' => 'integer',
        'cupo_compras' => 'integer',
        'permite_lote' => 'boolean',
        'permite_whatsapp' => 'boolean',
    ];

    public function scopeDescargas($query)
    {
        return $query->where('tipo', self::TIPO_DESCARGAS);
    }

    public function scopeFacturacion($query)
    {
        return $query->where('tipo', self::TIPO_FACTURACION);
    }

    public function esFacturacion(): bool
    {
        return $this->tipo === self::TIPO_FACTURACION;
    }

    /** Cupo mensual por recurso (planes de facturación). */
    public function cupo(string $recurso): int
    {
        return match ($recurso) {
            'comprobantes' => (int) $this->cupo_comprobantes,
            'consultas_doc' => (int) $this->cupo_consultas_doc,
            'compras' => (int) $this->cupo_compras,
            default => 0,
        };
    }

    public function esPrueba(): bool
    {
        return $this->periodicidad === self::PERIODICIDAD_PRUEBA;
    }

    public function diasVigencia(): int
    {
        return match ($this->periodicidad) {
            'anual' => 365,
            self::PERIODICIDAD_PRUEBA => self::DIAS_PRUEBA,
            default => 30,
        };
    }

    public function suscripciones(): HasMany
    {
        return $this->hasMany(Suscripcion::class);
    }

    public function precioFormateado(): string
    {
        return 'S/ '.number_format((float) $this->precio, 2);
    }
}