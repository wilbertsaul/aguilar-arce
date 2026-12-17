<?php

namespace App\Services\Pos;

use App\Models\CajaTurno;
use App\Models\Comprobante;
use App\Models\Cotizacion;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Serie;
use App\Models\User;
use App\Models\Venta;
use App\Services\CupoService;
use App\Services\Facturacion\CalculoVenta;
use App\Services\Facturacion\EmisionService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Cobra una venta del punto de venta. Precios, descuentos y totales se
 * recalculan aquí con los datos de la base; del navegador solo se toman el
 * producto, la cantidad, los descuentos pedidos y los pagos.
 *
 * Venta, pagos, stock y comprobante se guardan en una sola transacción. El
 * comprobante lo registra EmisionService y su envío a SUNAT va a la cola
 * después del commit: si SUNAT no responde, la venta ya está hecha.
 */
class VentaService
{
    public const MAX_ITEMS = 100;

    public function __construct(
        private readonly EmisionService $emision,
        private readonly StockService $stock,
        private readonly CajaService $cajas,
    ) {}

    /**
     * @param  array{clave: string, documento: string, cliente?: array, items: list<array>, descuento?: float|string, pagos: list<array>}  $d
     *
     * @throws ValidationException
     */
    public function cobrar(Empresa $empresa, User $user, array $d): Venta
    {
        $clave = (string) ($d['clave'] ?? '');
        if (! preg_match('/^[A-Za-z0-9\-]{8,64}$/', $clave)) {
            $this->fallar('venta', 'Vuelve a intentarlo: falta la clave de la venta.');
        }

        // Un doble clic o un reintento devuelve la misma venta.
        if ($previa = $empresa->ventas()->where('clave', $clave)->first()) {
            return $previa;
        }

        unset($d['revisar_stock']);    // solo las cotizaciones omiten la revisión de stock
        $turno = $this->validarContexto($empresa, $user, $d);
        $cotizacion = $this->cotizacion($empresa, $d);
        if ($cotizacion) {
            $d = $this->desdeCotizacion($cotizacion, $d);
        }
        [$lineas, $subtotal, $descuentoTotal] = $this->lineas($empresa, $user, $d, $cotizacion !== null);
        $total = round(array_sum(array_column($lineas, 'total')), 2);
        $credito = ($d['forma_pago'] ?? 'contado') === 'credito';
        $cuotas = $credito ? $this->cuotas($d, $total) : [];
        [$pagos, $pagado, $vuelto] = $credito ? [[], 0.0, 0.0] : $this->pagos($d['pagos'] ?? [], $total);
        $cliente = $this->cliente($d);

        try {
            return DB::transaction(function () use ($empresa, $user, $d, $turno, $lineas, $subtotal, $descuentoTotal, $total, $pagos, $pagado, $vuelto, $cliente, $clave, $credito, $cuotas, $cotizacion) {
                if ($cotizacion && Cotizacion::whereKey($cotizacion->id)->where('estado', 'vigente')->lockForUpdate()->doesntExist()) {
                    throw new RuntimeException('La cotización ya se vendió o se anuló.');
                }

                // Numeración interna sin huecos ni repetidos.
                Empresa::whereKey($empresa->id)->lockForUpdate()->first();
                $numero = (int) $empresa->ventas()->max('numero') + 1;

                $venta = Venta::create([
                    'empresa_id' => $empresa->id, 'user_id' => $user->id, 'turno_id' => $turno->id, 'numero' => $numero,
                    'clave' => $clave, 'documento' => $d['documento'], 'estado' => 'cobrada',
                    'cli_tipo_doc' => $cliente['tipo_doc'], 'cli_num_doc' => $cliente['num_doc'], 'cli_nombre' => $cliente['nombre'],
                    'subtotal' => $subtotal, 'descuento' => $descuentoTotal, 'total' => $total, 'pagado' => $pagado, 'vuelto' => $vuelto,
                    'forma_pago' => $credito ? 'credito' : 'contado', 'saldo' => $credito ? $total : 0, 'cotizacion_id' => $cotizacion?->id,
                ]);

                // Se bloquean los productos en orden de id para que dos cajas no se crucen.
                foreach (collect($lineas)->sortBy('producto_id') as $l) {
                    $item = $venta->items()->create(array_diff_key($l, ['producto' => 1]));
                    if ($l['producto']->controla_stock) {
                        $this->stock->mover($l['producto'], 'venta', -round($l['cantidad'] * $l['factor'], 4), 'venta_item:'.$item->id, $user,
                            $venta->numeroInterno(), null, $empresa->vende_sin_stock);
                    }
                }

                foreach ($pagos as $p) {
                    $venta->pagos()->create($p + ['turno_id' => $turno->id]);
                }

                $cotizacion?->update(['estado' => 'convertida', 'venta_id' => $venta->id]);

                if ($d['documento'] !== 'NV') {
                    $c = $this->emitir($empresa, $user, $venta, $lineas, $cliente, $cuotas);
                    $c->forceFill(['venta_id' => $venta->id])->save();
                    $venta->update(['comprobante_id' => $c->id]);
                }

                return $venta;
            });
        } catch (RuntimeException $e) {
            $this->fallar('items', $e->getMessage());
        } catch (QueryException $e) {
            // Otro pedido con la misma clave ganó la carrera: se devuelve esa venta.
            if ($previa = $empresa->ventas()->where('clave', $clave)->first()) {
                return $previa;
            }
            throw $e;
        }
    }

    /** Motivo por el que no se puede cobrar con ese documento; null si se puede. Sirve para avisar antes. */
    public function motivoNoCobro(Empresa $empresa, User $user, string $documento): ?string
    {
        if (! $empresa->tienePos()) {
            return 'Esta empresa no tiene punto de venta.';
        }
        if (! $user->puede('vender', $empresa)) {
            return 'Tu usuario no puede vender en esta empresa.';
        }
        if (! $this->cajas->turnoDe($empresa, $user)) {
            return 'Abre tu caja para empezar a vender.';
        }
        if ($documento === 'NV') {
            return $empresa->nota_interna ? null : 'La nota de venta interna está desactivada en esta empresa.';
        }
        if (! $empresa->listaParaEmitir()) {
            return 'La empresa aún no está lista para emitir comprobantes. Completa su configuración.';
        }
        if (! $this->serie($empresa, $documento)) {
            return 'No hay una serie activa de '.mb_strtolower(Venta::DOCUMENTOS[$documento] ?? '').' en '.($empresa->produccion ? 'producción' : 'beta').'.';
        }
        $cuenta = $empresa->cuenta;
        if (! $cuenta?->suscripcionVigente() || app(CupoService::class)->disponible($cuenta, 'comprobantes') < 1) {
            return 'No te quedan comprobantes este mes o tu plan no está vigente.';
        }

        return null;
    }

    private function validarContexto(Empresa $empresa, User $user, array $d): CajaTurno
    {
        if (! in_array($d['documento'] ?? null, array_keys(Venta::DOCUMENTOS), true)) {
            $this->fallar('documento', 'Elige boleta, factura o nota de venta.');
        }
        if ($motivo = $this->motivoNoCobro($empresa, $user, $d['documento'])) {
            $this->fallar('documento', $motivo);
        }

        return $this->cajas->turnoDe($empresa, $user);
    }

    /**
     * Líneas con precios de la base: presentación, precio por mayor o el
     * precio fijado en una cotización. Descuentos con tope por rol y reparto
     * del descuento total (la última línea absorbe el redondeo). También lo
     * usan las cotizaciones.
     *
     * @return array{0: list<array>, 1: float, 2: float}
     */
    public function lineas(Empresa $empresa, User $user, array $d, bool $preciosFijos = false): array
    {
        $items = array_values($d['items'] ?? []);
        if ($items === [] || count($items) > self::MAX_ITEMS) {
            $this->fallar('items', $items === [] ? 'Agrega al menos un producto.' : 'Máximo '.self::MAX_ITEMS.' líneas por venta.');
        }

        $productos = Producto::where('empresa_id', $empresa->id)->where('activo', true)
            ->whereIn('id', array_map(fn ($i) => (int) ($i['producto_id'] ?? 0), $items))
            ->with(['presentaciones' => fn ($q) => $q->where('activa', true), 'preciosMayor'])->get()->keyBy('id');

        $lineas = [];
        $base = [];
        foreach ($items as $n => $i) {
            $p = $productos[(int) ($i['producto_id'] ?? 0)] ?? $this->fallar("items.{$n}", 'Un producto ya no está disponible. Quítalo y vuelve a agregarlo.');
            $pres = null;
            if (filled($i['presentacion_id'] ?? null)) {
                $pres = $p->presentaciones->firstWhere('id', (int) $i['presentacion_id'])
                    ?? $this->fallar("items.{$n}", "La presentación de {$p->descripcion} ya no está disponible.");
            }

            $unidad = $pres?->unidad ?? $p->unidad;
            $decimales = in_array($unidad, Producto::UNIDADES_DECIMALES, true);
            $pedida = (float) ($i['cantidad'] ?? 0);
            $cantidad = round($pedida, $decimales ? 4 : 0);
            if ($cantidad <= 0 || $cantidad > 99999 || (! $decimales && floor($pedida) != $pedida)) {
                $this->fallar("items.{$n}", "Cantidad no válida para {$p->descripcion}.");
            }
            if ($p->moneda !== 'PEN') {
                $this->fallar("items.{$n}", "{$p->descripcion} tiene precio en dólares: el punto de venta cobra en soles.");
            }

            $factor = $pres?->factor ?? 1.0;
            $base[$p->id] = ($base[$p->id] ?? 0) + $cantidad * $factor;
            $precioLista = $preciosFijos ? (float) $i['precio_fijo'] : ($pres ? $pres->precio : $p->precioPara($cantidad));
            $importe = round($cantidad * $precioLista, 2);
            $desc = $preciosFijos ? 0.0 : round(max(0, (float) ($i['descuento'] ?? 0)), 2);
            if ($importe <= 0 || $desc >= $importe) {
                $this->fallar("items.{$n}", "El descuento de {$p->descripcion} no puede ser igual o mayor que su importe.");
            }

            $lineas[] = ['producto' => $p, 'presentacion' => $pres, 'factor' => $factor, 'unidad' => $unidad, 'precio_lista' => $precioLista,
                'importe' => $importe, 'desc' => $desc, 'cantidad' => $cantidad];
        }

        // Aviso temprano de stock; la comprobación definitiva se hace con el producto bloqueado.
        if (($d['revisar_stock'] ?? true) && ! $empresa->vende_sin_stock) {
            foreach ($base as $id => $cant) {
                $p = $productos[$id];
                if ($p->controla_stock && $cant > $p->stock + 0.00001) {
                    $this->fallar('items', "Stock insuficiente de {$p->descripcion}: quedan ".StockService::formato($p->stock).'.');
                }
            }
        }

        $subtotal = round(array_sum(array_column($lineas, 'importe')), 2);
        $descTotal = $preciosFijos ? 0.0 : round(max(0, (float) ($d['descuento'] ?? 0)), 2);
        $neto = round($subtotal - array_sum(array_column($lineas, 'desc')), 2);

        if ($descTotal >= $neto) {
            $this->fallar('descuento', 'El descuento no puede ser igual o mayor que el total.');
        }

        $descuentos = round(array_sum(array_column($lineas, 'desc')) + $descTotal, 2);
        if (! $preciosFijos && ! $user->puede('administrar_pos', $empresa) && $descuentos > round($subtotal * $empresa->descuento_max / 100, 2) + 0.001) {
            $this->fallar('descuento', 'Tu descuento máximo es '.rtrim(rtrim(number_format($empresa->descuento_max, 2), '0'), '.').'% del total.');
        }

        $tasa = $empresa->tasaIgv();
        $resto = $descTotal;
        $resultado = [];
        foreach ($lineas as $n => $l) {
            $neta = $l['importe'] - $l['desc'];
            $parte = $n === array_key_last($lineas) ? $resto : round($descTotal * $neta / $neto, 2);
            $resto = round($resto - $parte, 2);
            $final = round($neta - $parte, 2);

            if ($final < 0.01) {
                $this->fallar('descuento', "Con ese descuento, {$l['producto']->descripcion} quedaría en cero.");
            }

            $precio = $preciosFijos ? round($l['precio_lista'], 6) : round($final / $l['cantidad'], 6);
            $calc = CalculoVenta::linea($l['cantidad'], $precio, $l['producto']->afectacion, $tasa);
            $p = $l['producto'];

            $resultado[] = [
                'producto' => $p, 'producto_id' => $p->id, 'presentacion_id' => $l['presentacion']?->id, 'factor' => $l['factor'],
                'codigo' => $p->codigo,
                'descripcion' => $l['presentacion'] ? mb_substr($p->descripcion.' ('.$l['presentacion']->nombre.')', 0, 500) : $p->descripcion,
                'unidad' => $l['unidad'], 'cantidad' => $l['cantidad'], 'precio_lista' => $l['precio_lista'],
                'descuento' => max(0, round($l['importe'] - $calc['total'], 2)),
                'precio_unitario' => $precio, 'total' => $calc['total'], 'afectacion' => $p->afectacion,
                'costo' => round($p->costo * $l['factor'], 4),
            ];
        }

        // Comprobación final: lo que se cobra es exactamente lo que irá en el comprobante.
        $comprobado = CalculoVenta::totales(array_map(fn ($l) => ['cantidad' => $l['cantidad'], 'precio_unitario' => $l['precio_unitario'],
            'afectacion' => $l['afectacion']], $resultado), $tasa)['total'];
        if (abs($comprobado - round(array_sum(array_column($resultado, 'total')), 2)) > 0.001) {
            $this->fallar('items', 'No se pudo cuadrar el total. Revisa los descuentos.');
        }

        return [$resultado, $subtotal, round($subtotal - $comprobado, 2)];
    }

    /** Cotización vigente de la empresa que se está cobrando, si la hay. */
    private function cotizacion(Empresa $empresa, array $d): ?Cotizacion
    {
        if (blank($d['cotizacion_id'] ?? null)) {
            return null;
        }
        $c = Cotizacion::where('empresa_id', $empresa->id)->with('items')->find((int) $d['cotizacion_id'])
            ?? $this->fallar('cotizacion', 'La cotización no existe.');
        if (! $c->convertible()) {
            $this->fallar('cotizacion', $c->estado === 'vigente' ? 'La cotización venció el '.$c->vence->format('d/m/Y').'. Haz una nueva.' : 'La cotización ya se vendió o se anuló.');
        }

        return $c;
    }

    /** Las líneas salen de la cotización, con su precio; del navegador solo se toma el cobro. */
    private function desdeCotizacion(Cotizacion $c, array $d): array
    {
        $d['items'] = $c->items->map(fn ($i) => [
            'producto_id' => $i->producto_id, 'presentacion_id' => $i->presentacion_id, 'cantidad' => $i->cantidad, 'precio_fijo' => $i->precio_unitario,
        ])->all();
        $d['descuento'] = 0;
        if (($d['cliente']['tipo_doc'] ?? '0') === '0' && $c->cli_tipo_doc !== '0') {
            $d['cliente'] = ['tipo_doc' => $c->cli_tipo_doc, 'num_doc' => $c->cli_num_doc, 'nombre' => $c->cli_nombre];
        }

        return $d;
    }

    /** Cuotas de una factura al crédito: suman el total y vencen después de hoy. */
    private function cuotas(array $d, float $total): array
    {
        if ($d['documento'] !== '01') {
            $this->fallar('forma_pago', 'Al crédito solo se vende con factura. La boleta es al contado.');
        }
        $cuotas = [];
        foreach (array_values($d['cuotas'] ?? []) as $n => $q) {
            $monto = round((float) ($q['monto'] ?? 0), 2);
            $fecha = (string) ($q['fecha_pago'] ?? '');
            if ($monto <= 0 || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $fecha <= today()->toDateString()) {
                $this->fallar("cuotas.{$n}", 'Cada cuota necesita un monto y una fecha posterior a hoy.');
            }
            $cuotas[] = ['monto' => $monto, 'fecha_pago' => $fecha];
        }
        if ($cuotas === [] || count($cuotas) > 24) {
            $this->fallar('cuotas', 'Indica de 1 a 24 cuotas.');
        }
        if (abs(round(array_sum(array_column($cuotas, 'monto')), 2) - $total) > 0.001) {
            $this->fallar('cuotas', 'Las cuotas deben sumar el total (S/ '.number_format($total, 2).').');
        }

        return $cuotas;
    }

    /** @return array{0: list<array>, 1: float, 2: float} */
    private function pagos(array $pagos, float $total): array
    {
        $limpios = [];
        foreach (array_values($pagos) as $n => $p) {
            $monto = round((float) ($p['monto'] ?? 0), 2);
            if ($monto == 0.0) {
                continue;
            }
            if (! array_key_exists($p['medio'] ?? '', CajaTurno::MEDIOS) || $monto < 0 || $monto > 1000000) {
                $this->fallar("pagos.{$n}", 'Revisa los medios de pago.');
            }
            $limpios[] = ['medio' => $p['medio'], 'monto' => $monto,
                'operacion' => filled($p['operacion'] ?? null) ? mb_substr(trim((string) $p['operacion']), 0, 40) : null];
        }

        $pagado = round(array_sum(array_column($limpios, 'monto')), 2);
        if ($pagado + 0.001 < $total) {
            $this->fallar('pagos', 'Falta cobrar S/ '.number_format($total - $pagado, 2).'.');
        }

        $vuelto = round($pagado - $total, 2);
        $efectivo = array_sum(array_map(fn ($p) => $p['medio'] === 'efectivo' ? $p['monto'] : 0, $limpios));
        if ($vuelto > 0 && $vuelto > $efectivo + 0.001) {
            $this->fallar('pagos', 'Solo el efectivo puede dar vuelto: los demás medios no pueden superar el total.');
        }

        // En caja queda lo cobrado: el vuelto se descuenta del efectivo.
        $restar = $vuelto;
        foreach ($limpios as &$p) {
            if ($p['medio'] === 'efectivo' && $restar > 0) {
                $quita = min($p['monto'], $restar);
                $p['monto'] = round($p['monto'] - $quita, 2);
                $restar = round($restar - $quita, 2);
            }
        }
        unset($p);

        return [array_values(array_filter($limpios, fn ($p) => $p['monto'] > 0)), $pagado, $vuelto];
    }

    private function cliente(array $d): array
    {
        $c = $d['cliente'] ?? [];
        $tipo = (string) ($c['tipo_doc'] ?? '0');
        $num = strtoupper(trim((string) ($c['num_doc'] ?? '')));
        $nombre = mb_strtoupper(trim((string) ($c['nombre'] ?? '')));

        if ($tipo === '0' || $num === '') {
            if ($d['documento'] === '01') {
                $this->fallar('cliente', 'La factura necesita el RUC del cliente.');
            }

            return ['tipo_doc' => '0', 'num_doc' => '-', 'nombre' => 'CLIENTES VARIOS', 'direccion' => null];
        }
        if ($nombre === '') {
            $this->fallar('cliente', 'Escribe el nombre del cliente.');
        }

        return ['tipo_doc' => $tipo, 'num_doc' => $num, 'nombre' => mb_substr($nombre, 0, 250),
            'direccion' => filled($c['direccion'] ?? null) ? mb_substr(trim($c['direccion']), 0, 250) : null];
    }

    private function serie(Empresa $empresa, string $documento): ?Serie
    {
        return Serie::where('empresa_id', $empresa->id)->where('tipo_doc', $documento)->where('ambiente', $empresa->ambiente())
            ->where('activa', true)->orderBy('serie')->first();
    }

    private function emitir(Empresa $empresa, User $user, Venta $venta, array $lineas, array $cliente, array $cuotas = []): Comprobante
    {
        return $this->emision->emitir($empresa, $user, [
            'tipo_doc' => $venta->documento,
            'serie' => $this->serie($empresa, $venta->documento)->serie,
            'moneda' => 'PEN',
            'forma_pago' => $cuotas ? 'credito' : 'contado',
            'cuotas' => $cuotas,
            'cliente' => $cliente,
            'observacion' => 'Venta '.$venta->numeroInterno(),
            'items' => array_map(fn ($l) => [
                'codigo' => $l['codigo'], 'descripcion' => $l['descripcion'], 'unidad' => $l['unidad'],
                'cantidad' => $l['cantidad'], 'precio_unitario' => $l['precio_unitario'], 'afectacion' => $l['afectacion'],
            ], $lineas),
        ]);
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
