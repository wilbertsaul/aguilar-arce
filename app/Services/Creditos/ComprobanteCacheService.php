<?php

namespace App\Services\Creditos;

use App\Models\ComprobanteCache;
use Illuminate\Support\Facades\Storage;

class ComprobanteCacheService
{
    private string $disk = 'local';
    private string $baseDir = 'comprobantes-cache';

    public function hash(string $rucEmisor, string $tipo, string $serie, string $correlativo): string
    {
        return hash('sha256', $rucEmisor.'|'.$tipo.'|'.$serie.'|'.$correlativo);
    }

    public function get(string $hash): ?array
    {
        $cache = ComprobanteCache::where('hash', $hash)->first();
        if (! $cache || ! $cache->vigente()) {
            if ($cache) {
                $this->borrarArchivos($cache);
                $cache->delete();
            }
            return null;
        }

        $xml = null;
        $cdr = null;
        $pdf = null;

        if ($cache->xml_path && Storage::disk($this->disk)->exists($cache->xml_path)) {
            $xml = Storage::disk($this->disk)->get($cache->xml_path);
        }
        if ($cache->cdr_path && Storage::disk($this->disk)->exists($cache->cdr_path)) {
            $cdr = Storage::disk($this->disk)->get($cache->cdr_path);
        }
        if ($cache->pdf_path && Storage::disk($this->disk)->exists($cache->pdf_path)) {
            $pdf = Storage::disk($this->disk)->get($cache->pdf_path);
        }

        if ($xml === null) {
            $this->borrarArchivos($cache);
            $cache->delete();
            return null;
        }

        $cache->increment('hits');

        return [
            'xml' => $xml,
            'xml_nombre' => $cache->xml_nombre,
            'cdr' => $cdr,
            'cdr_nombre' => $cache->cdr_nombre,
            'pdf' => $pdf,
        ];
    }

    public function put(string $hash, string $rucEmisor, string $tipo, string $serie, string $correlativo, array $data, int $ttlDias = 30): void
    {
        $dir = $this->baseDir.'/'.$hash;
        $xmlPath = null;
        $cdrPath = null;
        $pdfPath = null;

        if (! empty($data['xml'])) {
            $xmlPath = $dir.'/xml.xml';
            Storage::disk($this->disk)->put($xmlPath, $data['xml']);
        }
        if (! empty($data['cdr'])) {
            $cdrPath = $dir.'/cdr.xml';
            Storage::disk($this->disk)->put($cdrPath, $data['cdr']);
        }
        if (! empty($data['pdf'])) {
            $pdfPath = $dir.'/pdf.pdf';
            Storage::disk($this->disk)->put($pdfPath, $data['pdf']);
        }

        ComprobanteCache::updateOrCreate(
            ['hash' => $hash],
            [
                'ruc_emisor' => $rucEmisor,
                'tipo_comprobante' => $tipo,
                'serie' => $serie,
                'correlativo' => $correlativo,
                'xml_path' => $xmlPath,
                'cdr_path' => $cdrPath,
                'pdf_path' => $pdfPath,
                'xml_nombre' => $data['xml_nombre'] ?? null,
                'cdr_nombre' => $data['cdr_nombre'] ?? null,
                'expira_at' => now()->addDays($ttlDias),
                'hits' => 0,
            ]
        );
    }

    private function borrarArchivos(ComprobanteCache $cache): void
    {
        foreach ([$cache->xml_path, $cache->cdr_path, $cache->pdf_path] as $p) {
            if ($p && Storage::disk($this->disk)->exists($p)) {
                Storage::disk($this->disk)->delete($p);
            }
        }
    }
}
