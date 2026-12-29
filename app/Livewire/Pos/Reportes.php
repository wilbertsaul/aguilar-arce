<?php

namespace App\Livewire\Pos;

use App\Livewire\Pos\Concerns\EligeEmpresaPos;
use App\Models\Abono;
use App\Models\CajaTurno;
use App\Models\Devolucion;
use App\Models\Empresa;
use App\Models\Venta;
use App\Models\VentaPago;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reportes del punto de venta (dueño y administrador). Todo se cuenta por la fecha
 * de la venta y ya sin lo devuelto: una devolución posterior rebaja la venta original.
 * "Cobrado por medio" es caja: pagos, abonos y reembolsos por la fecha en que ocurrieron.
 */
class Reportes extends Component
{
    use EligeEmpresaPos;

    /** Solo empresas donde el usuario administra el punto de venta. */
    protected string $permisoPos = 'administrar_pos';

    public const MAX_DIAS = 366;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $desde = '';

    #[Url]
    public string $hasta = '';

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function rango(): array
    {
        $fecha = fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::parse($v) : null;
        $hasta = min($fecha($this->hasta) ?? CarbonImmutable::today(), CarbonImmutable::today());
        $desde = $fecha($this->desde) ?? $hasta->startOfMonth();

        if ($desde->gt($hasta)) {
            $desde = $hasta;
        }
        if ($desde->diffInDays($hasta) >= self::MAX_DIAS) {
            $desde = $hasta->subDays(self::MAX_DIAS - 1);
        }

        return [$desde->startOfDay(), $hasta->endOfDay()];
    }

    private function ventas(Empresa $empresa, array $rango)
    {
        return Venta::where('ventas.empresa_id', $empresa->id)->whereBetween('ventas.created_at', $rango);
    }

    /** Líneas vendidas con lo devuelto de cada una (cantidad y monto). */
    private function lineas(Empresa $empresa, array $rango)
    {
        $devueltas = DB::table('devolucion_items')->selectRaw('venta_item_id, sum(cantidad) as cant, sum(total) as monto')->groupBy('venta_item_id');

        return DB::table('venta_items as i')
            ->join('ventas', 'ventas.id', '=', 'i.venta_id')
            ->leftJoinSub($devueltas, 'd', 'd.venta_item_id', '=', 'i.id')
            ->where('ventas.empresa_id', $empresa->id)
            ->whereBetween('ventas.created_at', $rango);
    }

    private function datos(Empresa $empresa): array
    {
        $rango = $this->rango();
        $netoLinea = '(i.total - coalesce(d.monto, 0))';
        $costoLinea = '((i.cantidad - coalesce(d.cant, 0)) * i.costo)';

        $resumen = $this->ventas($empresa, $rango)
            ->selectRaw("count(*) as n, coalesce(sum(total), 0) as bruto, coalesce(sum(devuelto), 0) as devuelto, sum(case when estado = 'anulada' then 1 else 0 end) as anuladas")
            ->first();
        $costo = (float) $this->lineas($empresa, $rango)->sum(DB::raw($costoLinea));
        $neto = round((float) $resumen->bruto - (float) $resumen->devuelto, 2);

        $productos = $this->lineas($empresa, $rango)
            ->selectRaw("i.descripcion, i.unidad, sum(i.cantidad - coalesce(d.cant, 0)) as cantidad, sum($netoLinea) as neto, sum($costoLinea) as costo")
            ->groupBy('i.descripcion', 'i.unidad')
            ->orderByDesc('neto')->limit(100)->get()
            ->map(fn ($r) => (object) ['descripcion' => $r->descripcion, 'unidad' => $r->unidad, 'cantidad' => (float) $r->cantidad,
                'neto' => round((float) $r->neto, 2), 'costo' => round((float) $r->costo, 2), 'ganancia' => round((float) $r->neto - (float) $r->costo, 2)])
            ->filter(fn ($r) => $r->cantidad > 0.00001 || abs($r->neto) > 0.001)->values();

        $dias = $this->ventas($empresa, $rango)
            ->selectRaw('date(created_at) as dia, count(*) as n, sum(total) as bruto, sum(devuelto) as devuelto')
            ->groupBy(DB::raw('date(created_at)'))->orderBy('dia')->get()
            ->map(fn ($r) => (object) ['dia' => $r->dia, 'n' => (int) $r->n, 'bruto' => round((float) $r->bruto, 2),
                'devuelto' => round((float) $r->devuelto, 2), 'neto' => round((float) $r->bruto - (float) $r->devuelto, 2)]);

        $vendedores = $this->ventas($empresa, $rango)->join('users', 'users.id', '=', 'ventas.user_id')
            ->selectRaw('users.name, count(*) as n, sum(ventas.total - ventas.devuelto) as neto')
            ->groupBy('users.id', 'users.name')->orderByDesc('neto')->get();

        $documentos = $this->ventas($empresa, $rango)
            ->selectRaw('documento, count(*) as n, sum(total - devuelto) as neto')->groupBy('documento')->get();

        return [
            'rango' => $rango,
            'resumen' => [
                'n' => (int) $resumen->n, 'anuladas' => (int) $resumen->anuladas, 'bruto' => round((float) $resumen->bruto, 2),
                'devuelto' => round((float) $resumen->devuelto, 2), 'neto' => $neto, 'costo' => round($costo, 2),
                'ganancia' => round($neto - $costo, 2), 'margen' => $neto > 0 ? round(($neto - $costo) / $neto * 100, 1) : null,
                'ticket' => $resumen->n - $resumen->anuladas > 0 ? round($neto / ($resumen->n - $resumen->anuladas), 2) : 0,
                'por_cobrar' => round((float) Venta::where('empresa_id', $empresa->id)->where('forma_pago', 'credito')->where('estado', '!=', 'anulada')->sum('saldo'), 2),
            ],
            'productos' => $productos,
            'dias' => $dias,
            'vendedores' => $vendedores,
            'documentos' => $documentos,
            'medios' => $this->medios($empresa, $rango),
        ];
    }

    /** Dinero cobrado por medio en el periodo: pagos + abonos − reembolsos. */
    private function medios(Empresa $empresa, array $rango): Collection
    {
        $pagos = VentaPago::whereHas('venta', fn ($q) => $q->where('empresa_id', $empresa->id))->whereBetween('created_at', $rango)
            ->selectRaw('medio, sum(monto) as t')->groupBy('medio')->pluck('t', 'medio');
        $abonos = Abono::where('empresa_id', $empresa->id)->whereBetween('created_at', $rango)->selectRaw('medio, sum(monto) as t')->groupBy('medio')->pluck('t', 'medio');
        $reembolsos = Devolucion::where('empresa_id', $empresa->id)->whereNotNull('medio')->whereBetween('created_at', $rango)
            ->selectRaw('medio, sum(reembolso) as t')->groupBy('medio')->pluck('t', 'medio');

        return collect(CajaTurno::MEDIOS)->map(fn ($nombre, $medio) => (object) [
            'nombre' => $nombre,
            'cobrado' => round((float) ($pagos[$medio] ?? 0) + (float) ($abonos[$medio] ?? 0), 2),
            'reembolsado' => round((float) ($reembolsos[$medio] ?? 0), 2),
            'neto' => round((float) ($pagos[$medio] ?? 0) + (float) ($abonos[$medio] ?? 0) - (float) ($reembolsos[$medio] ?? 0), 2),
        ])->filter(fn ($m) => $m->cobrado != 0 || $m->reembolsado != 0);
    }

    /** CSV para Excel (separador ; y BOM UTF-8). */
    public function descargar(string $reporte): ?StreamedResponse
    {
        $empresa = $this->exigirEmpresa();
        $datos = $this->datos($empresa);
        [$desde, $hasta] = $datos['rango'];

        [$cabecera, $filas] = match ($reporte) {
            'productos' => [['Producto', 'Unidad', 'Cantidad', 'Venta neta', 'Costo', 'Ganancia'],
                $datos['productos']->map(fn ($p) => [$p->descripcion, $p->unidad, $p->cantidad, $p->neto, $p->costo, $p->ganancia])],
            'dias' => [['Fecha', 'Ventas', 'Vendido', 'Devuelto', 'Neto'],
                $datos['dias']->map(fn ($d) => [$d->dia, $d->n, $d->bruto, $d->devuelto, $d->neto])],
            default => abort(404),
        };

        $nombre = "reporte-{$reporte}-{$empresa->ruc}-{$desde->format('Ymd')}-{$hasta->format('Ymd')}.csv";

        return response()->streamDownload(function () use ($cabecera, $filas) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $cabecera, ';');
            foreach ($filas as $fila) {
                fputcsv($out, array_map(fn ($v) => is_float($v) ? str_replace('.', ',', (string) $v) : $v, $fila), ';');
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $empresa = $this->empresaElegida();
        $datos = $empresa ? $this->datos($empresa) : null;

        if ($datos) {
            [$desde, $hasta] = $datos['rango'];
            $this->desde = $desde->toDateString();
            $this->hasta = $hasta->toDateString();
        }

        return view('livewire.pos.reportes', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'd' => $datos,
        ]);
    }
}
