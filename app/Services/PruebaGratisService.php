<?php

namespace App\Services;

use App\Models\Cuenta;
use App\Models\Plan;
use App\Models\PruebaGratis;
use App\Models\Suscripcion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Prueba gratuita del sistema de facturación: 15 días, solo ambiente beta y
 * cupos reducidos (plan "fact-prueba"). Una sola vez por DNI/RUC de
 * facturación y solo para cuentas que nunca tuvieron un plan.
 */
class PruebaGratisService
{
    public function __construct(private readonly SuscripcionService $suscripciones) {}

    public function plan(): ?Plan
    {
        return Plan::facturacion()->where('slug', Plan::SLUG_PRUEBA)->where('activo', true)->first();
    }

    /** El documento ya usó la prueba (aunque su cuenta se haya borrado). */
    public function documentoUsado(string $tipoDoc, string $numDoc): bool
    {
        return PruebaGratis::where('documento_hash', self::hash($tipoDoc, $numDoc))->exists();
    }

    /** Motivo por el que la cuenta no puede empezar la prueba, o null si puede. */
    public function motivoNoDisponible(Cuenta $cuenta): ?string
    {
        return match (true) {
            $this->plan() === null => 'La prueba gratuita no está disponible por ahora.',
            $cuenta->estaSuspendida() => 'Tu cuenta está suspendida.',
            $cuenta->suscripciones()->exists() => 'La prueba gratuita es solo para cuentas que aún no tuvieron un plan.',
            $this->documentoUsado($cuenta->fact_tipo_doc, $cuenta->fact_num_doc) => 'Ya se usó la prueba gratuita con el '.$cuenta->documentoFacturacion().'.',
            default => null,
        };
    }

    public function iniciar(Cuenta $cuenta): Suscripcion
    {
        return DB::transaction(function () use ($cuenta) {
            // Evita dos activaciones simultáneas de la misma cuenta.
            $cuenta = Cuenta::whereKey($cuenta->id)->lockForUpdate()->firstOrFail();

            if ($motivo = $this->motivoNoDisponible($cuenta)) {
                throw new RuntimeException($motivo);
            }

            try {
                PruebaGratis::create([
                    'documento_hash' => self::hash($cuenta->fact_tipo_doc, $cuenta->fact_num_doc),
                    'cuenta_id' => $cuenta->id,
                    'iniciada_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new RuntimeException('Ya se usó la prueba gratuita con el '.$cuenta->documentoFacturacion().'.');
            }

            $suscripcion = $this->suscripciones->activar($cuenta->owner_user_id, $this->plan()->id, null, $cuenta->id);
            $cuenta->update(['prueba_solicitada' => false]);

            return $suscripcion;
        });
    }

    /** El número no se guarda en claro: basta con saber si ya se usó. */
    public static function hash(string $tipoDoc, string $numDoc): string
    {
        return hash('sha256', $tipoDoc.':'.preg_replace('/\D/', '', $numDoc));
    }
}
