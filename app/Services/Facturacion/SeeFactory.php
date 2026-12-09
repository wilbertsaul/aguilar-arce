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
     * En beta el resumen diario y la baja pueden salir con el usuario principal
     * si no hay secundario. En producción nunca.
     *
     * @return array{0: string, 1: string}
     */
    public function credenciales(Empresa $empresa, bool $secundario = false): array
    {
        if ($secundario && $empresa->tieneSolSecundario()) {
            return [(string) $empresa->sol2_usuario, (string) $empresa->sol2_clave];
        }

        return [(string) $empresa->sol_usuario, (string) $empresa->sol_clave];
    }

    public function exigirLista(Empresa $empresa, bool $secundario = false): void
    {
        if (strlen((string) $empresa->ruc) !== 11) {
            throw new RuntimeException('La empresa no tiene un RUC válido.');
        }

        if (! $empresa->tieneSol()) {
            throw new RuntimeException('Faltan el usuario y la clave SOL de la empresa.');
        }

        if ($secundario && $empresa->produccion && ! $empresa->tieneSolSecundario()) {
            throw new RuntimeException('Esta operación requiere un usuario SOL secundario.');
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
