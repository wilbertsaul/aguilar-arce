<?php

namespace App\Services\Facturacion;

use App\Models\Empresa;
use Throwable;

/**
 * Revisión local de la configuración antes de emitir (portado de IziPay:
 * ConnectionTest). No llama a SUNAT: la conexión real se confirma con la
 * primera emisión en beta.
 */
class PruebaConexion
{
    public function __construct(private readonly CertificadoService $certificados) {}

    /**
     * @return array{ok: bool, mensaje: string, errores: list<string>, avisos: list<string>, detalles: list<string>}
     */
    public function ejecutar(Empresa $empresa): array
    {
        $errores = $avisos = $detalles = [];

        if (! $empresa->rucActivo()) {
            $errores[] = 'El RUC figura como '.$empresa->sunat_estado.' en SUNAT; no puede emitir comprobantes.';
        }
        if ($empresa->sunat_condicion && mb_strtoupper($empresa->sunat_condicion) !== 'HABIDO') {
            $avisos[] = 'El RUC figura como '.$empresa->sunat_condicion.'. SUNAT puede observar los comprobantes.';
        }

        if (! $empresa->tieneSol()) {
            $errores[] = 'Faltan el usuario y la clave SOL.';
        }
        if (! $empresa->produccion && $empresa->usaSolDePrueba()) {
            $detalles[] = 'En beta se envía con el usuario de pruebas de SUNAT (MODDATOS).';
        } elseif ($empresa->tieneSolSecundario()) {
            $detalles[] = 'Los comprobantes, resúmenes y bajas se envían con el usuario secundario '.$empresa->sol2_usuario.'; debe tener en SUNAT el perfil de envío de comprobantes (SEE - Del Contribuyente).';
        } elseif ($empresa->tieneSol()) {
            $avisos[] = 'Sin usuario secundario: se enviará con el usuario '.$empresa->sol_usuario.', que debe tener el perfil de envío de comprobantes en SUNAT.';
        }

        if (! $empresa->tieneDomicilio()) {
            $errores[] = 'Falta el domicilio fiscal completo. SUNAT rechaza comprobantes cuyo domicilio no coincide con la ficha RUC.';
        }

        if (! $empresa->series()->where('ambiente', $empresa->ambiente())->where('activa', true)->exists()) {
            $errores[] = 'No hay series activas para el ambiente '.$empresa->ambiente().'.';
        }

        $detalles[] = 'Ambiente: '.($empresa->produccion ? 'PRODUCCIÓN' : 'beta (pruebas, sin validez tributaria)').'.';
        $detalles[] = 'Establecimiento: '.$empresa->codigoEstablecimiento().'.';

        $pem = $this->certificados->contenido($empresa);

        if (blank($pem)) {
            $errores[] = 'No hay certificado digital cargado.';
        } else {
            try {
                $info = $this->certificados->inspeccionar($pem);
                $detalles[] = 'Certificado: '.($info['titular'] ?: 'sin titular').'.';

                if (! $info['tiene_clave_privada']) {
                    $errores[] = 'El certificado no incluye la clave privada.';
                }
                if ($empresa->certificado_prueba) {
                    $avisos[] = 'Usas un certificado de prueba: sirve solo en beta.';
                } elseif ($info['titular'] !== '' && ! str_contains(preg_replace('/\s+/', '', $info['titular']) ?? '', $empresa->ruc)) {
                    $avisos[] = 'El titular del certificado no menciona el RUC '.$empresa->ruc.'; SUNAT exige que sea de ese RUC.';
                }
                if ($info['vence']) {
                    $detalles[] = 'Vigencia hasta el '.date('d/m/Y', $info['vence']).'.';
                    if ($info['vence'] < time()) {
                        $errores[] = 'El certificado está vencido.';
                    } elseif ($info['vence'] - time() < 30 * 86400) {
                        $avisos[] = 'El certificado vence en menos de 30 días.';
                    }
                }
            } catch (Throwable $e) {
                $errores[] = $e->getMessage();
            }
        }

        return [
            'ok' => $errores === [],
            'mensaje' => $errores === []
                ? 'Configuración lista para emitir en '.$empresa->ambiente().'.'
                : 'Hay '.count($errores).' problema(s) por corregir.',
            'errores' => $errores,
            'avisos' => $avisos,
            'detalles' => $detalles,
        ];
    }
}
