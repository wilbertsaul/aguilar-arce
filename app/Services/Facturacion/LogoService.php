<?php

namespace App\Services\Facturacion;

use App\Models\Empresa;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Logo de la empresa. Siempre se vuelve a dibujar como PNG: así se descartan
 * los metadatos y cualquier contenido que no sea la imagen (no se admite SVG).
 * Vive en el disco privado; se sirve por una ruta con control de acceso.
 */
class LogoService
{
    public const DISK = 'local';

    public const MAX_KB = 2048;

    private const ANCHO = 600;

    private const ALTO = 300;

    /** Tope de la imagen original, para no agotar la memoria al abrirla. */
    private const MAX_PIXELES = 16_000_000;

    public function guardar(Empresa $empresa, string $contenido): void
    {
        $anterior = $empresa->logo_path;
        $ruta = 'logos/'.$empresa->id.'/'.bin2hex(random_bytes(8)).'.png';

        if (! Storage::disk(self::DISK)->put($ruta, $this->normalizar($contenido))) {
            throw new RuntimeException('No se pudo guardar el logo. Inténtalo de nuevo.');
        }
        $empresa->update(['logo_path' => $ruta]);

        if ($anterior) {
            Storage::disk(self::DISK)->delete($anterior);
        }
    }

    public function quitar(Empresa $empresa): void
    {
        if ($empresa->logo_path) {
            Storage::disk(self::DISK)->delete($empresa->logo_path);
            $empresa->update(['logo_path' => null]);
        }
    }

    private function normalizar(string $contenido): string
    {
        $info = strlen($contenido) <= self::MAX_KB * 1024 ? @getimagesizefromstring($contenido) : false;

        // Se mira el contenido, no la extensión ni el tipo que declara el navegador.
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('El logo debe ser una imagen PNG, JPG o WebP de hasta 2 MB.');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELES) {
            throw new RuntimeException('La imagen es demasiado grande. Redúcela e inténtalo de nuevo.');
        }

        $origen = @imagecreatefromstring($contenido);
        if (! $origen) {
            throw new RuntimeException('No se pudo leer la imagen. Prueba con otro archivo.');
        }

        $escala = min(1, self::ANCHO / $info[0], self::ALTO / $info[1]);
        $w = max(1, (int) round($info[0] * $escala));
        $h = max(1, (int) round($info[1] * $escala));

        $destino = imagecreatetruecolor($w, $h);
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
        imagefill($destino, 0, 0, imagecolorallocatealpha($destino, 255, 255, 255, 127));
        imagecopyresampled($destino, $origen, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);

        ob_start();
        imagepng($destino, null, 8);

        return (string) ob_get_clean();
    }

    /** Contraste de un color #rrggbb con el texto blanco (WCAG; 4.5 es lo mínimo legible). */
    public static function contrasteConBlanco(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($c) {
            $c = hexdec($c) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05);
    }
}
