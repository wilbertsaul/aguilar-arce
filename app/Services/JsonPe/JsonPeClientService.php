<?php

namespace App\Services\JsonPe;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Descarga XML / CDR / PDF de un comprobante desde json.pe.
 *
 * A diferencia del DocumentoLookupService (que consulta DNI/RUC), este servicio
 * descarga documentos reales de SUNAT usando las credenciales SOL del visitante
 * y el token json.pe de BYTFACT.
 */
class JsonPeClientService
{
    private string $baseUrl;
    private string $token;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.jsonpe.base_url', 'https://api.json.pe/api'), '/');
        $this->token = (string) config('services.jsonpe.key', '');
        $this->timeout = (int) config('services.jsonpe.timeout', 120);
    }

    public function isConfigured(): bool
    {
        return filled($this->token);
    }

    /**
     * @return array{xml: string, cdr: ?string, xml_nombre: string, cdr_nombre: ?string}
     */
    public function descargarXml(string $ruc, string $solUser, string $solPassword, string $proveedor, string $tipoDoc, string $serie, string $correlativo): array
    {
        $response = $this->post('/sunat/xml', [
            'ruc' => $ruc,
            'usuario' => $solUser,
            'password' => $solPassword,
            'proveedor' => $proveedor,
            'tipo_doc' => $tipoDoc,
            'serie' => $serie,
            'correlativo' => $correlativo,
        ]);

        $base64 = $response->json('data.xml_base64');

        if (empty($base64)) {
            throw new RuntimeException('json.pe no devolvió el XML del comprobante.');
        }

        return $this->extraerZip($base64);
    }

    public function descargarPdf(string $ruc, string $solUser, string $solPassword, string $proveedor, string $tipoDoc, string $serie, string $correlativo): string
    {
        $response = $this->post('/sunat/pdf', [
            'ruc' => $ruc,
            'usuario' => $solUser,
            'password' => $solPassword,
            'proveedor' => $proveedor,
            'tipo_doc' => $tipoDoc,
            'serie' => $serie,
            'correlativo' => $correlativo,
        ]);

        $base64 = $response->json('data.pdf_base64');

        if (empty($base64)) {
            throw new RuntimeException('json.pe no devolvió el PDF del comprobante.');
        }

        return base64_decode($base64);
    }

    /**
     * Descarga el CDR de un comprobante desde json.pe.
     *
     * Nota: el CDR normalmente ya viene dentro del ZIP de /sunat/xml. Este
     * método es un respaldo para cuando no venga incluido. A la fecha el
     * endpoint /sunat/cdr está documentado pero la API responde 404 (no
     * disponible); se implementa para quedar listo cuando json.pe lo habilite.
     *
     * @return array{cdr: string, cdr_nombre: ?string}|null
     */
    public function descargarCdr(string $ruc, string $tipoDoc, string $serie, string $correlativo): ?array
    {
        $path = "/sunat/cdr/{$ruc}-{$tipoDoc}-{$serie}-{$correlativo}";

        $response = Http::withToken($this->token)
            ->acceptJson()
            ->timeout($this->timeout)
            ->get("{$this->baseUrl}{$path}");

        if ($response->failed()) {
            $message = $response->json('message')
                ?? $response->body()
                ?? 'HTTP '.$response->status();

            throw new RuntimeException("Error json.pe ({$path}): {$message}");
        }

        $data = $response->json('data');

        if (empty($data) || ! is_string($data)) {
            return null;
        }

        $bytes = base64_decode($data, true);

        if ($bytes === false || $bytes === '') {
            return null;
        }

        // El CDR suele venir como ZIP (base64) con el archivo R-*.xml.
        if (str_starts_with($bytes, 'PK')) {
            $tmp = tempnam(sys_get_temp_dir(), 'cdr_');
            file_put_contents($tmp, $bytes);

            $zip = new \ZipArchive;

            if ($zip->open($tmp) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $nombre = $zip->getNameIndex($i);

                    if ($nombre === false || ! preg_match('/\.xml$/i', $nombre)) {
                        continue;
                    }

                    $contenido = $zip->getFromIndex($i);
                    $zip->close();
                    @unlink($tmp);

                    if ($contenido === false) {
                        return null;
                    }

                    return ['cdr' => $contenido, 'cdr_nombre' => basename($nombre)];
                }

                $zip->close();
            }

            @unlink($tmp);

            return null;
        }

        // Si no es ZIP, asumimos que es el XML del CDR directamente.
        return ['cdr' => $bytes, 'cdr_nombre' => "R-{$serie}-{$correlativo}.xml"];
    }

    private function post(string $path, array $payload): Response
    {
        $response = Http::withToken($this->token)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->post("{$this->baseUrl}{$path}", $payload);

        if ($response->failed()) {
            $message = $response->json('message')
                ?? $response->body()
                ?? 'HTTP '.$response->status();

            throw new RuntimeException("Error json.pe ({$path}): {$message}");
        }

        return $response;
    }

    /**
     * @return array{xml: string, cdr: ?string, xml_nombre: string, cdr_nombre: ?string}
     */
    private function extraerZip(string $base64): array
    {
        $bytes = base64_decode($base64, true);

        if ($bytes === false) {
            throw new RuntimeException('El contenido devuelto por json.pe no es Base64 válido.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'jsonpe_');
        file_put_contents($tmp, $bytes);

        $zip = new \ZipArchive;

        if ($zip->open($tmp) !== true) {
            @unlink($tmp);
            throw new RuntimeException('El contenido devuelto por json.pe no es un ZIP válido.');
        }

        $resultado = [
            'xml' => null,
            'cdr' => null,
            'xml_nombre' => null,
            'cdr_nombre' => null,
        ];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombre = $zip->getNameIndex($i);

            if ($nombre === false || ! preg_match('/\.xml$/i', $nombre)) {
                continue;
            }

            $contenido = $zip->getFromIndex($i);

            if ($contenido === false) {
                continue;
            }

            if (preg_match('/^R-/i', basename($nombre))) {
                $resultado['cdr'] = $contenido;
                $resultado['cdr_nombre'] = basename($nombre);
            } else {
                $resultado['xml'] = $contenido;
                $resultado['xml_nombre'] = basename($nombre);
            }
        }

        $zip->close();
        @unlink($tmp);

        if ($resultado['xml'] === null) {
            throw new RuntimeException('El ZIP devuelto por json.pe no contiene el XML.');
        }

        return $resultado;
    }
}