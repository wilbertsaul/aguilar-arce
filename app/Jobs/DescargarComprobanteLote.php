<?php

namespace App\Jobs;

use App\Models\Consumo;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\SireCredencial;
use App\Models\User;
use App\Services\CupoService;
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
        PdfComprobanteService $pdfService,
        CupoService $cupos
    ): void {
        $lote = Lote::find($this->loteId);
        $item = LoteItem::find($this->loteItemId);

        if (! $lote || ! $item) {
            return;
        }

        if ($lote->esCompras()) {
            try {
                $this->procesarCompra($lote, $item, $jsonpe, $cache, $ledger, $pdfService, $cupos);
            } catch (Throwable $e) {
                $item->update(['estado' => 'error', 'error' => mb_substr($e->getMessage(), 0, 500)]);
                $lote->increment('items_error');
            }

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

            $xmlData = $this->descargarDeJsonpe($jsonpe, $cache, $ledger, $lote, $item, $hash, $solUser, $solPass, $funcionLedger, $costoXml, $referencia);
            $creditosJsonpe = $costoXml;
            $origen = 'jsonpe';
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
     * Compras de una empresa del sistema de facturación: cobra del cupo mensual
     * del plan solo lo que se trae de json.pe (lo que sale de la caché no cuesta),
     * con las credenciales SOL de la empresa. No arma ZIP: los archivos se bajan
     * uno a uno o en un ZIP que se genera al pedirlo.
     */
    private function procesarCompra(
        Lote $lote,
        LoteItem $item,
        JsonPeClientService $jsonpe,
        ComprobanteCacheService $cache,
        JsonpeLedger $ledger,
        PdfComprobanteService $pdfService,
        CupoService $cupos
    ): void {
        $empresa = $lote->empresa;
        $cuenta = $empresa?->cuenta;

        if (! $empresa || ! $cuenta) {
            throw new \RuntimeException('La empresa ya no existe.');
        }

        $hash = $cache->hash($item->ruc_emisor, $item->tipo_comprobante, $item->serie, $item->correlativo);
        $item->hash_cache = $hash;

        $costoXml = (int) config('jsonpe.costo_xml', 10);
        $origen = 'cache';
        $creditosJsonpe = 0;
        $xmlData = $cache->get($hash);

        if ($xmlData === null) {
            if (! $jsonpe->isConfigured()) {
                throw new \RuntimeException('El servicio de descargas no está disponible.');
            }

            if (! $cupos->consumir($cuenta, 'compras')) {
                $item->update(['estado' => 'sin_credito', 'error' => 'Sin descargas de compras disponibles en tu plan este mes.']);
                $lote->increment('items_error');

                return;
            }

            if (! $ledger->tienePresupuesto('facturacion', $costoXml)) {
                $cupos->devolver($cuenta, 'compras');

                throw new \RuntimeException('El servicio de descargas está temporalmente sin capacidad. Intenta más tarde.');
            }

            $referencia = "compras:{$lote->id}:{$item->ruc_emisor}-{$item->tipo_comprobante}-{$item->serie}-{$item->correlativo}";

            try {
                $xmlData = $this->descargarDeJsonpe($jsonpe, $cache, $ledger, $lote, $item, $hash,
                    $empresa->sol_usuario, $empresa->sol_clave, 'facturacion', $costoXml, $referencia);
            } catch (Throwable $e) {
                // El cliente no paga un intento fallido (json.pe sí lo cobra y queda en el ledger).
                $cupos->devolver($cuenta, 'compras');

                throw $e;
            }

            $origen = 'jsonpe';
            $creditosJsonpe = $costoXml;
        }

        $pdf = $xmlData['pdf'] ?? null;
        if ($pdf === null) {
            try {
                $pdf = $pdfService->generar($xmlData['xml'], $item->tipo_comprobante);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $disco = Storage::disk('local');
        $disco->put($item->archivo('xml'), $xmlData['xml']);
        if (! empty($xmlData['cdr'])) {
            $disco->put($item->archivo('cdr'), $xmlData['cdr']);
        }
        if ($pdf !== null) {
            $disco->put($item->archivo('pdf'), $pdf);
        }

        DB::transaction(function () use ($lote, $item, $origen, $creditosJsonpe) {
            $item->update(['estado' => 'ok', 'origen' => $origen, 'creditos_jsonpe' => $creditosJsonpe, 'error' => null]);
            $lote->increment('items_ok');
            $lote->increment('creditos_cliente', $origen === 'jsonpe' ? 1 : 0);
            $lote->increment('creditos_jsonpe', $creditosJsonpe);
        });
    }

    /**
     * Pide el XML a json.pe (su ZIP trae también el CDR; el PDF se genera aquí
     * desde el XML, sin costo), lo registra en el ledger y lo deja en la caché.
     * json.pe cobra también los intentos fallidos: se registran igual.
     */
    private function descargarDeJsonpe(
        JsonPeClientService $jsonpe,
        ComprobanteCacheService $cache,
        JsonpeLedger $ledger,
        Lote $lote,
        LoteItem $item,
        string $hash,
        ?string $solUser,
        ?string $solPass,
        string $funcion,
        int $costo,
        string $referencia
    ): array {
        try {
            $xmlData = $jsonpe->descargarXml($lote->ruc, (string) $solUser, (string) $solPass,
                $item->ruc_emisor, $item->tipo_comprobante, $item->serie, $item->correlativo);
        } catch (Throwable $e) {
            $ledger->registrar($funcion, $costo, $lote->user_id, $referencia, [
                'origen' => 'jsonpe',
                'documentos' => 'xml',
                'fallido' => true,
                'error' => mb_substr($e->getMessage(), 0, 200),
            ]);
            $lote->increment('creditos_jsonpe', $costo);

            throw $e;
        }

        $ledger->registrar($funcion, $costo, $lote->user_id, $referencia, [
            'origen' => 'jsonpe',
            'documentos' => 'xml',
        ]);

        // Respaldo: si el ZIP del XML no trajo CDR, intentar /sunat/cdr.
        if (empty($xmlData['cdr'])) {
            try {
                $cdr = $jsonpe->descargarCdr($item->ruc_emisor, $item->tipo_comprobante, $item->serie, $item->correlativo);
                if ($cdr !== null) {
                    $xmlData['cdr'] = $cdr['cdr'];
                    $xmlData['cdr_nombre'] = $cdr['cdr_nombre'];
                }
            } catch (Throwable $e) {
                // CDR opcional; /sunat/cdr aun no disponible en json.pe.
            }
        }

        $xmlData['pdf'] = null;
        $cache->put($hash, $item->ruc_emisor, $item->tipo_comprobante, $item->serie, $item->correlativo,
            $xmlData, (int) config('jsonpe.cache_comprobantes_dias', 30));

        return $xmlData;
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

        if (! $lote->esCompras()) {
            $this->empaquetarSiCorresponde($lote);
        }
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