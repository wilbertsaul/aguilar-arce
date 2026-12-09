<?php

namespace App\Services\Facturacion;

use App\Models\Cuenta;
use App\Services\CupoService;
use App\Services\DocumentoLookupService;
use Illuminate\Support\Facades\Cache;

/**
 * Consulta de DNI/RUC para el sistema de facturación: caché compartida gratis;
 * si no, 1 consulta DNI/RUC del plan (se devuelve si json.pe no respondió).
 *
 * Un "no encontrado" también se recuerda unos días (CONSULTAS_TTL_NO_ENCONTRADO_DIAS),
 * para que repetir la búsqueda de un documento inexistente no gaste otra consulta.
 */
class ConsultaDocumento
{
    public function __construct(
        private readonly DocumentoLookupService $lookup,
        private readonly CupoService $cupos,
    ) {}

    /**
     * @return array{ok: bool, mensaje?: string, nombre?: string, datos?: array<string, mixed>}
     */
    public function consultar(Cuenta $cuenta, string $documento): array
    {
        $documento = preg_replace('/\D/', '', $documento) ?? '';
        $tipo = DocumentoLookupService::tipo($documento);

        if ($tipo === null || ($tipo === 'RUC' && ! EmpresaService::rucValido($documento))) {
            return ['ok' => false, 'mensaje' => 'Ingresa un DNI de 8 dígitos o un RUC válido de 11.'];
        }

        if ($registro = $this->lookup->cacheado($tipo, $documento)) {
            return ['ok' => true, 'nombre' => $registro->nombre, 'datos' => $registro->datos ?? []];
        }

        if (Cache::has(self::claveNoEncontrado($tipo, $documento))) {
            return ['ok' => false, 'mensaje' => "El {$tipo} no aparece en el padrón (consultado hace poco)."];
        }

        if (! $this->lookup->isConfigured()) {
            return ['ok' => false, 'mensaje' => 'La consulta no está disponible; escribe los datos a mano.'];
        }

        if (! $this->cupos->consumir($cuenta, 'consultas_doc')) {
            return ['ok' => false, 'mensaje' => 'Agotaste las consultas DNI/RUC del mes; escribe los datos a mano.'];
        }

        $r = $this->lookup->consultarApi($tipo, $documento, 'facturacion');

        if (! $r['ok']) {
            if (($r['motivo'] ?? null) === 'no_encontrado') {
                // json.pe cobra la consulta igual: se recuerda para no volver a pagarla.
                Cache::put(self::claveNoEncontrado($tipo, $documento), true,
                    now()->addDays(max(1, (int) config('consultas.ttl_no_encontrado_dias', 7))));
            } else {
                $this->cupos->devolver($cuenta, 'consultas_doc');
            }

            return ['ok' => false, 'mensaje' => ($r['motivo'] ?? null) === 'no_encontrado'
                ? "El {$tipo} no aparece en el padrón."
                : 'No se pudo consultar ahora; escribe los datos a mano.'];
        }

        $guardado = $this->lookup->guardar($tipo, $documento, $r['nombre'], $r['datos'] ?? []);

        return ['ok' => true, 'nombre' => $guardado->nombre, 'datos' => $guardado->datos ?? []];
    }

    /** Sin el número en claro: la clave de caché no expone el documento. */
    private static function claveNoEncontrado(string $tipo, string $documento): string
    {
        return 'doc-no-encontrado:'.hash('sha256', $tipo.':'.$documento);
    }
}
