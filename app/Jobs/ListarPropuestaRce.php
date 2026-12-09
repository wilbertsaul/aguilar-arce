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

        if ($lote->esCompras()) {
            $this->listarCompras($lote, $sire);

            return;
        }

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

    /**
     * Compras: solo se lista (no se descarga nada ni se gasta json.pe). Volver a
     * listar el periodo agrega los comprobantes nuevos y conserva lo ya descargado.
     */
    private function listarCompras(Lote $lote, SireRceService $sire): void
    {
        try {
            $empresa = $lote->empresa;

            if (! $empresa || ! $empresa->tieneSol() || ! $empresa->tieneApiSunat()) {
                throw new \RuntimeException('La empresa no tiene configurados el usuario SOL y las credenciales de API SUNAT.');
            }

            foreach ($sire->getPropuestaComprobantes($empresa->credencialSire(), $lote->periodo) as $item) {
                if ($item['ruc'] === '' || $item['serie'] === '') {
                    continue;
                }

                $datos = [
                    'razon_social_emisor' => mb_substr($item['razon_social'] ?? '', 0, 250) ?: null,
                    'ruc_receptor' => $item['ruc_receptor'] ?: $lote->ruc,
                    'fecha_emision' => $this->parseFecha($item['fecha']),
                    'total' => $item['total'] !== '' ? (float) str_replace(',', '', $item['total']) : null,
                    'moneda' => mb_substr($item['moneda'] ?? '', 0, 3) ?: null,
                ];

                $existente = LoteItem::firstOrNew([
                    'lote_id' => $lote->id,
                    'ruc_emisor' => $item['ruc'],
                    'tipo_comprobante' => $item['tipo'],
                    'serie' => $item['serie'],
                    'correlativo' => ltrim($item['numero'], '0') ?: '0',
                ]);

                $existente->fill($datos);
                $existente->estado ??= 'listado';
                $existente->save();
            }

            $lote->update([
                'estado' => 'listado',
                'total_items' => $lote->items()->count(),
                'error' => null,
                'finalizado_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);

            $lote->update([
                'estado' => 'error',
                'error' => mb_substr($e->getMessage(), 0, 500),
                'finalizado_at' => now(),
            ]);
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