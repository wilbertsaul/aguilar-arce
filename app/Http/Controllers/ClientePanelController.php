<?php

namespace App\Http\Controllers;

use App\Models\Consumo;
use App\Models\Pedido;
use App\Models\Plan;
use App\Models\SireCredencial;
use App\Services\Creditos\ComprobanteCacheService;
use App\Services\Creditos\JsonpeLedger;
use App\Services\JsonPe\JsonPeClientService;
use App\Services\Sunat\XmlComprobanteParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

class ClientePanelController extends Controller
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

    public function panel(Request $request)
    {
        $user = $request->user();
        $sub = $user->suscripcionActiva();

        $sireCreds = SireCredencial::where('user_id', $user->id)->orderBy('ruc')->get();

        return view('pages.cliente-panel', [
            'user' => $user,
            'suscripcion' => $sub,
            'planes' => Plan::descargas()->where('activo', true)->orderBy('orden')->get(),
            'pedidos' => Pedido::where('user_id', $user->id)->latest()->limit(10)->get(),
            'tipos' => self::TIPOS,
            'consumos' => $user->consumos()->latest()->limit(20)->get(),
            'whatsapp' => \App\Models\Setting::get('contacto_whatsapp', '51957129087'),
            'sireCreds' => $sireCreds,
        ]);
    }

    public function descargar(
        Request $request,
        JsonPeClientService $jsonpe,
        XmlComprobanteParser $parser,
        ComprobanteCacheService $cache,
        JsonpeLedger $ledger
    ) {
        $user = $request->user();
        $sub = $user->suscripcionActiva();
        $ilimitado = $user->sinLimites();

        if (! $ilimitado && (! $sub || $sub->saldo() < 1)) {
            return response()->json(['ok' => false, 'mensaje' => 'Sin consultas disponibles. Contacta para renovar.'], 402);
        }

        $validated = $request->validate([
            'ruc' => ['required', 'digits:11'],
            'sol_user' => ['required', 'string', 'max:50'],
            'sol_password' => ['required', 'string', 'max:100'],
            'ruc_emisor' => ['required', 'digits:11'],
            'tipo_comprobante' => ['required', 'in:'.implode(',', array_keys(self::TIPOS))],
            'serie' => ['required', 'regex:/^[A-Z0-9]{4}$/'],
            'correlativo' => ['required', 'digits_between:1,8'],
        ]);

        $ruc = $validated['ruc'];
        $solUser = $validated['sol_user'];
        $solPassword = $validated['sol_password'];
        $rucEmisor = $validated['ruc_emisor'];
        $tipo = $validated['tipo_comprobante'];
        $serie = strtoupper($validated['serie']);
        $correlativo = ltrim($validated['correlativo'], '0') ?: '0';

        if (! $jsonpe->isConfigured()) {
            return response()->json(['ok' => false, 'mensaje' => 'Servicio no configurado.'], 503);
        }

        $hash = $cache->hash($rucEmisor, $tipo, $serie, $correlativo);

        DB::beginTransaction();
        try {
            if (! $ilimitado) {
                $sub->refresh();
                if ($sub->saldo() < 1) {
                    DB::rollBack();
                    return response()->json(['ok' => false, 'mensaje' => 'Sin consultas disponibles.'], 402);
                }
            }

            $origen = 'jsonpe';
            $creditosJsonpe = 0;
            $cached = $cache->get($hash);

            if ($cached !== null) {
                $xmlData = $cached;
                $origen = 'cache';
            } else {
                if (! $ilimitado && ! $ledger->tienePresupuesto('descarga_cliente', 10)) {
                    DB::rollBack();
                    return response()->json(['ok' => false, 'mensaje' => 'Servicio temporalmente sin capacidad. Intente m�s tarde.'], 503);
                }

                $xml = $jsonpe->descargarXml($ruc, $solUser, $solPassword, $rucEmisor, $tipo, $serie, $correlativo);
                $creditosJsonpe = 10;

                // El PDF es un segundo consumo real en json.pe (10 creditos).
                $pdf = null;
                if ($ilimitado || $ledger->tienePresupuesto('descarga_cliente', 20)) {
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
            }

            $pdf = $xmlData['pdf'] ?? null;

            $tmpZip = tempnam(sys_get_temp_dir(), 'descarga_').'.zip';
            $zip = new ZipArchive;
            if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('No se pudo crear el ZIP.');
            }
            $zip->addFromString($xmlData['xml_nombre'] ?: "{$serie}-{$correlativo}.xml", $xmlData['xml']);
            if (! empty($xmlData['cdr'])) {
                $zip->addFromString($xmlData['cdr_nombre'] ?: "R-{$serie}-{$correlativo}.xml", $xmlData['cdr']);
            }
            if ($pdf !== null) {
                $zip->addFromString("{$serie}-{$correlativo}.pdf", $pdf);
            }
            $zip->close();

            // Descontar 1 consulta del paquete del cliente (salvo usuarios de prueba).
            if (! $ilimitado && $sub) {
                $sub->increment('consultas_usadas');
            }

            Consumo::create([
                'user_id' => $user->id,
                'suscripcion_id' => $sub?->id,
                'tipo' => 'individual',
                'ruc_emisor' => $rucEmisor,
                'tipo_comprobante' => $tipo,
                'serie' => $serie,
                'correlativo' => $correlativo,
                'origen' => $origen,
                'creditos_cliente' => $ilimitado ? 0 : 1,
                'creditos_jsonpe' => $creditosJsonpe,
                'documentos' => [
                    'xml' => true,
                    'cdr' => ! empty($xmlData['cdr']),
                    'pdf' => $pdf !== null,
                ],
            ]);

            if ($creditosJsonpe > 0) {
                $ledger->registrar($ilimitado ? 'prueba' : 'descarga_cliente', $creditosJsonpe, $user->id, $rucEmisor.'-'.$tipo.'-'.$serie.'-'.$correlativo, [
                    'origen' => 'jsonpe',
                ]);
            }

            DB::commit();

            $zipNombre = "{$rucEmisor}-{$tipo}-{$serie}-{$correlativo}.zip";
            return response()->streamDownload(function () use ($tmpZip) {
                readfile($tmpZip);
                @unlink($tmpZip);
            }, $zipNombre, ['Content-Type' => 'application/zip']);
        } catch (Throwable $e) {
            DB::rollBack();
            return response()->json(['ok' => false, 'mensaje' => 'No se pudo completar la descarga: '.$e->getMessage()], 422);
        }
    }
}
