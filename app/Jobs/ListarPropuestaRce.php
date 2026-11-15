<?php

namespace App\Jobs;

use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\SireCredencial;
use App\Jobs\DescargarComprobanteLote;
use App\Services\Sunat\SireRceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ListarPropuestaRce implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct(public int $loteId) {}

    public function handle(SireRceService $sire): void
    {
        $lote = Lote::findOrFail($this->loteId);

        $lote->update([
            'estado' => 'listando',
            'iniciado_at' => $lote->iniciado_at ?? now(),
        ]);

        try {
            $cred = SireCredencial::where('user_id', $lote->user_id)
                ->where('ruc', $lote->ruc)
                ->first();

            if (! $cred) {
                throw new \RuntimeException('No hay credenciales SIRE configuradas para este RUC.');
            }

            $comprobantes = $sire->getPropuestaComprobantes($cred, $lote->periodo);

            $lote->update(['total_items' => count($comprobantes)]);

            if (count($comprobantes) === 0) {
                $lote->update([
                    'estado' => 'listo',
                    'finalizado_at' => now(),
                ]);
                return;
            }

            foreach ($comprobantes as $item) {
                $correlativo = ltrim($item['numero'], '0') ?: '0';

                $loteItem = LoteItem::create([
                    'lote_id' => $lote->id,
                    'ruc_emisor' => $item['ruc'],
                    'ruc_receptor' => $item['ruc_receptor'] ?: $lote->ruc,
                    'tipo_comprobante' => $item['tipo'],
                    'serie' => $item['serie'],
                    'correlativo' => $correlativo,
                    'fecha_emision' => $this->parseFecha($item['fecha']),
                    'total' => $item['total'] !== '' ? (float) str_replace(',', '', $item['total']) : null,
                    'estado' => 'pendiente',
                ]);

                DescargarComprobanteLote::dispatch($lote->id, $loteItem->id);
            }

            $lote->update(['estado' => 'descargando']);
        } catch (Throwable $e) {
            $lote->update([
                'estado' => 'error',
                'error' => $e->getMessage(),
                'finalizado_at' => now(),
            ]);

            throw $e;
        }
    }

    private function parseFecha(string $fecha): ?string
    {
        $fecha = trim($fecha);

        if ($fecha === '') {
            return null;
        }

        $dt = \DateTime::createFromFormat('d/m/Y', $fecha);

        return $dt !== false ? $dt->format('Y-m-d') : null;
    }
}