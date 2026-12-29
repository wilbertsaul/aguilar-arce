<?php

namespace App\Services\Pos;

use App\Models\CajaTurno;
use App\Models\Comprobante;
use App\Models\Devolucion;
use App\Models\Serie;
use App\Models\StockMovimiento;
use App\Models\User;
use App\Models\Venta;
use App\Services\Facturacion\EmisionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anulación y devolución de ventas del punto de venta (dueño o administrador).
 *
 * - Con boleta o factura aceptada por SUNAT se emite una nota de crédito: motivo 01
 *   (anulación) o 06 (devolución total) si se devuelve todo de una vez; 07 (por ítem)
 *   si es parcial o ya hubo devoluciones.
 * - Nota de venta interna, o comprobante rechazado o ya anulado en SUNAT: no hay nada
 *   que informar; solo se registra la devolución.
 * - En una venta al crédito lo devuelto rebaja primero el saldo; solo el exceso se
 *   reembolsa. El reembolso sale de la caja abierta de quien lo registra.
 * - El stock se repone (si se pide) solo de las líneas que lo descontaron al vender.
 *
 * Todo ocurre en una transacción con la venta bloqueada: nada se devuelve dos veces.
 */
class DevolucionService
{
    public function __construct(
        private readonly CajaService $cajas,
        private readonly StockService $stock,
        private readonly EmisionService $emision,
    ) {}

    /** Motivo por el que la venta no admite anulación ni devolución, o null. */
    public function motivoNoDevolvible(Venta $venta, User $user): ?string
    {
        $c = $venta->comprobante;

        return match (true) {
            ! $user->puede('administrar_pos', $venta->empresa) => 'Solo el dueño o el administrador de la empresa anulan o devuelven ventas.',
            $venta->estado === 'anulada' => 'La venta ya está anulada.',
            $venta->porDevolver() <= 0 => 'Ya se devolvió todo lo de esta venta.',
            $c !== null && in_array($c->estado, ['pendiente', 'enviado', 'error'], true) => 'SUNAT aún no acepta el comprobante. Espera a que se envíe y vuelve a intentarlo.',
            $c !== null && $c->esValido() && $c->ambiente !== $venta->empresa->ambiente() => 'El comprobante es de beta y la empresa ya emite en producción.',
            default => null,
        };
    }

    /** ¿La devolución necesita una nota de crédito electrónica? */
    public function necesitaNota(Venta $venta): bool
    {
        return $venta->comprobante?->esValido() ?? false;
    }

    /**
     * @param  array{tipo: string, motivo: string, lineas?: array<int|string, float|string>, repone_stock?: bool, medio?: string|null}  $d
     *                                                                                                                                     lineas: id de la línea de venta => cantidad a devolver (en la unidad vendida)
     */
    public function registrar(Venta $venta, User $user, array $d): Devolucion
    {
        if ($razon = $this->motivoNoDevolvible($venta, $user)) {
            $this->fallar('devolucion', $razon);
        }

        $tipo = $d['tipo'] ?? '';
        if (! array_key_exists($tipo, Devolucion::TIPOS)) {
            $this->fallar('devolucion', 'Elige si anulas la venta o registras una devolución.');
        }
        $motivo = trim((string) ($d['motivo'] ?? ''));
        if ($motivo === '' || mb_strlen($motivo) > 200) {
            $this->fallar('motivo', 'Indica el motivo (hasta 200 caracteres).');
        }
        $medio = $d['medio'] ?? 'efectivo';
        if (! array_key_exists($medio, CajaTurno::MEDIOS)) {
            $this->fallar('medio', 'Elige cómo se devuelve el dinero.');
        }
        $repone = (bool) ($d['repone_stock'] ?? true);

        return DB::transaction(function () use ($venta, $user, $tipo, $motivo, $medio, $repone, $d) {
            $v = Venta::whereKey($venta->id)->lockForUpdate()->with(['items.devoluciones', 'comprobante', 'empresa'])->firstOrFail();

            if ($razon = $this->motivoNoDevolvible($v, $user)) {
                $this->fallar('devolucion', $razon);
            }

            $lineas = $this->lineas($v, $tipo, $d['lineas'] ?? []);
            $todo = $v->devuelto <= 0 && collect($lineas)->every(fn ($l) => $l['completa']);
            $monto = $todo ? round($v->porDevolver(), 2) : round(min(array_sum(array_column($lineas, 'total')), $v->porDevolver()), 2);

            // Al crédito: lo devuelto rebaja primero el saldo pendiente.
            $aSaldo = $v->forma_pago === 'credito' ? round(min($v->saldo, $monto), 2) : 0.0;
            $reembolso = round($monto - $aSaldo, 2);

            $turno = null;
            if ($reembolso > 0) {
                $turno = $this->cajas->turnoDe($v->empresa, $user) ?? $this->fallar('devolucion', 'Abre tu caja: el reembolso de S/ '.number_format($reembolso, 2).' sale de ella.');
                if ($medio === 'efectivo' && $reembolso > ($this->cajas->esperado($turno)['efectivo'] ?? 0) + 0.001) {
                    $this->fallar('medio', 'No hay tanto efectivo en tu caja para devolver S/ '.number_format($reembolso, 2).'.');
                }
            }

            $nota = $this->necesitaNota($v) ? $this->emitirNota($v, $user, $tipo, $motivo, $lineas, $todo) : null;

            $devolucion = Devolucion::create([
                'empresa_id' => $v->empresa_id, 'venta_id' => $v->id, 'user_id' => $user->id, 'turno_id' => $turno?->id,
                'tipo' => $tipo, 'motivo' => mb_substr($motivo, 0, 200), 'monto' => $monto, 'a_saldo' => $aSaldo,
                'reembolso' => $reembolso, 'medio' => $reembolso > 0 ? $medio : null, 'repone_stock' => $repone,
                'comprobante_id' => $nota?->id,
            ]);

            foreach ($lineas as $l) {
                $item = $devolucion->items()->create(['venta_item_id' => $l['item']->id, 'cantidad' => $l['cantidad'], 'total' => $l['total']]);

                // Solo se repone lo que se descontó al vender (productos que controlan stock).
                $salida = StockMovimiento::where('tipo', 'venta')->where('origen', 'venta_item:'.$l['item']->id)->first();
                if ($repone && $salida && $l['item']->producto) {
                    $this->stock->mover($l['item']->producto, 'devolucion', round($l['cantidad'] * ($l['item']->factor ?: 1), 4),
                        'devolucion_item:'.$item->id, $user, 'Devolución de '.$v->numeroInterno());
                }
            }

            $devuelto = round($v->devuelto + $monto, 2);
            $v->update([
                'devuelto' => $devuelto,
                'saldo' => round($v->saldo - $aSaldo, 2),
                'estado' => $devuelto >= $v->total - 0.001 ? 'anulada' : $v->estado,
            ]);

            return $devolucion->load('items');
        });
    }

    /**
     * Cantidades a devolver por línea. Anular toma todo lo pendiente de cada línea.
     *
     * @return list<array{item: \App\Models\VentaItem, cantidad: float, total: float, completa: bool}>
     */
    private function lineas(Venta $v, string $tipo, array $pedidas): array
    {
        $lineas = [];

        foreach ($v->items as $item) {
            $yaDevuelta = (float) $item->devoluciones->sum('cantidad');
            $pendiente = round($item->cantidad - $yaDevuelta, 4);
            $cantidad = $tipo === 'anulacion' ? $pendiente : round((float) ($pedidas[$item->id] ?? 0), 4);

            if ($cantidad <= 0) {
                continue;
            }
            if ($cantidad > $pendiente + 0.00001) {
                $this->fallar('lineas', "De {$item->descripcion} solo quedan ".StockService::formato($pendiente).' por devolver.');
            }

            $completa = abs($cantidad - $pendiente) < 0.00001;
            // Lo que queda de la línea se devuelve por su saldo exacto, para que los redondeos no dejen centavos.
            $yaTotal = (float) $item->devoluciones->sum('total');
            $total = $completa ? round($item->total - $yaTotal, 2) : round($cantidad * $item->precio_unitario, 2);

            $lineas[] = ['item' => $item, 'cantidad' => $cantidad, 'total' => $total, 'completa' => $completa];
        }

        if ($lineas === []) {
            $this->fallar('lineas', 'Indica qué productos y cuántos se devuelven.');
        }
        if ($tipo === 'anulacion' && count($lineas) !== $v->items->count() && $v->devuelto <= 0) {
            $this->fallar('lineas', 'No se pudo anular la venta completa.');
        }

        return $lineas;
    }

    /** Nota de crédito del comprobante de la venta, en la misma transacción. */
    private function emitirNota(Venta $v, User $user, string $tipo, string $motivo, array $lineas, bool $todo): Comprobante
    {
        $c = $v->comprobante;
        $serie = Serie::where('empresa_id', $v->empresa_id)->where('tipo_doc', '07')->where('ambiente', $c->ambiente)
            ->where('activa', true)->where('serie', 'like', $c->serie[0].'%')->orderBy('serie')->first()
            ?? $this->fallar('devolucion', 'No hay una serie activa de nota de crédito para '.mb_strtolower($c->tipoNombre()).'s.');

        $codigo = $todo ? ($tipo === 'anulacion' ? '01' : '06') : '07';

        return $this->emision->emitir($v->empresa, $user, [
            'tipo_doc' => '07',
            'serie' => $serie->serie,
            'afectado_id' => $c->id,
            'motivo_codigo' => $codigo,
            'motivo_descripcion' => mb_substr($motivo, 0, 250),
            'moneda' => $c->moneda,
            'forma_pago' => 'contado',
            // La emisión usa el cliente del comprobante; se envía igual porque se valida antes.
            'cliente' => ['tipo_doc' => $c->cli_tipo_doc, 'num_doc' => $c->cli_num_doc ?: '-', 'nombre' => $c->cli_nombre ?: 'CLIENTES VARIOS'],
            'observacion' => ($tipo === 'anulacion' ? 'Anulación' : 'Devolución').' de la venta '.$v->numeroInterno(),
            'items' => array_map(fn ($l) => [
                'codigo' => $l['item']->codigo, 'descripcion' => $l['item']->descripcion, 'unidad' => $l['item']->unidad,
                'cantidad' => $l['cantidad'], 'precio_unitario' => $l['item']->precio_unitario, 'afectacion' => $l['item']->afectacion,
            ], $lineas),
        ]);
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
