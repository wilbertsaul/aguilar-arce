<?php

namespace App\Jobs;

use App\Models\Consumo;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\SireCredencial;
use App\Models\User;
use App\Services\Creditos\ComprobanteCacheService;
use App\Services\Creditos\JsonpeLedger;
use App\Services\JsonPe\JsonPeClientService;
use App\Services\Sunat\PdfComprobanteService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DescargarComprobanteLote implements ShouldQueue
{
    use Queueable;

    // Un solo intento: reintentar volvería a llamar (y pagar) a json.pe.
    public int $tries = 1;
    public int $timeout = 300;

    public function __construct(public int $loteId, public int $loteItemId) {}

    public function handle(
        JsonPeClientService $jsonpe,
        ComprobanteCacheService $cache,
        JsonpeLedger $ledger,
        PdfComprobanteService $pdfService
    ): void {
        $lote = Lote::find($this->loteId);
        $item = LoteItem::find($this->loteItemId);

        if (! $lote || ! $item) {
            return;
        }

        $user = User::find($lote->user_id);
        if (! $user) {
            return;
        }

        $ilimitado = $user->sinLimites();
        $sub = $user->suscripcionActiva();

        $cred = SireCredencial::where('user_id', $lote->user_id)
            ->where('ruc', $lote->ruc)
            ->first();

        $solUser = $cred?->sol_principal_usuario ?: $cred?->sol_usuario;
        $solPass = $cred?->sol_principal_clave ?: $cred?->sol_clave;

        try {
            $this->procesar($lote, $item, $user, $sub, $ilimitado, $jsonpe, $cache, $ledger, $pdfService, $solUser, $solPass);
        } catch (Throwable $e) {
            $item->update(['estado' => 'error', 'error' => $e->getMessage()]);
            $lote->increment('items_error');
            $this->empaquetarSiCorresponde($lote);
        }
    }

    private function procesar(
        Lote $lote,
        LoteItem $item,
        User $user,
        $sub,
        bool $ilimitado,
        JsonPeClientService $jsonpe,
        ComprobanteCacheService $cache,
        JsonpeLedger $ledger,
        PdfComprobanteService $pdfService,
        ?string $solUser,
        ?string $solPass
    ): void {
        $ruc = $lote->ruc;
        $rucEmisor = $item->ruc_emisor;
        $tipo = $item->tipo_comprobante;
        $serie = $item->serie;
        $correlativo = $item->correlativo;

        $hash = $cache->hash($rucEmisor, $tipo, $serie, $correlativo);
        $item->hash_cache = $hash;

        // Debito del paquete del cliente (salvo usuario de prueba).
        if (! $ilimitado) {
            if (! $sub || $sub->saldo() < 1) {
                $item->update(['estado' => 'sin_credito', 'error' => 'Sin consultas disponibles.']);
                $lote->increment('items_error');
                $this->empaquetarSiCorresponde($lote);
                return;
            }
            $sub->refresh();
            if ($sub->saldo() < 1) {
                $item->update(['estado' => 'sin_credito', 'error' => 'Sin consultas disponibles.']);
                $lote->increment('items_error');
                $this->empaquetarSiCorresponde($lote);
                return;
            }
        }

        $referencia = "lote:{$lote->id}:{$rucEmisor}-{$tipo}-{$serie}-{$correlativo}";
        $funcionLedger = $ilimitado ? 'prueba' : 'lote';
        $costoXml = (int) config('jsonpe.costo_xml', 10);
        $origen = 'cache';
        $creditosJsonpe = 0;

        $xmlData = $cache->get($hash);
        if ($xmlData === null) {
            if (! $ilimitado && ! $jsonpe->isConfigured()) {
                throw new \RuntimeException('Servicio no configurado.');
            }
            if (! $ilimitado && ! $ledger->tienePresupuesto('lote', $costoXml)) {
                throw new \RuntimeException('Servicio temporalmente sin capacidad.');
            }

            // Solo se pide el XML (su ZIP trae también el CDR); el PDF se
            // genera localmente a partir del XML, sin costo en json.pe.
            try {
                $xmlData = $jsonpe->descargarXml($ruc, (string) $solUser, (string) $solPass, $rucEmisor, $tipo, $serie, $correlativo);
            } catch (Throwable $e) {
                // json.pe cobra también los intentos fallidos: se registran
                // fuera de la transacción para que el gasto quede reflejado.
                $ledger->registrar($funcionLedger, $costoXml, $user->id, $referencia, [
                    'origen' => 'jsonpe',
                    'documentos' => 'xml',
                    'fallido' => true,
                    'error' => mb_substr($e->getMessage(), 0, 200),
                ]);
                $lote->increment('creditos_jsonpe', $costoXml);

                throw $e;
            }
            $creditosJsonpe = $costoXml;
            $origen = 'jsonpe';
            $ledger->registrar($funcionLedger, $creditosJsonpe, $user->id, $referencia, [
                'origen' => 'jsonpe',
                'documentos' => 'xml',
            ]);

            // Respaldo: si el ZIP del XML no trajo CDR, intentar /sunat/cdr.
            if (empty($xmlData['cdr'])) {
                try {
                    $cdr = $jsonpe->descargarCdr($rucEmisor, $tipo, $serie, $correlativo);
                    if ($cdr !== null) {
                        $xmlData['cdr'] = $cdr['cdr'];
                        $xmlData['cdr_nombre'] = $cdr['cdr_nombre'];
                    }
                } catch (Throwable $e) {
                    // CDR opcional; /sunat/cdr aun no disponible en json.pe.
                }
            }

            $xmlData['pdf'] = null;
            $cache->put($hash, $rucEmisor, $tipo, $serie, $correlativo, $xmlData, (int) config('jsonpe.cache_comprobantes_dias', 30));
        }

        DB::beginTransaction();
        try {
            // PDF: el de la caché si existe; si no, generado desde el XML.
            $pdf = $xmlData['pdf'] ?? null;
            if ($pdf === null) {
                try {
                    $pdf = $pdfService->generar($xmlData['xml'], $tipo);
                } catch (Throwable $e) {
                    report($e);
                }
            }

            $base = "descargas/{$lote->id}/{$rucEmisor}/{$serie}-".(ltrim($correlativo, '0') ?: '0');
            Storage::disk('local')->put("{$base}/{$serie}-{$correlativo}.xml", $xmlData['xml']);
            if (! empty($xmlData['cdr'])) {
                Storage::disk('local')->put("{$base}/R-{$serie}-{$correlativo}.xml", $xmlData['cdr']);
            }
            if ($pdf !== null) {
                Storage::disk('local')->put("{$base}/{$serie}-{$correlativo}.pdf", $pdf);
            }

            // Debito del paquete del cliente.
            if (! $ilimitado && $sub) {
                $sub->increment('consultas_usadas');
            }

            $item->update([
                'estado' => 'ok',
                'origen' => $origen,
                'creditos_jsonpe' => $creditosJsonpe,
                'error' => null,
            ]);

            Consumo::create([
                'user_id' => $user->id,
                'suscripcion_id' => $sub?->id,
                'tipo' => 'lote',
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

            $lote->increment('items_ok');
            $lote->increment('creditos_cliente', $ilimitado ? 0 : 1);
            $lote->increment('creditos_jsonpe', $creditosJsonpe);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $item->update(['estado' => 'error', 'error' => $e->getMessage()]);
            $lote->increment('items_error');
        }

        $this->empaquetarSiCorresponde($lote);
    }

    /**
     * El worker mató el job (p. ej. timeout): marcar el ítem para que el lote
     * pueda terminar de empaquetarse.
     */
    public function failed(?Throwable $e): void
    {
        $lote = Lote::find($this->loteId);
        $item = LoteItem::find($this->loteItemId);

        if (! $lote || ! $item || in_array($item->estado, ['ok', 'error', 'sin_credito'], true)) {
            return;
        }

        $item->update(['estado' => 'error', 'error' => 'La descarga tardó demasiado. Intenta nuevamente.']);
        $lote->increment('items_error');
        $this->empaquetarSiCorresponde($lote);
    }

    private function empaquetarSiCorresponde(Lote $lote): void
    {
        $lote->refresh();

        if ($lote->total_items <= 0) {
            return;
        }

        if ($lote->items_ok + $lote->items_error < $lote->total_items) {
            return;
        }

        $lock = \Illuminate\Support\Facades\Cache::lock("empaquetar_lote_{$lote->id}", 300);

        if ($lock->get()) {
            EmpaquetarLote::dispatch($lote->id);
        }
    }
}