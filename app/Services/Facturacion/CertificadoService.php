<?php

namespace App\Services\Facturacion;

use App\Models\Empresa;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Certificado digital de la empresa (portado de IziPay: CertificateService).
 *
 * Acepta .pfx/.p12 o PEM (con la clave privada) y lo guarda normalizado como
 * PEM en el disco privado, con nombre aleatorio. La clave del .pfx solo se usa
 * para abrirlo; el PEM resultante ya no la necesita.
 */
class CertificadoService
{
    public const DISK = 'local';

    public const DIRECTORIO = 'certificados';

    /** Se valida la extensión, no el MIME: un PEM llega como text/plain. */
    public const EXTENSIONES = ['pfx', 'p12', 'pem', 'crt', 'cer'];

    private static ?bool $openSslListo = null;

    /**
     * Normaliza, valida y guarda el certificado. Devuelve los datos que se
     * guardan en la empresa.
     *
     * @return array{certificado_path: string, certificado_titular: string, certificado_vence_at: \Illuminate\Support\Carbon|null, certificado_prueba: bool}
     */
    public function guardar(Empresa $empresa, string $contenido, string $clave = ''): array
    {
        $pem = $this->normalizar($contenido, trim($clave));
        $info = $this->inspeccionar($pem);

        if (! $info['tiene_clave_privada']) {
            throw new RuntimeException('El archivo no contiene la clave privada necesaria para firmar.');
        }

        if ($info['vence'] && $info['vence'] < time()) {
            throw new RuntimeException('El certificado venció el '.date('d/m/Y', $info['vence']).'. SUNAT lo rechazará.');
        }

        return $this->escribir($empresa, $pem, $info, false);
    }

    /**
     * Certificado autofirmado para probar la emisión en beta (homologación),
     * donde SUNAT no exige un certificado de una entidad certificadora.
     * Nunca sirve para producción.
     */
    public function generarPrueba(Empresa $empresa): array
    {
        if ($empresa->produccion) {
            throw new RuntimeException('El certificado de prueba solo se usa en beta.');
        }

        self::exigirOpenSsl();

        $opciones = self::opcionesOpenSsl();
        $clave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $opciones);
        $dn = [
            'countryName' => 'PE',
            'organizationName' => mb_substr($empresa->razon_social, 0, 60),
            'commonName' => 'PRUEBA '.$empresa->ruc,
            'serialNumber' => $empresa->ruc,
        ];
        $csr = $clave === false ? false : @openssl_csr_new($dn, $clave, $opciones);
        $x509 = $csr === false ? false : @openssl_csr_sign($csr, null, $clave, 365, $opciones + ['x509_extensions' => 'v3_req'], random_int(1, PHP_INT_MAX));

        if ($x509 === false) {
            self::vaciarErrores();
            throw new RuntimeException('No se pudo generar el certificado de prueba.');
        }

        openssl_x509_export($x509, $certPem);
        $pem = $this->canonizar($certPem."\n".self::exportarClave($clave));

        return $this->escribir($empresa, $pem, $this->inspeccionar($pem), true);
    }

    /**
     * Se usa el openssl.cnf mínimo del proyecto: el del sistema puede faltar o
     * no servir (p. ej. en Windows) y sin él PHP no puede crear certificados.
     */
    private static function opcionesOpenSsl(): array
    {
        $opciones = ['digest_alg' => 'sha256'];

        if (is_file(config_path('openssl.cnf'))) {
            $opciones['config'] = config_path('openssl.cnf');
        }

        return $opciones;
    }

        public function contenido(Empresa $empresa): ?string
    {
        $ruta = (string) $empresa->certificado_path;

        if ($ruta === '' || ! Storage::disk(self::DISK)->exists($ruta)) {
            return null;
        }

        $contenido = Storage::disk(self::DISK)->get($ruta);

        return filled($contenido) ? $contenido : null;
    }

    /**
     * @return array{titular: string, serie: string, desde: int|null, vence: int|null, tiene_clave_privada: bool}
     */
    public function inspeccionar(string $contenido): array
    {
        $cert = $this->extraerCertificado($contenido);

        if ($cert === null) {
            throw new RuntimeException('No se encontró un certificado X.509 en el archivo.');
        }

        $x509 = @openssl_x509_read($cert);

        if ($x509 === false) {
            throw new RuntimeException('El certificado no se pudo leer; el archivo puede estar dañado.');
        }

        $data = (array) @openssl_x509_parse($x509);

        return [
            'titular' => $this->titular($data),
            'serie' => (string) ($data['serialNumberHex'] ?? $data['serialNumber'] ?? ''),
            'desde' => $data['validFrom_time_t'] ?? null,
            'vence' => $data['validTo_time_t'] ?? null,
            'tiene_clave_privada' => $this->tieneClavePrivada($contenido),
        ];
    }

    public function normalizar(string $contenido, string $clave = ''): string
    {
        if ($contenido === '') {
            throw new RuntimeException('El archivo del certificado está vacío.');
        }

        // Un .pfx/.p12 es binario: no se toca el texto, se abre tal cual.
        if ($this->esPkcs12($contenido) || $this->pareceBinario($contenido)) {
            return $this->desdePkcs12($contenido, $clave);
        }

        $contenido = str_replace(["\r\n", "\r"], "\n", trim($contenido));

        if ($this->tieneClavePrivada($contenido) && $this->extraerCertificado($contenido) !== null) {
            return $this->claveCifrada($contenido)
                ? $this->descifrarClave($contenido, $clave)
                : $this->canonizar($contenido);
        }

        if ($this->extraerCertificado($contenido) !== null) {
            throw new RuntimeException('El archivo contiene solo el certificado; falta la clave privada para firmar. Sube el .pfx.');
        }

        throw new RuntimeException('El archivo no es un certificado .pfx/.p12 ni PEM legible.');
    }

    public function borrar(Empresa $empresa): void
    {
        if (filled($empresa->certificado_path)) {
            Storage::disk(self::DISK)->delete($empresa->certificado_path);
        }
    }

    /**
     * Sin un openssl.cnf alcanzable, PHP lee certificados pero no exporta
     * claves privadas: los .pfx fallan.
     */
    public static function openSslListo(): bool
    {
        if (self::$openSslListo !== null) {
            return self::$openSslListo;
        }

        $clave = @openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $exportada = '';
        self::$openSslListo = $clave !== false && @openssl_pkey_export($clave, $exportada);

        if (! self::$openSslListo) {
            self::vaciarErrores();
        }

        return self::$openSslListo;
    }

    private static function exigirOpenSsl(): void
    {
        if (! self::openSslListo()) {
            throw new RuntimeException('El servidor no tiene OpenSSL configurado para abrir certificados. Contacta a soporte.');
        }
    }

    private function escribir(Empresa $empresa, string $pem, array $info, bool $prueba): array
    {
        // Siempre un archivo nuevo; el anterior se borra al reemplazarlo.
        $ruta = self::DIRECTORIO.'/'.Str::random(40).'.pem';
        Storage::disk(self::DISK)->put($ruta, $pem);
        $this->borrar($empresa);

        return [
            'certificado_path' => $ruta,
            'certificado_titular' => mb_substr($info['titular'], 0, 250),
            'certificado_vence_at' => $info['vence'] ? \Illuminate\Support\Carbon::createFromTimestamp($info['vence']) : null,
            'certificado_prueba' => $prueba,
        ];
    }

    private function titular(array $data): string
    {
        $s = (array) ($data['subject'] ?? []);
        $partes = array_filter([
            is_array($s['CN'] ?? null) ? implode(' ', $s['CN']) : ($s['CN'] ?? null),
            is_array($s['O'] ?? null) ? implode(' ', $s['O']) : ($s['O'] ?? null),
            is_array($s['serialNumber'] ?? null) ? implode(' ', $s['serialNumber']) : ($s['serialNumber'] ?? null),
        ]);

        return $partes !== [] ? implode(' · ', array_unique($partes)) : trim((string) ($data['name'] ?? ''));
    }

    private function extraerCertificado(string $contenido): ?string
    {
        return preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $contenido, $m) === 1 ? $m[0] : null;
    }

    private function tieneClavePrivada(string $contenido): bool
    {
        return preg_match('/-----BEGIN (RSA |EC |ENCRYPTED )?PRIVATE KEY-----/s', $contenido) === 1;
    }

    private function claveCifrada(string $contenido): bool
    {
        return str_contains($contenido, '-----BEGIN ENCRYPTED PRIVATE KEY-----')
            || preg_match('/Proc-Type:\s*4,\s*ENCRYPTED/i', $contenido) === 1;
    }

    private function esPkcs12(string $contenido): bool
    {
        return str_contains($contenido, '-----BEGIN PKCS12-----') || str_contains($contenido, '-----BEGIN PFX-----');
    }

    private function pareceBinario(string $contenido): bool
    {
        return ! mb_check_encoding($contenido, 'UTF-8')
            || str_contains($contenido, "\0")
            || preg_match('%[\x00-\x08\x0E-\x1F]%', $contenido) === 1;
    }

    private function desdePkcs12(string $contenido, string $clave): string
    {
        $payload = $this->esPkcs12($contenido)
            ? (string) preg_replace('/-----(BEGIN|END)[A-Z0-9 ]*-----|\s+/', '', $contenido)
            : $contenido;

        $res = [];

        if (! @openssl_pkcs12_read($payload, $res, $clave)) {
            $errores = self::erroresOpenSsl();
            self::exigirOpenSsl();

            foreach ($errores as $e) {
                // OpenSSL 3 sin el proveedor "legacy" no abre .pfx cifrados con RC2/3DES.
                if (str_contains(strtolower($e), 'unsupported')) {
                    throw new RuntimeException('El servidor no puede abrir este .pfx (cifrado antiguo RC2/3DES). Contacta a soporte.');
                }
            }

            throw new RuntimeException('No se pudo abrir el .pfx/.p12. Verifica la contraseña del certificado.');
        }

        if (empty($res['pkey']) || empty($res['cert'])) {
            throw new RuntimeException('El .pfx no contiene el certificado y su clave privada.');
        }

        $clavePem = (string) $res['pkey'];

        if (! str_contains($clavePem, 'PRIVATE KEY-----')) {
            $clavePem = self::exportarClave($clavePem);
        }

        $cadena = '';
        foreach ((array) ($res['extracerts'] ?? []) as $extra) {
            if (is_string($extra)) {
                $cadena .= ($this->extraerCertificado($extra) ?? '')."\n";
            }
        }

        return $this->canonizar(($this->extraerCertificado((string) $res['cert']) ?? '')."\n".$clavePem."\n".$cadena);
    }

    private function descifrarClave(string $contenido, string $clave): string
    {
        $key = $clave === '' ? @openssl_pkey_get_private($contenido) : @openssl_pkey_get_private($contenido, $clave);

        if ($key === false) {
            self::vaciarErrores();
            self::exigirOpenSsl();
            throw new RuntimeException('La clave privada está cifrada: indica la contraseña del certificado.');
        }

        return $this->canonizar(($this->extraerCertificado($contenido) ?? '')."\n".self::exportarClave($key));
    }

    /** Certificado(s) primero y luego la clave privada, sin texto extra. */
    private function canonizar(string $pem): string
    {
        $certs = preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pem, $m) > 0 ? $m[0] : [];
        $clave = preg_match('/-----BEGIN (?:RSA |EC |ENCRYPTED )?PRIVATE KEY-----.*?-----END (?:RSA |EC |ENCRYPTED )?PRIVATE KEY-----/s', $pem, $k) === 1
            ? trim($k[0]) : '';

        return trim(implode("\n", array_unique($certs))."\n".$clave)."\n";
    }

    private static function exportarClave(OpenSSLAsymmetricKey|string $clave): string
    {
        $out = '';

        if (@openssl_pkey_export($clave, $out)) {
            return $out;
        }

        self::vaciarErrores();
        self::exigirOpenSsl();

        throw new RuntimeException('No se pudo exportar la clave privada del certificado.');
    }

    /** @return list<string> */
    private static function erroresOpenSsl(): array
    {
        $errores = [];
        while (($e = openssl_error_string()) !== false) {
            $errores[] = $e;
        }

        return $errores;
    }

    private static function vaciarErrores(): void
    {
        self::erroresOpenSsl();
    }
}
