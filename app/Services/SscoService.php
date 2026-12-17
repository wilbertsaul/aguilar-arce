<?php

namespace App\Services;

use App\Models\SscoImportacion;
use App\Models\SscoSujeto;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;
use Throwable;

/**
 * Listas públicas de SUNAT de sujetos sin capacidad operativa (SSCO).
 *
 * Se descargan una vez al día y solo si el archivo cambió. Si el archivo nuevo
 * no se puede leer, cambió de formato o trae muchas menos filas que antes, se
 * conserva la lista anterior. No se guardan datos de representantes ni socios.
 */
class SscoService
{
    /** Si una lista nueva trae menos de esta fracción de la anterior, se rechaza. */
    private const MINIMO_RELATIVO = 0.5;

    /** Días sin una revisión correcta para avisar que la lista puede estar desactualizada. */
    public const DIAS_VIGENCIA = 3;

    /** Encabezados (normalizados) que identifican cada columna. */
    private const COLUMNAS = [
        'ssco' => [
            'ruc' => ['ruc'],
            'razon_social' => ['razon social'],
            'resolucion' => ['resolucion de atribucion como ssco'],
            'fecha_firme' => ['fecha en la que la resolucion de atribucion quedo firme'],
            'fecha_publicacion' => ['fecha de publicacion'],
        ],
        'relacion' => [
            'ruc' => ['numero de ruc', 'ruc'],
            'razon_social' => ['denominacion o razon social', 'razon social'],
            'fecha_publicacion' => ['fecha de publicacion'],
        ],
    ];

    /** Columnas sin las cuales no se acepta el archivo. */
    private const OBLIGATORIAS = ['ruc', 'razon_social'];

    /** URL del archivo de la lista (configurable; solo HTTPS). */
    public static function url(string $lista): string
    {
        $c = config('services.sunat_ssco');

        return rtrim($c['base_url'], '/').'/'.ltrim($c['archivos'][$lista], '/');
    }

    public static function pagina(string $lista): string
    {
        return config('services.sunat_ssco.paginas.'.$lista);
    }

    /** Revisa todas las listas. */
    public function sincronizarTodo(bool $forzar = false): array
    {
        return collect(array_keys(SscoSujeto::LISTAS))
            ->mapWithKeys(fn ($l) => [$l => $this->sincronizar($l, $forzar)])->all();
    }

    public function sincronizar(string $lista, bool $forzar = false): SscoImportacion
    {
        $anterior = SscoImportacion::where('lista', $lista)->where('resultado', 'ok')->latest('id')->first();
        $url = self::url($lista);

        try {
            if (! str_starts_with($url, 'https://')) {
                throw new RuntimeException('La dirección de la lista debe ser HTTPS.');
            }

            $c = config('services.sunat_ssco');
            $peticion = Http::timeout((int) $c['timeout'])->withOptions(['verify' => true]);
            if (! $forzar && $anterior?->archivo_fecha) {
                $peticion = $peticion->withHeaders(['If-Modified-Since' => $anterior->archivo_fecha->toRfc7231String()]);
            }

            $r = $peticion->get($url);
            // En la hora de la app, para compararla con la que se guardó.
            $fecha = $r->header('Last-Modified') ? Carbon::parse($r->header('Last-Modified'))->setTimezone(config('app.timezone')) : null;

            if ($r->status() === 304 || (! $forzar && $fecha && $anterior?->archivo_fecha?->equalTo($fecha))) {
                return $this->registrar($lista, 'sin_cambios', $anterior?->archivo_fecha);
            }
            if (! $r->successful()) {
                throw new RuntimeException("SUNAT respondió {$r->status()}.");
            }

            $cuerpo = $r->body();
            if (strlen($cuerpo) > (int) $c['max_mb'] * 1024 * 1024) {
                throw new RuntimeException('El archivo supera el tamaño máximo permitido.');
            }
            if (! str_starts_with($cuerpo, "PK\x03\x04")) {
                throw new RuntimeException('El archivo no es un Excel (.xlsx).');
            }

            [$filas, $sujetos] = $this->leer($cuerpo, $lista);
        } catch (Throwable $e) {
            return $this->rechazar($lista, $e instanceof RuntimeException ? 'rechazado' : 'error', $e->getMessage(), $fecha ?? null);
        }

        $activos = SscoSujeto::where('lista', $lista)->activos()->count();

        if ($sujetos === []) {
            return $this->rechazar($lista, 'rechazado', 'El archivo llegó sin contribuyentes.', $fecha, $filas);
        }
        if ($activos > 0 && count($sujetos) < $activos * self::MINIMO_RELATIVO) {
            return $this->rechazar($lista, 'rechazado', 'Trae '.count($sujetos)." contribuyentes y antes había {$activos}.", $fecha, $filas);
        }

        $retirados = $this->reemplazar($lista, $sujetos);

        return $this->registrar($lista, 'ok', $fecha, $filas, count($sujetos), $retirados);
    }

    /**
     * Lee el Excel y agrupa por RUC (la lista SSCO repite el RUC por cada
     * representante o resolución).
     *
     * @return array{0: int, 1: array<string, array<string, mixed>>}
     */
    public function leer(string $contenido, string $lista): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ssco');
        file_put_contents($tmp, $contenido);
        $reader = new Reader;

        try {
            $reader->open($tmp);
            $columnas = null;
            $filas = 0;
            $sujetos = [];

            foreach ($reader->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $n => $fila) {
                    $valores = $fila->toArray();

                    if ($columnas === null) {
                        // El encabezado está en las primeras filas; se ubica por sus nombres.
                        if ($n > 10) {
                            break;
                        }
                        $columnas = $this->columnas($valores, $lista);

                        continue;
                    }

                    $ruc = preg_replace('/\D/', '', (string) $this->celda($valores, $columnas['ruc']));
                    if (strlen($ruc) !== 11) {
                        continue;
                    }
                    $filas++;

                    $nuevo = [
                        'razon_social' => mb_substr(trim((string) $this->celda($valores, $columnas['razon_social'])), 0, 250),
                        'resolucion' => isset($columnas['resolucion']) ? mb_substr(trim((string) $this->celda($valores, $columnas['resolucion'])), 0, 250) ?: null : null,
                        'fecha_firme' => isset($columnas['fecha_firme']) ? $this->fecha($this->celda($valores, $columnas['fecha_firme'])) : null,
                        'fecha_publicacion' => isset($columnas['fecha_publicacion']) ? $this->fecha($this->celda($valores, $columnas['fecha_publicacion'])) : null,
                    ];

                    // Con varias filas del mismo RUC queda la resolución más reciente.
                    $previo = $sujetos[$ruc] ?? null;
                    if (! $previo || ($nuevo['fecha_firme'] ?? '') > ($previo['fecha_firme'] ?? '')) {
                        $sujetos[$ruc] = $nuevo + ['razon_social_previa' => $previo['razon_social'] ?? null];
                    }
                }

                break; // solo la primera hoja
            }
        } finally {
            $reader->close();
            @unlink($tmp);
        }

        if ($columnas === null) {
            throw new RuntimeException('No se encontró el encabezado esperado: SUNAT pudo cambiar el formato.');
        }

        return [$filas, array_map(function ($s) {
            $s['razon_social'] = $s['razon_social'] ?: (string) $s['razon_social_previa'];
            unset($s['razon_social_previa']);

            return $s;
        }, $sujetos)];
    }

    /** Índice de cada columna según su encabezado; null si esta fila no es el encabezado. */
    private function columnas(array $encabezado, string $lista): ?array
    {
        $normal = array_map(fn ($v) => self::normalizar((string) $v), $encabezado);
        $indices = [];

        foreach (self::COLUMNAS[$lista] as $campo => $nombres) {
            foreach ($nombres as $nombre) {
                $i = array_search($nombre, $normal, true);
                if ($i !== false) {
                    $indices[$campo] = $i;

                    break;
                }
            }
        }

        if (! in_array('ruc', $normal, true) && ! in_array('numero de ruc', $normal, true)) {
            return null;
        }

        foreach (self::OBLIGATORIAS as $c) {
            if (! isset($indices[$c])) {
                throw new RuntimeException("Falta la columna «{$c}»: SUNAT pudo cambiar el formato.");
            }
        }

        return $indices;
    }

    private static function normalizar(string $texto): string
    {
        $t = mb_strtolower(trim($texto));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'º' => '', '°' => '']);
        $t = preg_replace('/\(\d+\)/', '', $t);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
    }

    private function celda(array $fila, int $i): mixed
    {
        $v = $fila[$i] ?? null;

        return $v instanceof DateTimeInterface ? $v : (is_float($v) && floor($v) === $v ? (string) (int) $v : $v);
    }

    /** Fecha como texto Y-m-d desde una fecha de Excel, un número de serie o dd/mm/aaaa. */
    private function fecha(mixed $v): ?string
    {
        try {
            return match (true) {
                $v instanceof DateTimeInterface => $v->format('Y-m-d'),
                is_numeric($v) && (float) $v > 20000 && (float) $v < 80000 => CarbonImmutable::create(1899, 12, 30)->addDays((int) $v)->format('Y-m-d'),
                is_string($v) && preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim($v), $m) === 1 => "{$m[3]}-{$m[2]}-{$m[1]}",
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    /** Reemplaza la lista en una transacción. Devuelve cuántos salieron de ella. */
    private function reemplazar(string $lista, array $sujetos): int
    {
        return DB::transaction(function () use ($lista, $sujetos) {
            $inicio = now();
            $filas = [];
            foreach ($sujetos as $ruc => $s) {
                $filas[] = ['ruc' => (string) $ruc, 'lista' => $lista] + $s + [
                    'activo' => true, 'confirmado_at' => $inicio, 'retirado_at' => null, 'created_at' => $inicio, 'updated_at' => $inicio,
                ];
            }

            foreach (array_chunk($filas, 500) as $parte) {
                SscoSujeto::upsert($parte, ['ruc', 'lista'],
                    ['razon_social', 'resolucion', 'fecha_firme', 'fecha_publicacion', 'activo', 'confirmado_at', 'retirado_at', 'updated_at']);
            }

            // Quien no vino en este archivo salió de la lista: queda inactivo, no se borra.
            $salieron = SscoSujeto::where('lista', $lista)->activos()->pluck('ruc')
                ->diff(array_map('strval', array_keys($sujetos)));
            foreach ($salieron->chunk(500) as $parte) {
                SscoSujeto::where('lista', $lista)->whereIn('ruc', $parte->all())->update(['activo' => false, 'retirado_at' => $inicio]);
            }

            return $salieron->count();
        });
    }

    private function rechazar(string $lista, string $resultado, string $mensaje, ?Carbon $fecha = null, int $filas = 0): SscoImportacion
    {
        // Aviso al admin: queda en el log y en el panel (Facturación → Listas SSCO).
        Log::warning("SSCO {$lista}: se conservó la lista anterior. {$mensaje}");

        return $this->registrar($lista, $resultado, $fecha, $filas, 0, 0, $mensaje);
    }

    private function registrar(string $lista, string $resultado, ?Carbon $fecha, int $filas = 0, int $sujetos = 0, int $retirados = 0, ?string $mensaje = null): SscoImportacion
    {
        return SscoImportacion::create([
            'lista' => $lista, 'resultado' => $resultado, 'archivo_fecha' => $fecha, 'filas' => $filas,
            'sujetos' => $sujetos, 'retirados' => $retirados, 'mensaje' => $mensaje ? mb_substr($mensaje, 0, 500) : null,
        ]);
    }

    /**
     * Qué tan al día está la lista, para decirlo en pantalla.
     *
     * @return array{revisada: ?Carbon, publicada: ?Carbon, desactualizada: bool, texto: string}
     */
    public function estado(): array
    {
        $revisada = SscoImportacion::whereIn('resultado', ['ok', 'sin_cambios'])->max('created_at');
        $revisada = $revisada ? Carbon::parse($revisada) : null;
        $publicada = SscoSujeto::activos()->max('fecha_publicacion');
        $publicada = $publicada ? Carbon::parse($publicada) : null;
        $desactualizada = ! $revisada || $revisada->lt(now()->subDays(self::DIAS_VIGENCIA));

        $texto = match (true) {
            ! $revisada => 'Aún no se pudo obtener la lista SSCO de SUNAT: por ahora no se marcan proveedores.',
            $desactualizada => 'La lista SSCO no se pudo actualizar desde el '.$revisada->format('d/m/Y').'; puede no incluir a los últimos publicados.',
            default => 'Lista SSCO de SUNAT revisada el '.$revisada->format('d/m/Y').($publicada ? ', publicada al '.$publicada->format('d/m/Y') : '').'.',
        };

        return ['revisada' => $revisada, 'publicada' => $publicada, 'desactualizada' => $desactualizada, 'texto' => $texto];
    }
}
