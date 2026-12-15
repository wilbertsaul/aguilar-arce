<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * RUC emisor de una cuenta. Las claves (SOL, certificado, API SUNAT) se
 * guardan cifradas y nunca se devuelven a la vista.
 */
class Empresa extends Model
{
    use SoftDeletes;

    protected $table = 'empresas';

    protected $fillable = [
        'cuenta_id', 'ruc', 'razon_social', 'nombre_comercial', 'logo_path',
        'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito', 'urbanizacion',
        'cod_establecimiento', 'email', 'telefono',
        'sunat_estado', 'sunat_condicion', 'sunat_verificado_at',
        'sol_usuario', 'sol_clave', 'sol2_usuario', 'sol2_clave',
        'certificado_path', 'certificado_clave', 'certificado_titular', 'certificado_vence_at', 'certificado_prueba',
        'api_client_id', 'api_client_secret',
        'produccion', 'produccion_at', 'beta_aceptado_at',
        'whatsapp_enabled', 'whatsapp_session', 'whatsapp_numero', 'whatsapp_vinculado_at',
    ];

    protected $hidden = ['sol_clave', 'sol2_clave', 'certificado_clave', 'api_client_id', 'api_client_secret', 'certificado_path'];

    protected $casts = [
        'sol_clave' => 'encrypted',
        'sol2_clave' => 'encrypted',
        'certificado_clave' => 'encrypted',
        'api_client_id' => 'encrypted',
        'api_client_secret' => 'encrypted',
        'sunat_verificado_at' => 'datetime',
        'certificado_vence_at' => 'datetime',
        'produccion_at' => 'datetime',
        'beta_aceptado_at' => 'datetime',
        'produccion' => 'boolean',
        'certificado_prueba' => 'boolean',
        'whatsapp_enabled' => 'boolean',
        'whatsapp_vinculado_at' => 'datetime',
    ];

    /** Tiene su número de WhatsApp vinculado (sesión WAHA activa al último control). */
    public function whatsappVinculado(): bool
    {
        return filled($this->whatsapp_session) && $this->whatsapp_vinculado_at !== null;
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    public function series(): HasMany
    {
        return $this->hasMany(Serie::class);
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }

    /** Lotes de Compras (uno por periodo). */
    public function lotes(): HasMany
    {
        return $this->hasMany(Lote::class);
    }

    /**
     * Credencial para SIRE y json.pe armada con los datos de la empresa (no se guarda:
     * las claves siguen solo en la empresa, cifradas).
     */
    public function credencialSire(): SireCredencial
    {
        return new SireCredencial([
            'ruc' => $this->ruc,
            'sol_usuario' => $this->sol_usuario,
            'sol_clave' => $this->sol_clave,
            'client_id' => $this->api_client_id,
            'client_secret' => $this->api_client_secret,
        ]);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public function nombreVisible(): string
    {
        return $this->nombre_comercial ?: $this->razon_social;
    }

    public function ambiente(): string
    {
        return $this->produccion ? 'produccion' : 'beta';
    }

    public function tieneSol(): bool
    {
        return filled($this->sol_usuario) && filled($this->sol_clave);
    }

    public function tieneSolSecundario(): bool
    {
        return filled($this->sol2_usuario) && filled($this->sol2_clave);
    }

    /**
     * Hay usuario para enviar a SUNAT: solo el secundario (el del perfil de
     * envío SEE). La única excepción es MODDATOS en beta.
     */
    public function tieneSolParaEnvio(): bool
    {
        return $this->usaModdatosEnBeta() ? $this->tieneSol() : $this->tieneSolSecundario();
    }

    public function usaModdatosEnBeta(): bool
    {
        return ! $this->produccion && $this->usaSolDePrueba();
    }

    public function tieneDomicilio(): bool
    {
        return filled($this->direccion) && preg_match('/^\d{6}$/', (string) $this->ubigeo) === 1
            && filled($this->departamento) && filled($this->provincia) && filled($this->distrito);
    }

    public function tieneCertificado(): bool
    {
        return filled($this->certificado_path);
    }

    public function certificadoVigente(): bool
    {
        return $this->tieneCertificado() && (! $this->certificado_vence_at || $this->certificado_vence_at->isFuture());
    }

    public function tieneApiSunat(): bool
    {
        return filled($this->api_client_id) && filled($this->api_client_secret);
    }

    public function codigoEstablecimiento(): string
    {
        $codigo = preg_replace('/\D/', '', (string) $this->cod_establecimiento);

        return $codigo !== '' ? str_pad($codigo, 4, '0', STR_PAD_LEFT) : '0000';
    }

    /** SUNAT no acepta comprobantes de un RUC que no está ACTIVO. */
    public function rucActivo(): bool
    {
        return $this->sunat_estado === null || mb_strtoupper($this->sunat_estado) === 'ACTIVO';
    }

    /**
     * Pasos del asistente y si están completos.
     *
     * @return array<string, bool>
     */
    public function pasos(): array
    {
        return [
            'datos' => filled($this->razon_social) && $this->rucActivo(),
            'domicilio' => $this->tieneDomicilio(),
            'certificado' => $this->certificadoVigente(),
            'sol' => $this->tieneSol() && $this->tieneSolParaEnvio(),
            'series' => $this->series()->where('ambiente', $this->ambiente())->where('activa', true)->exists(),
        ];
    }

    public function listaParaEmitir(): bool
    {
        return ! in_array(false, $this->pasos(), true);
    }

    /**
     * Producción solo después de una emisión aceptada en beta, con certificado
     * y SOL reales, y con un plan de pago (la prueba gratuita es solo beta).
     */
    public function puedePasarAProduccion(): bool
    {
        return ! $this->produccion && $this->listaParaEmitir()
            && $this->beta_aceptado_at !== null && ! $this->certificado_prueba
            && ! $this->usaSolDePrueba() && ! $this->cuenta?->enPrueba();
    }

    /**
     * Configura el usuario SOL público de SUNAT para beta (homologación).
     * No es un secreto: SUNAT lo publica y solo funciona en beta.
     */
    public function usarSolDePrueba(): void
    {
        if ($this->produccion) {
            throw new \RuntimeException('El usuario SOL de prueba solo funciona en beta.');
        }

        $this->update(['sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos']);
    }

    /** MODDATOS es el usuario SOL público de SUNAT para beta; no existe en producción. */
    public function usaSolDePrueba(): bool
    {
        return mb_strtoupper((string) $this->sol_usuario) === 'MODDATOS';
    }
}
