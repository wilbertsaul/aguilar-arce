<?php

namespace App\Services\Pos;

use App\Models\Empresa;
use App\Models\Ingreso;
use App\Models\LoteItem;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\ProveedorProducto;
use App\Models\SscoSujeto;
use App\Models\User;
use App\Services\Sunat\XmlComprobanteParser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Ingreso de mercadería: manual o desde una compra descargada (lee su XML).
 * Suma stock con su costo (promedio ponderado) y recuerda qué producto propio
 * corresponde a cada código del proveedor. Una compra se ingresa una sola vez.
 */
class IngresoService
{
    public const MAX_LINEAS = 200;

    public function __construct(
        private readonly StockService $stock,
        private readonly XmlComprobanteParser $parser,
    ) {}

    /** Compra descargada de la empresa (la empresa se valida, nunca se confía en el id). */
    public function compra(Empresa $empresa, int $loteItemId): LoteItem
    {
        $item = LoteItem::whereKey($loteItemId)->whereHas('lote', fn ($q) => $q->where('empresa_id', $empresa->id))->first();
        if (! $item || $item->estado !== 'ok') {
            $this->fallar('compra', 'La compra no existe o aún no está descargada.');
        }

        return $item;
    }

    public function yaIngresada(LoteItem $item): ?Ingreso
    {
        return Ingreso::where('lote_item_id', $item->id)->first();
    }

    /**
     * Líneas del XML con la sugerencia de producto que se recordó para ese proveedor.
     *
     * @return list<array{codigo: string, descripcion: string, cantidad: float, unidad: ?string, costo: float, producto_id: ?int, presentacion_id: ?int}>
     */
    public function propuesta(Empresa $empresa, LoteItem $item): array
    {
        $ruta = $item->archivo('xml');
        if (! Storage::disk('local')->exists($ruta)) {
            $this->fallar('compra', 'No se encontró el XML de la compra. Vuelve a descargarla.');
        }

        try {
            $detalle = $this->parser->detalle((string) Storage::disk('local')->get($ruta), $item->tipo_comprobante);
        } catch (Throwable) {
            $this->fallar('compra', 'No se pudo leer el XML de la compra.');
        }

        $proveedor = Proveedor::where('empresa_id', $empresa->id)->where('ruc', $item->ruc_emisor)->first();
        $recordados = $proveedor ? ProveedorProducto::where('proveedor_id', $proveedor->id)->get()->keyBy('codigo') : collect();
        $validos = Producto::where('empresa_id', $empresa->id)->pluck('id')->flip();

        return array_map(function ($l) use ($recordados, $validos) {
            $codigo = self::codigo($l['codigo'] ?? null, $l['descripcion']);
            $r = $recordados[$codigo] ?? null;

            return [
                'codigo' => $codigo, 'descripcion' => $l['descripcion'], 'cantidad' => (float) $l['cantidad'], 'unidad' => $l['unidad'],
                'costo' => round((float) $l['valor_unitario'], 4),
                'producto_id' => $r && isset($validos[$r->producto_id]) ? $r->producto_id : null,
                'presentacion_id' => $r?->presentacion_id,
            ];
        }, array_slice($detalle['items'], 0, self::MAX_LINEAS));
    }

    /** El código del proveedor; si no manda uno, su descripción (así también se recuerda). */
    public static function codigo(?string $codigo, string $descripcion): string
    {
        return mb_substr(trim((string) $codigo) !== '' ? trim($codigo) : mb_strtoupper(trim($descripcion)), 0, 60);
    }

    /** Aviso informativo si el proveedor figura en la lista SSCO. No bloquea. */
    public static function avisoSsco(?string $ruc): ?string
    {
        return $ruc && SscoSujeto::activos()->where('ruc', $ruc)->exists()
            ? 'El proveedor figura en la lista SSCO de SUNAT. Revísalo con tu contador antes de usar esta compra como crédito fiscal o gasto.'
            : null;
    }

    /**
     * @param  array{lote_item_id?: int, proveedor?: array{ruc?: string, razon_social?: string}, documento?: string, fecha?: string,
     *     observacion?: string, lineas: list<array{producto_id: int, presentacion_id?: ?int, cantidad: float|string, costo_unitario: float|string, codigo_proveedor?: ?string, descripcion_proveedor?: ?string}>}  $d
     */
    public function registrar(Empresa $empresa, User $user, array $d): Ingreso
    {
        if (! $empresa->tienePos() || ! $user->puede('productos', $empresa)) {
            $this->fallar('ingreso', 'Tu usuario no puede ingresar mercadería en esta empresa.');
        }

        $compra = filled($d['lote_item_id'] ?? null) ? $this->compra($empresa, (int) $d['lote_item_id']) : null;
        if ($compra && $this->yaIngresada($compra)) {
            $this->fallar('compra', 'Esta compra ya se ingresó al almacén.');
        }

        [$ruc, $razon] = $compra
            ? [$compra->ruc_emisor, $compra->razon_social_emisor ?: $compra->ruc_emisor]
            : [preg_replace('/\D/', '', (string) ($d['proveedor']['ruc'] ?? '')), trim((string) ($d['proveedor']['razon_social'] ?? ''))];
        if ($ruc !== '' && strlen($ruc) !== 11) {
            $this->fallar('proveedor', 'El RUC del proveedor debe tener 11 dígitos.');
        }
        if ($ruc !== '' && $razon === '') {
            $this->fallar('proveedor', 'Escribe la razón social del proveedor.');
        }

        $fecha = $compra?->fecha_emision?->toDateString() ?? (string) ($d['fecha'] ?? today()->toDateString());
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $fecha > today()->toDateString()) {
            $this->fallar('fecha', 'La fecha no es válida.');
        }

        $lineas = array_values(array_filter($d['lineas'] ?? [], fn ($l) => filled($l['producto_id'] ?? null)));
        if ($lineas === [] || count($lineas) > self::MAX_LINEAS) {
            $this->fallar('lineas', 'Relaciona al menos una línea con un producto.');
        }

        $productos = Producto::where('empresa_id', $empresa->id)->whereIn('id', array_map(fn ($l) => (int) $l['producto_id'], $lineas))
            ->with('presentaciones')->get()->keyBy('id');

        $limpias = [];
        foreach ($lineas as $n => $l) {
            $p = $productos[(int) $l['producto_id']] ?? $this->fallar("lineas.{$n}", 'Un producto ya no existe.');
            $pres = filled($l['presentacion_id'] ?? null)
                ? ($p->presentaciones->firstWhere('id', (int) $l['presentacion_id']) ?? $this->fallar("lineas.{$n}", "La presentación de {$p->descripcion} no existe."))
                : null;
            $cantidad = round((float) ($l['cantidad'] ?? 0), 4);
            $costo = round((float) ($l['costo_unitario'] ?? 0), 4);
            if ($cantidad <= 0 || $cantidad > 9999999 || $costo < 0 || $costo > 99999999) {
                $this->fallar("lineas.{$n}", "Revisa la cantidad y el costo de {$p->descripcion}.");
            }
            $limpias[] = ['producto' => $p, 'presentacion' => $pres, 'cantidad' => $cantidad, 'costo' => $costo,
                'codigo' => filled($l['codigo_proveedor'] ?? null) ? mb_substr(trim($l['codigo_proveedor']), 0, 60) : null,
                'descripcion' => filled($l['descripcion_proveedor'] ?? null) ? mb_substr(trim($l['descripcion_proveedor']), 0, 500) : null];
        }

        try {
            return DB::transaction(function () use ($empresa, $user, $d, $compra, $ruc, $razon, $fecha, $limpias) {
                $proveedor = $ruc !== '' ? Proveedor::firstOrCreate(['empresa_id' => $empresa->id, 'ruc' => $ruc], ['razon_social' => mb_substr($razon, 0, 250)]) : null;

                $ingreso = Ingreso::create([
                    'empresa_id' => $empresa->id, 'user_id' => $user->id, 'proveedor_id' => $proveedor?->id, 'lote_item_id' => $compra?->id,
                    'documento' => $compra ? $compra->numero() : (filled($d['documento'] ?? null) ? mb_substr(trim($d['documento']), 0, 40) : null),
                    'fecha' => $fecha,
                    'total' => round(array_sum(array_map(fn ($l) => $l['cantidad'] * $l['costo'], $limpias)), 2),
                    'observacion' => filled($d['observacion'] ?? null) ? mb_substr(trim($d['observacion']), 0, 500) : null,
                ]);

                // Se bloquean en orden de producto para no cruzarse con las ventas.
                foreach (collect($limpias)->sortBy(fn ($l) => $l['producto']->id) as $l) {
                    $factor = $l['presentacion']?->factor ?? 1.0;
                    $item = $ingreso->items()->create([
                        'producto_id' => $l['producto']->id, 'presentacion_id' => $l['presentacion']?->id, 'descripcion_proveedor' => $l['descripcion'],
                        'cantidad' => $l['cantidad'], 'factor' => $factor, 'costo_unitario' => round($l['costo'] / $factor, 4),
                    ]);

                    if (! $l['producto']->controla_stock) {
                        $l['producto']->update(['controla_stock' => true]);
                    }
                    $this->stock->mover($l['producto'], 'compra', round($l['cantidad'] * $factor, 4), 'ingreso_item:'.$item->id, $user,
                        $ingreso->documento ?: 'Ingreso '.$ingreso->id, round($l['costo'] / $factor, 4), true);

                    if ($proveedor && $l['codigo']) {
                        ProveedorProducto::updateOrCreate(['proveedor_id' => $proveedor->id, 'codigo' => $l['codigo']],
                            ['producto_id' => $l['producto']->id, 'presentacion_id' => $l['presentacion']?->id]);
                    }
                }

                return $ingreso;
            });
        } catch (QueryException $e) {
            if ($compra && $this->yaIngresada($compra)) {
                $this->fallar('compra', 'Esta compra ya se ingresó al almacén.');
            }
            throw $e;
        } catch (RuntimeException $e) {
            $this->fallar('lineas', $e->getMessage());
        }
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
