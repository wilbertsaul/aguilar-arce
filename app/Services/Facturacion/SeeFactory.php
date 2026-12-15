<?php

namespace App\Services\Facturacion;

use App\Models\Empresa;
use Greenter\See;
use Greenter\Ws\Services\SunatEndpoints;
use RuntimeException;

/**
 * Cliente Greenter (firma + envío SOAP) para una empresa (portado de IziPay).
 */
class SeeFactory
{
    public function __construct(private readonly CertificadoService $certificados) {}

    public function make(Empresa $empresa, bool $secundario = false): See
    {
        $this->exigirLista($empresa, $secundario);

        $certificado = $this->certificados->contenido($empresa);

        if (blank($certificado)) {
            throw new RuntimeException('No se encontró el certificado digital. Súbelo en la configuración de la empresa.');
        }

        [$usuario, $clave] = $this->credenciales($empresa, $secundario);

        $see = new See;
        $see->setCertificate($certificado);
        $see->setClaveSOL($empresa->ruc, $usuario, $clave);
        $see->setCachePath(storage_path('app/sunat/cache'));
        $see->setService($empresa->produccion ? SunatEndpoints::FE_PRODUCCION : SunatEndpoints::FE_BETA);

        return $see;
    }

    /**
     * Comprobantes, resúmenes y bajas salen solo con el usuario secundario de
     * SUNAT (el que tiene el perfil de envío SEE); el principal nunca se usa
     * para enviar. Única excepción: MODDATOS en beta. $secundario se conserva
     * por compatibilidad: todas las operaciones usan el mismo usuario.
     *
     * @return array{0: string, 1: string}
     */
    public function credenciales(Empresa $empresa, bool $secundario = false): array
    {
        if ($empresa->usaModdatosEnBeta()) {
            return [(string) $empresa->sol_usuario, (string) $empresa->sol_clave];
        }

        if (! $empresa->tieneSolSecundario()) {
            throw new RuntimeException(self::SIN_SECUNDARIO);
        }

        return [(string) $empresa->sol2_usuario, (string) $empresa->sol2_clave];
    }

    public const SIN_SECUNDARIO = 'Falta el usuario SOL secundario con el perfil de envío de comprobantes. Regístralo en la pestaña Clave SOL de la empresa.';

    public function exigirLista(Empresa $empresa, bool $secundario = false): void
    {
        if (strlen((string) $empresa->ruc) !== 11) {
            throw new RuntimeException('La empresa no tiene un RUC válido.');
        }

        if (! $empresa->tieneSolParaEnvio()) {
            throw new RuntimeException($empresa->usaModdatosEnBeta() ? 'Faltan el usuario y la clave SOL de la empresa.' : self::SIN_SECUNDARIO);
        }

        if (! $empresa->tieneCertificado()) {
            throw new RuntimeException('Falta el certificado digital de la empresa.');
        }

        if ($empresa->produccion && $empresa->certificado_prueba) {
            throw new RuntimeException('El certificado de prueba no sirve en producción. Sube el certificado real.');
        }

        if (! $empresa->tieneDomicilio()) {
            throw new RuntimeException('Falta el domicilio fiscal completo (dirección, ubigeo, departamento, provincia y distrito).');
        }
    }
}
