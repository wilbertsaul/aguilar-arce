<?php

namespace App\Http\Controllers;

use App\Jobs\ListarPreviewSunat;
use App\Services\JsonPe\JsonPeClientService;
use App\Services\Sunat\CupoDescargaSunat;
use App\Services\Sunat\DescargaComprobanteService;
use App\Services\Sunat\DescargaException;
use App\Services\Sunat\LlamadaJsonpeFallida;
use App\Services\Sunat\PreviewSunatStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class DescargaSunatController extends Controller
{
    private const TIPOS = [
        '01' => 'Factura',
        '03' => 'Boleta de venta',
        '07' => 'Nota de crédito',
        '08' => 'Nota de débito',
        '09' => 'Guía de remisión',
        '20' => 'Comprobante de retención',
        '40' => 'Comprobante de percepción',
    ];

    private const SESION_LISTADOS = 'descarga_sunat.listados';

    public function __construct(
        private readonly CupoDescargaSunat $cupo,
        private readonly PreviewSunatStore $store,
    ) {}

    public function index()
    {
        $config = [
            'jsonpeConfigurado' => app(JsonPeClientService::class)->isConfigured(),
            'tipos' => self::TIPOS,
            'limitePorIp' => (int) config('consultas.sunat_por_ip_dia', 1),
            'limitePorIpRuc' => (int) config('consultas.sunat_preview_por_ip_ruc_dia', 1),
            'globalDia' => $this->cupo->limiteGlobal(),
            'porPagina' => (int) config('consultas.sunat_preview_por_pagina', 10),
            'validos' => (int) config('consultas.sunat_preview_validos', 2),
        ];

        return view('pages.descarga-sunat', [
            'descargaConfig' => $config,
            'whatsapp' => \App\Models\Setting::get('contacto_whatsapp', '51957129087'),
        ]);
    }

    /**
     * Consulta individual (real): un comprobante específico.
     */
    public function consultar(Request $request, DescargaComprobanteService $descarga)
    {
        $validated = $request->validate([
            'ruc' => ['required', 'digits:11'],
            'sol_user' => ['required', 'string', 'max:50'],
            'sol_password' => ['required', 'string', 'max:100'],
            'ruc_emisor' => ['required', 'digits:11'],
            'tipo_comprobante' => ['required', 'in:'.implode(',', array_keys(self::TIPOS))],
            'serie' => ['required', 'regex:/^[A-Za-z0-9]{4}$/'],
            'correlativo' => ['required', 'digits_between:1,8'],
            'consentimiento' => ['accepted'],
        ], [
            'ruc.required' => 'Indique el RUC de su empresa.',
            'ruc.digits' => 'El RUC de la empresa debe tener 11 dígitos.',
            'sol_user.required' => 'Indique el usuario SOL principal.',
            'sol_password.required' => 'Indique la clave SOL.',
            'ruc_emisor.required' => 'Indique el RUC del emisor.',
            'ruc_emisor.digits' => 'El RUC del emisor debe tener 11 dígitos.',
            'tipo_comprobante.required' => 'Seleccione el tipo de comprobante.',
            'serie.required' => 'Indique la serie.',
            'serie.regex' => 'La serie debe tener 4 caracteres alfanuméricos.',
            'correlativo.required' => 'Indique el correlativo.',
            'correlativo.digits_between' => 'El correlativo debe tener entre 1 y 8 dígitos.',
            'consentimiento.accepted' => 'Debe aceptar el uso de sus credenciales SOL.',
        ]);

        $ip = $request->ip();
        $correlativo = ltrim($validated['correlativo'], '0') ?: '0';

        $lock = Cache::lock('descarga:sunat:lock:'.$ip, 300);
        if (! $lock->get()) {
            return $this->error('Ya tiene una descarga en proceso. Espere a que termine.', 429);
        }

        try {
            if ($this->cupo->ipAgotada($ip)) {
                return $this->error('Ya usó su consulta del día. Vuelva mañana.', 429);
            }

            if ($this->cupo->globalAgotado()) {
                return $this->error('Se alcanzó el límite diario de descargas. Intente mañana.', 429);
            }

            $resultado = $descarga->descargar(
                $validated['ruc'],
                $validated['sol_user'],
                $validated['sol_password'],
                $validated['ruc_emisor'],
                $validated['tipo_comprobante'],
                strtoupper($validated['serie']),
                $correlativo,
            );

            $this->cupo->consumirIndividual($ip);

            return $this->zip($resultado);
        } catch (DescargaException $e) {
            return $this->error($e->getMessage(), $e->status);
        } catch (LlamadaJsonpeFallida $e) {
            // La llamada llegó a json.pe y pudo cobrarse: consume el cupo del día
            // para que no se puedan gastar créditos con reintentos ilimitados.
            report($e);
            $this->cupo->consumirIndividual($ip);

            return $this->error($this->mensajeErrorJsonpe($e->getMessage()).' Se usó la consulta del día.', 422);
        } catch (Throwable $e) {
            report($e);

            return $this->error('No se pudo completar la descarga. Intente nuevamente.', 422);
        } finally {
            $lock->release();
        }
    }

    /**
     * Paso 2: inicia el listado del mes (SIRE). Responde al instante y la
     * página consulta el avance en `estadoListado`.
     */
    public function iniciarListado(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ruc' => ['required', 'digits:11'],
            'sol_user' => ['required', 'string', 'max:50'],
            'sol_password' => ['required', 'string', 'max:100'],
            'client_id' => ['required', 'string', 'max:200'],
            'client_secret' => ['required', 'string', 'max:200'],
            'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'consentimiento' => ['accepted'],
        ], [
            'ruc.required' => 'Indica el RUC de tu empresa.',
            'ruc.digits' => 'El RUC debe tener 11 dígitos.',
            'sol_user.required' => 'Indica el usuario SOL.',
            'sol_password.required' => 'Indica la clave SOL.',
            'client_id.required' => 'Indica el Client ID de tu aplicación en SUNAT.',
            'client_secret.required' => 'Indica el Client Secret de tu aplicación en SUNAT.',
            'periodo.required' => 'Selecciona el período.',
            'periodo.regex' => 'El período debe tener el formato AAAA-MM con un mes válido.',
            'consentimiento.accepted' => 'Debes autorizar el uso de tus credenciales para esta consulta.',
        ]);

        $periodo = str_replace('-', '', $validated['periodo']);

        if ($periodo > now()->format('Ym')) {
            return $this->error('El período no puede ser futuro.', 422);
        }

        $ip = $request->ip();
        $ruc = $validated['ruc'];

        if ($mensaje = $this->cupo->reservarListado($ip, $ruc)) {
            return $this->error($mensaje, 429);
        }

        $id = $this->store->crear([
            'estado' => 'listando',
            'ip' => $ip,
            'ruc' => $ruc,
            'periodo' => $periodo,
            'mensaje' => null,
            'creado_at' => now()->timestamp,
            'iniciado_at' => null,
            'credenciales' => [
                'sol_usuario' => $validated['sol_user'],
                'sol_clave' => $validated['sol_password'],
                'client_id' => $validated['client_id'],
                'client_secret' => $validated['client_secret'],
            ],
            'comprobantes' => [],
            'validos' => [],
            'muestra' => null,
            'intentos_muestra' => 0,
        ]);

        $request->session()->push(self::SESION_LISTADOS, $id);

        ListarPreviewSunat::dispatch($id);

        return response()->json(['ok' => true, 'id' => $id]);
    }

    /**
     * Estado del listado y, cuando está listo, la página pedida (10 por página).
     */
    public function estadoListado(Request $request, string $id): JsonResponse
    {
        $estado = $this->listadoDeSesion($request, $id);

        if (! $estado) {
            return $this->error('El listado expiró o no existe. Vuelve a consultarlo.', 404);
        }

        if ($estado['estado'] === 'listando' && ($mensaje = $this->listadoTrabado($estado))) {
            $estado['estado'] = 'error';
            $estado['mensaje'] = $mensaje;
            $estado['credenciales'] = null;
            $this->store->guardar($id, $estado);
            $this->cupo->liberarListado($estado['ip'], $estado['ruc']);
        }

        if ($estado['estado'] !== 'listo') {
            return response()->json([
                'ok' => true,
                'estado' => $estado['estado'],
                'mensaje' => $estado['mensaje'],
            ]);
        }

        $porPagina = (int) config('consultas.sunat_preview_por_pagina', 10);
        $total = count($estado['comprobantes']);
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min($paginas, max(1, (int) $request->query('pagina', 1)));
        $muestraUsada = $this->store->muestraUsada($id);

        $items = [];
        foreach (array_slice($estado['comprobantes'], ($pagina - 1) * $porPagina, $porPagina, true) as $i => $c) {
            $valido = in_array($i, $estado['validos'], true);

            $items[] = [
                'indice' => $i,
                'ruc_emisor' => $c['ruc_emisor'],
                'razon_social' => $c['razon_social'],
                'tipo' => $c['tipo'],
                'tipo_nombre' => self::TIPOS[$c['tipo']] ?? 'Tipo '.$c['tipo'],
                'serie' => $c['serie'],
                'numero' => $c['numero'],
                'fecha' => $c['fecha'],
                'total' => $c['total'],
                'habilitado' => $valido && ! $muestraUsada,
                'valido' => $valido,
                'descargado' => $estado['muestra'] === $i,
            ];
        }

        return response()->json([
            'ok' => true,
            'estado' => 'listo',
            'ruc' => $estado['ruc'],
            'periodo' => substr($estado['periodo'], 0, 4).'-'.substr($estado['periodo'], 4, 2),
            'total' => $total,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'por_pagina' => $porPagina,
            'validos' => count($estado['validos']),
            'muestra_usada' => $muestraUsada,
            'items' => $items,
        ]);
    }

    /**
     * Paso 3: descarga de muestra (1 por listado, solo de los comprobantes válidos).
     * Solo recibe el índice: los datos del comprobante salen del listado guardado.
     */
    public function descargarMuestra(Request $request, string $id, DescargaComprobanteService $descarga)
    {
        $request->validate(['indice' => ['required', 'integer', 'min:0']]);

        $estado = $this->listadoDeSesion($request, $id);

        if (! $estado || $estado['estado'] !== 'listo') {
            return $this->error('El listado expiró o no existe. Vuelve a consultarlo.', 404);
        }

        $indice = (int) $request->input('indice');

        if (! in_array($indice, $estado['validos'], true) || ! isset($estado['comprobantes'][$indice])) {
            return $this->error('Este comprobante no está disponible en la muestra. Contáctanos para acceder a todos.', 403);
        }

        if (empty($estado['credenciales']) || ! $this->store->tomarMuestra($id)) {
            return $this->error('Ya descargaste tu comprobante de muestra. Para los demás, contáctanos.', 409);
        }

        $c = $estado['comprobantes'][$indice];
        $cred = $estado['credenciales'];

        try {
            $resultado = $descarga->descargar(
                $estado['ruc'],
                $cred['sol_usuario'],
                $cred['sol_clave'],
                $c['ruc_emisor'],
                $c['tipo'],
                $c['serie'],
                $c['numero'],
            );
        } catch (LlamadaJsonpeFallida $e) {
            // La llamada llegó a json.pe y pudo cobrarse: cuenta como intento.
            report($e);

            $estado['intentos_muestra'] = (int) ($estado['intentos_muestra'] ?? 0) + 1;
            $restantes = (int) config('consultas.sunat_preview_intentos_muestra', 2) - $estado['intentos_muestra'];
            $mensaje = $this->mensajeErrorJsonpe($e->getMessage());

            if ($restantes > 0) {
                $this->store->guardar($id, $estado);
                $this->store->devolverMuestra($id);

                return $this->error($mensaje.' Te queda '.$restantes.' '.($restantes === 1 ? 'intento' : 'intentos').'; espera unos minutos antes de reintentar.', 422);
            }

            // Sin intentos: la muestra queda bloqueada y se borran las credenciales.
            $estado['credenciales'] = null;
            $this->store->guardar($id, $estado);

            return $this->error($mensaje.' Ya no quedan intentos para la muestra de este listado. Contáctanos y te ayudamos con la descarga.', 422);
        } catch (Throwable $e) {
            // No se llegó a json.pe (sin configurar, sin presupuesto…): no cuenta como intento.
            $this->store->devolverMuestra($id);

            if ($e instanceof DescargaException) {
                return $this->error($e->getMessage(), $e->status);
            }

            report($e);

            return $this->error('No se pudo completar la descarga. Intenta nuevamente.', 422);
        }

        // Muestra usada: ya no se necesitan las credenciales.
        $estado['muestra'] = $indice;
        $estado['credenciales'] = null;
        $this->store->guardar($id, $estado);

        return $this->zip($resultado);
    }

    /**
     * Detecta un listado que nunca empezó (no hay worker de cola) o que se
     * quedó colgado, para no dejar la página esperando indefinidamente.
     */
    private function listadoTrabado(array $estado): ?string
    {
        $ahora = now()->timestamp;
        $creado = (int) ($estado['creado_at'] ?? $ahora);
        $iniciado = $estado['iniciado_at'] ?? null;

        if ($iniciado === null && $ahora - $creado > (int) config('consultas.sunat_preview_espera_inicio_seg', 90)) {
            report(new \RuntimeException('Listado SUNAT sin procesar: no hay un worker de cola activo (php artisan queue:work).'));

            return 'El servicio de procesamiento no está activo en este momento. Intenta nuevamente en unos minutos; no se descontó tu cupo.';
        }

        if ($iniciado !== null && $ahora - (int) $iniciado > (int) config('consultas.sunat_preview_espera_max_seg', 360)) {
            return 'SUNAT tardó demasiado en preparar el listado. Intenta nuevamente en unos minutos; no se descontó tu cupo.';
        }

        return null;
    }

    private function listadoDeSesion(Request $request, string $id): ?array
    {
        if (! in_array($id, (array) $request->session()->get(self::SESION_LISTADOS, []), true)) {
            return null;
        }

        return $this->store->obtener($id);
    }

    private function zip(array $resultado): Response
    {
        $ruta = $resultado['zip'];

        return response()->streamDownload(function () use ($ruta) {
            readfile($ruta);
            @unlink($ruta);
        }, $resultado['nombre'], [
            'Content-Type' => 'application/zip',
            'X-Comprobante-Origen' => $resultado['origen'],
            'X-Comprobante-Cdr' => $resultado['cdr'] ? '1' : '0',
            'X-Comprobante-Pdf' => $resultado['pdf'],
        ]);
    }

    private function error(string $mensaje, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'mensaje' => $mensaje], $status);
    }

    private function mensajeErrorJsonpe(string $msg): string
    {
        $lower = mb_strtolower($msg);

        if (str_contains($lower, 'timeout') || str_contains($lower, 'timed out') || str_contains($lower, 'tiempo de espera')) {
            return 'El servicio de descarga no logró conectarse a SUNAT a tiempo. Intenta nuevamente en unos minutos.';
        }

        if (str_contains($lower, 'credencia') || str_contains($lower, 'usuario') || str_contains($lower, 'password') || str_contains($lower, 'autentic')) {
            return 'Credenciales SOL incorrectas. Verifique usuario y clave.';
        }

        if (str_contains($lower, 'no se pudo obtener') || str_contains($lower, 'no devolvió') || str_contains($lower, 'no contiene el xml')) {
            return 'No se pudo obtener el comprobante. Verifique los datos (RUC, tipo, serie, correlativo).';
        }

        return 'No se pudo completar la descarga. Intente nuevamente.';
    }
}
