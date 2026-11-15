<?php

namespace App\Http\Controllers;

use App\Services\Creditos\ComprobanteCacheService;
use App\Services\Creditos\JsonpeLedger;
use App\Services\JsonPe\JsonPeClientService;
use App\Services\Sunat\XmlComprobanteParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

class DescargaSunatController extends Controller
{
    private const TIPOS = [
        '01' => 'Factura',
        '03' => 'Boleta de venta',
        '07' => 'Nota de cr�dito',
        '08' => 'Nota de d�bito',
        '09' => 'Gu�a de remisi�n',
        '20' => 'Comprobante de retenci�n',
        '40' => 'Comprobante de percepci�n',
    ];

    public function index()
    {
        $jsonpe = app(JsonPeClientService::class);

        $config = [
            'jsonpeConfigurado' => $jsonpe->isConfigured(),
            'tipos' => self::TIPOS,
            'limitePorIp' => (int) config('consultas.sunat_por_ip_dia', 1),
            'globalDia' => (int) config('consultas.sunat_global_dia', 10),
        ];

        return view('pages.descarga-sunat', [
            'descargaConfig' => $config,
            'whatsapp' => \App\Models\Setting::get('contacto_whatsapp', '51957129087'),
        ]);
    }

    public function consultar(
        Request $request,
        JsonPeClientService $jsonpe,
        XmlComprobanteParser $parser,
        ComprobanteCacheService $cache,
        JsonpeLedger $ledger
    ) {
        $validated = $request->validate([
            'ruc' => ['required', 'digits:11'],
            'sol_user' => ['required', 'string', 'max:50'],
            'sol_password' => ['required', 'string', 'max:100'],
            'ruc_emisor' => ['required', 'digits:11'],
            'tipo_comprobante' => ['required', 'in:'.implode(',', array_keys(self::TIPOS))],
            'serie' => ['required', 'regex:/^[A-Z0-9]{4}$/'],
            'correlativo' => ['required', 'digits_between:1,8'],
            'consentimiento' => ['accepted'],
        ], [
            'ruc.required' => 'Indique el RUC de su empresa.',
            'ruc.digits' => 'El RUC de la empresa debe tener 11 d�gitos.',
            'sol_user.required' => 'Indique el usuario SOL principal.',
            'sol_password.required' => 'Indique la clave SOL.',
            'ruc_emisor.required' => 'Indique el RUC del emisor.',
            'ruc_emisor.digits' => 'El RUC del emisor debe tener 11 d�gitos.',
            'tipo_comprobante.required' => 'Seleccione el tipo de comprobante.',
            'serie.required' => 'Indique la serie.',
            'serie.regex' => 'La serie debe tener 4 caracteres alfanum�ricos.',
            'correlativo.required' => 'Indique el correlativo.',
            'correlativo.digits_between' => 'El correlativo debe tener entre 1 y 8 d�gitos.',
            'consentimiento.accepted' => 'Debe aceptar el uso de sus credenciales SOL.',
        ]);

        $ip = $request->ip();
        $ruc = $validated['ruc'];
        $solUser = $validated['sol_user'];
        $solPassword = $validated['sol_password'];
        $rucEmisor = $validated['ruc_emisor'];
        $tipo = $validated['tipo_comprobante'];
        $serie = strtoupper($validated['serie']);
        $correlativo = ltrim($validated['correlativo'], '0');
        if ($correlativo === '') {
            $correlativo = '0';
        }

        if (! $jsonpe->isConfigured()) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'El servicio de descarga no est� configurado.',
            ], 503);
        }

        $lockKey = 'descarga:sunat:lock:'.$ip;
        $lock = Cache::lock($lockKey, 300);
        if (! $lock->get()) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'Ya tiene una descarga en proceso. Espere a que termine.',
            ], 429);
        }

        try {
            $porIpDia = (int) config('consultas.sunat_por_ip_dia', 1);
            $usadasIp = (int) Cache::get('descarga:sunat:ip:'.$ip.':'.now()->toDateString(), 0);
            if ($usadasIp >= $porIpDia) {
                return response()->json([
                    'ok' => false,
                    'mensaje' => "Ya us� su consulta del d�a. Vuelva ma�ana.",
                ], 429);
            }

            $globalDia = (int) config('consultas.sunat_global_dia', 10);
            $usadasGlobal = (int) Cache::get('descarga:sunat:global:'.now()->toDateString(), 0);
            if ($usadasGlobal >= $globalDia) {
                return response()->json([
                    'ok' => false,
                    'mensaje' => 'Se alcanz� el l�mite diario de descargas. Intente ma�ana.',
                ], 429);
            }

            $hash = $cache->hash($rucEmisor, $tipo, $serie, $correlativo);
            $cached = $cache->get($hash);

            if ($cached !== null) {
                $xmlData = $cached;
                $origen = 'cache';
                $creditosJsonpe = 0;
            } else {
                if (! $ledger->tienePresupuesto('descarga_simulador', 10)) {
                    return response()->json([
                        'ok' => false,
                        'mensaje' => 'Servicio temporalmente sin capacidad. Intente ma�ana.',
                    ], 503);
                }

                $xml = $jsonpe->descargarXml($ruc, $solUser, $solPassword, $rucEmisor, $tipo, $serie, $correlativo);
                $creditosJsonpe = 10;

                $meta = [];
                try {
                    $meta = $parser->parse($xml['xml'], $tipo);
                } catch (Throwable $e) {
                    $meta = [];
                }

                // El PDF es un segundo consumo real en json.pe (10 creditos).
                $pdf = null;
                if ($ledger->tienePresupuesto('descarga_simulador', 20)) {
                    try {
                        $pdf = $jsonpe->descargarPdf($ruc, $solUser, $solPassword, $rucEmisor, $tipo, $serie, $correlativo);
                        $creditosJsonpe += 10;
                    } catch (Throwable $e) {
                        // PDF opcional
                    }
                }

                // Respaldo: si el ZIP del XML no trajo CDR, intentar /sunat/cdr.
                if (empty($xml['cdr'])) {
                    try {
                        $cdr = $jsonpe->descargarCdr($rucEmisor, $tipo, $serie, $correlativo);
                        if ($cdr !== null) {
                            $xml['cdr'] = $cdr['cdr'];
                            $xml['cdr_nombre'] = $cdr['cdr_nombre'];
                        }
                    } catch (Throwable $e) {
                        // CDR opcional; /sunat/cdr aun no disponible en json.pe.
                    }
                }

                $xml['pdf'] = $pdf;
                $xmlData = $xml;

                $cache->put($hash, $rucEmisor, $tipo, $serie, $correlativo, $xmlData, (int) config('jsonpe.cache_comprobantes_dias', 30));

                $origen = 'jsonpe';

                $ledger->registrar('descarga_simulador', $creditosJsonpe, null, $rucEmisor.'-'.$tipo.'-'.$serie.'-'.$correlativo, [
                    'origen' => 'jsonpe',
                ]);
            }

            $pdf = $xmlData['pdf'] ?? null;

            $tmpZip = tempnam(sys_get_temp_dir(), 'descarga_').'.zip';
            $zip = new ZipArchive;
            if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('No se pudo crear el archivo ZIP.');
            }

            $zip->addFromString($xmlData['xml_nombre'] ?: "{$serie}-{$correlativo}.xml", $xmlData['xml']);
            if (! empty($xmlData['cdr'])) {
                $zip->addFromString($xmlData['cdr_nombre'] ?: "R-{$serie}-{$correlativo}.xml", $xmlData['cdr']);
            }
            if ($pdf !== null) {
                $zip->addFromString("{$serie}-{$correlativo}.pdf", $pdf);
            }
            $zip->close();

            $ttl = max(60, now()->diffInSeconds(now()->endOfDay()) + 1);
            $ipKey = 'descarga:sunat:ip:'.$ip.':'.now()->toDateString();
            Cache::add($ipKey, 0, $ttl);
            Cache::increment($ipKey);
            $globalKey = 'descarga:sunat:global:'.now()->toDateString();
            Cache::add($globalKey, 0, $ttl);
            Cache::increment($globalKey);

            $zipNombre = "{$rucEmisor}-{$tipo}-{$serie}-{$correlativo}.zip";

            return response()->streamDownload(function () use ($tmpZip) {
                readfile($tmpZip);
                @unlink($tmpZip);
            }, $zipNombre, [
                'Content-Type' => 'application/zip',
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'mensaje' => $this->mensajeError($e->getMessage()),
            ], 422);
        } finally {
            $lock->release();
        }
    }

    private function mensajeError(string $msg): string
    {
        $lower = strtolower($msg);
        if (str_contains($lower, 'credencia') || str_contains($lower, 'usuario') || str_contains($lower, 'password') || str_contains($lower, 'autentic')) {
            return 'Credenciales SOL incorrectas. Verifique usuario y clave.';
        }
        if (str_contains($lower, 'no se pudo obtener') || str_contains($lower, 'no devolvi�')) {
            return 'No se pudo obtener el comprobante. Verifique los datos (RUC, tipo, serie, correlativo).';
        }
        return 'No se pudo completar la descarga. Intente nuevamente.';
    }
}
