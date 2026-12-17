<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cliente del sistema de facturación: paga el plan y agrupa usuarios y empresas.
 * Es la unidad de aislamiento de datos.
 */
class Cuenta extends Model
{
    protected $table = 'cuentas';

    public const ROLES = ['dueno' => 'Dueño', 'emisor' => 'Emisor', 'lectura' => 'Solo lectura', 'empresa' => 'Por empresa'];

    protected $fillable = [
        'owner_user_id', 'nombre', 'fact_tipo_doc', 'fact_num_doc', 'fact_nombre',
        'fact_direccion', 'estado', 'interna', 'prueba_solicitada', 'prueba_pos',
    ];

    protected $casts = ['prueba_solicitada' => 'boolean', 'interna' => 'boolean', 'prueba_pos' => 'boolean'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'cuenta_user')->withPivot('rol')->withTimestamps();
    }

    public function suscripciones(): HasMany
    {
        return $this->hasMany(Suscripcion::class);
    }

    public function empresas(): HasMany
    {
        return $this->hasMany(Empresa::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    /** Suscripción de facturación vigente (no vencida). */
    public function suscripcionVigente(): ?Suscripcion
    {
        return $this->suscripciones()
            ->where('estado', 'activa')
            ->where('expira_at', '>', now())
            ->latest('expira_at')
            ->first();
    }

    /** Última suscripción de facturación, vigente o vencida. */
    public function ultimaSuscripcion(): ?Suscripcion
    {
        return $this->suscripciones()->latest('expira_at')->first();
    }

    public function estaSuspendida(): bool
    {
        return $this->estado === 'suspendida';
    }

    public function pendienteDePago(): bool
    {
        return $this->estado === 'pendiente_pago';
    }

    /**
     * Sin plan vigente (vencida o aún sin pagar): puede ver y descargar lo que
     * ya tiene, pero no emitir ni descargar compras nuevas.
     */
    public function soloLectura(): bool
    {
        return $this->estaSuspendida() || $this->suscripcionVigente() === null;
    }

    /** Su plan vigente es la prueba gratuita (solo beta, cupos reducidos). */
    public function enPrueba(): bool
    {
        return (bool) $this->suscripcionVigente()?->plan?->esPrueba();
    }

    /** Su plan vigente incluye el envío de comprobantes por WhatsApp. */
    public function permiteWhatsapp(): bool
    {
        return ! $this->estaSuspendida() && (bool) $this->suscripcionVigente()?->plan?->permite_whatsapp;
    }

    /**
     * Su plan vigente incluye el punto de venta (Market, Ferretería u Hotel), o
     * es una cuenta de prueba habilitada desde el panel.
     */
    public function permitePos(): bool
    {
        return ! $this->estaSuspendida() && ($this->prueba_pos || (bool) $this->suscripcionVigente()?->plan?->permite_pos);
    }

    public function documentoFacturacion(): string
    {
        return ($this->fact_tipo_doc === '6' ? 'RUC ' : 'DNI ').$this->fact_num_doc;
    }
}
