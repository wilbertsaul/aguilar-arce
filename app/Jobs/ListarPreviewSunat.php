<?php

namespace App\Jobs;

use App\Models\SireCredencial;
use App\Services\Sunat\CupoDescargaSunat;
use App\Services\Sunat\PdfComprobanteService;
use App\Services\Sunat\PreviewSunatStore;
use App\Services\Sunat\SireRceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Lista la propuesta RCE (SIRE) de un período para el flujo público de
 * /descarga-sunat. Solo recibe el id del listado: las credenciales viven
 * cifradas en PreviewSunatStore y nunca se guardan en la base de datos.
 */
class ListarPreviewSunat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public string $previewId) {}

    public function handle(SireRceService $sire, PreviewSunatStore $store, CupoDescargaSunat $cupo): void
    {
        $estado = $store->obtener($this->previewId);

        if (! $estado || ($estado['estado'] ?? null) !== 'listando' || empty($estado['credenciales'])) {
            return;
        }

        $estado['iniciado_at'] = now()->timestamp;
        $store->guardar($this->previewId, $estado);

        // Modelo en memoria: NO se guarda (sin save()).
        $cred = new SireCredencial([
            'ruc' => $estado['ruc'],
            'sol_usuario' => $estado['credenciales']['sol_usuario'],
            'sol_clave' => $estado['credenciales']['sol_clave'],
            'client_id' => $estado['credenciales']['client_id'],
            'client_secret' => $estado['credenciales']['client_secret'],
        ]);

        try {
            $filas = $sire->getPropuestaComprobantes($cred, $estado['periodo']);
        } catch (Throwable $e) {
            report($e);
            $this->fallar($store, $cupo, $estado, $this->mensajeError($e->getMessage()));

            return;
        }

        $comprobantes = [];

        foreach ($filas as $fila) {
            $comprobantes[] = [
                'ruc_emisor' => (string) $fila['ruc'],
                'razon_social' => (string) ($fila['razon_social'] ?? ''),
                'tipo' => (string) $fila['tipo'],
                'serie' => strtoupper((string) $fila['serie']),
                'numero' => ltrim((string) $fila['numero'], '0') ?: '0',
                'fecha' => (string) $fila['fecha'],
                'total' => (string) $fila['total'],
            ];
        }

        if ($comprobantes === []) {
            $estado['estado'] = 'vacio';
            $estado['mensaje'] = 'SUNAT no registra comprobantes en la propuesta de compras (RCE) de ese período.';
            $estado['credenciales'] = null;
            $store->guardar($this->previewId, $estado);
            // Un período vacío no gasta cupo.
            $cupo->liberarListado($estado['ip'], $estado['ruc']);

            return;
        }

        $estado['estado'] = 'listo';
        $estado['comprobantes'] = $comprobantes;
        $estado['validos'] = $this->elegirValidos($comprobantes);
        $estado['mensaje'] = null;
        $store->guardar($this->previewId, $estado);
    }

    /**
     * Si el job muere (timeout, worker caído) se libera el cupo y se informa.
     */
    public function failed(?Throwable $e): void
    {
        $store = app(PreviewSunatStore::class);
        $estado = $store->obtener($this->previewId);

        if ($estado && ($estado['estado'] ?? null) === 'listando') {
            $this->fallar($store, app(CupoDescargaSunat::class), $estado, 'SUNAT tardó demasiado en responder. Intenta nuevamente en unos minutos.');
        }
    }

    /**
     * Índices de los comprobantes descargables: los primeros N de un tipo
     * soportado (prioriza facturas y boletas) con serie válida.
     *
     * @return list<int>
     */
    private function elegirValidos(array $comprobantes): array
    {
        $n = (int) config('consultas.sunat_preview_validos', 2);
        $soportado = fn (array $c) => isset(PdfComprobanteService::TIPOS[$c['tipo']])
            && preg_match('/^[A-Z0-9]{4}$/', $c['serie']) === 1
            && preg_match('/^\d{11}$/', $c['ruc_emisor']) === 1;

        $preferidos = [];
        $otros = [];

        foreach ($comprobantes as $i => $c) {
            if (! $soportado($c)) {
                continue;
            }
            if (in_array($c['tipo'], ['01', '03'], true)) {
                $preferidos[] = $i;
            } else {
                $otros[] = $i;
            }
        }

        return array_slice(array_merge($preferidos, $otros), 0, $n);
    }

    private function fallar(PreviewSunatStore $store, CupoDescargaSunat $cupo, array $estado, string $mensaje): void
    {
        $estado['estado'] = 'error';
        $estado['mensaje'] = $mensaje;
        $estado['credenciales'] = null;
        $store->guardar($this->previewId, $estado);
        $cupo->liberarListado($estado['ip'], $estado['ruc']);
    }

    private function mensajeError(string $msg): string
    {
        $m = mb_strtolower($msg);

        if (str_contains($m, 'autenticación sunat') || str_contains($m, 'invalid_client') || str_contains($m, 'invalid_grant') || str_contains($m, 'unauthorized')) {
            return 'SUNAT rechazó las credenciales. Revisa el usuario y la clave SOL, y que el Client ID y el Client Secret sean correctos y estén vigentes.';
        }

        if (str_contains($m, 'no terminó')) {
            return 'SUNAT tardó demasiado en preparar el listado. Intenta nuevamente en unos minutos.';
        }

        if (str_contains($m, 'exportando propuesta') || str_contains($m, 'numticket')) {
            return 'SUNAT no entregó la propuesta de ese período. Verifica que el período tenga información en SIRE y que la aplicación tenga acceso al SIRE.';
        }

        return 'No se pudo obtener el listado desde SUNAT. Intenta nuevamente más tarde.';
    }
}
