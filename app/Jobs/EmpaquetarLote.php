<?php

namespace App\Jobs;

use App\Models\Lote;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

class EmpaquetarLote implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct(public int $loteId) {}

    public function handle(): void
    {
        $lote = Lote::findOrFail($this->loteId);

        $lote->update(['estado' => 'empaquetando']);

        try {
            $zipRelativo = "descargas/lote_{$lote->periodo}_{$lote->id}.zip";
            $zipRuta = Storage::disk('local')->path($zipRelativo);

            if (! is_dir(dirname($zipRuta))) {
                mkdir(dirname($zipRuta), 0775, true);
            }

            $origen = Storage::disk('local')->path("descargas/{$lote->id}");

            $zip = new ZipArchive;
            $zip->open($zipRuta, ZipArchive::CREATE | ZipArchive::OVERWRITE);

            if (is_dir($origen)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($origen, RecursiveDirectoryIterator::SKIP_DOTS)
                );

                foreach ($iterator as $archivo) {
                    $rutaLocal = $archivo->getPathname();
                    $relativa = str_replace($origen.DIRECTORY_SEPARATOR, '', $rutaLocal);
                    $relativa = str_replace('\\', '/', $relativa);

                    $zip->addFile($rutaLocal, $relativa);
                }
            }

            $zip->close();

            $estado = ($lote->items_error > 0) ? 'parcial' : 'listo';

            $lote->update([
                'estado' => $estado,
                'archivo_path' => $zipRelativo,
                'archivo_nombre' => basename($zipRelativo),
                'archivo_size' => is_file($zipRuta) ? filesize($zipRuta) : null,
                'finalizado_at' => now(),
            ]);
        } catch (Throwable $e) {
            $lote->update([
                'estado' => 'error',
                'error' => $e->getMessage(),
                'finalizado_at' => now(),
            ]);

            throw $e;
        }
    }
}