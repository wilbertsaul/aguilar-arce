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
        'max_empresas', 'max_usuarios', 'max_operadores', 'cupo_comprobantes', 'cupo_consultas_doc',
        'cupo_compras', 'permite_lote', 'permite_whatsapp', 'permite_pos', 'soporte',
    ];

    public const TIPO_DESCARGAS = 'descargas';

    public const TIPO_FACTURACION = 'facturacion';

    /** Prueba gratuita: no se paga ni se renueva; solo se emite en beta. */
    public const PERIODICIDAD_PRUEBA = 'prueba';

    public const SLUG_PRUEBA = 'fact-prueba';

    public const DIAS_PRUEBA = 15;

    /** Plan interno de la cuenta de BYT SOLUTION: no se vende, no vence y sin límites prácticos. */
    public const SLUG_INTERNO = 'byt-interno';

    public const PERIODICIDAD_INTERNA = 'interno';

    protected $casts = [
        'beneficios' => 'array',
        'destacado' => 'boolean',
        'activo' => 'boolean',
        'precio' => 'decimal:2',
        'max_empresas' => 'integer',
        'max_usuarios' => 'integer',
        'max_operadores' => 'integer',
        'permite_pos' => 'boolean',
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

    /** Operadores incluidos: si no se indica, uno por cada administrador de empresa. */
    public function maxOperadores(): int
    {
        return (int) ($this->max_operadores ?? $this->max_usuarios);
    }

    /** Planes activos que incluyen el punto de venta, del más barato al más caro. */
    public static function nombresConPos(): array
    {
        return self::facturacion()->where('activo', true)->where('permite_pos', true)
            ->orderBy('precio')->pluck('nombre')->unique()->values()->all();
    }

    public function esInterno(): bool
    {
        return $this->slug === self::SLUG_INTERNO;
    }

    public static function interno(): self
    {
        return self::firstOrCreate(['slug' => self::SLUG_INTERNO], [
            'nombre' => 'Interno BYT SOLUTION', 'tipo' => self::TIPO_FACTURACION, 'periodicidad' => self::PERIODICIDAD_INTERNA,
            'consultas' => 0, 'precio' => 0, 'activo' => false, 'destacado' => false, 'orden' => 999,
            'max_empresas' => 5, 'max_usuarios' => 10, 'cupo_comprobantes' => 1000000, 'cupo_consultas_doc' => 100000,
            'cupo_compras' => 100000, 'permite_lote' => true, 'permite_whatsapp' => true, 'soporte' => 'Interno',
        ]);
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
