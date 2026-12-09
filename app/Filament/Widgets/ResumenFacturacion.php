<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ConsumoJsonpe;
use App\Filament\Resources\Cuentas\CuentaResource;
use App\Models\Cuenta;
use App\Models\Pedido;
use App\Models\Plan;
use App\Services\Creditos\CapacidadJsonpe;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Inicio del admin: cuentas, ingresos del mes y capacidad de json.pe. */
class ResumenFacturacion extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected function getStats(): array
    {
        $conPlan = fn ($q) => $q->where('estado', 'activa')->where('expira_at', '>', now());

        $pagando = Cuenta::where('estado', 'activa')->where('interna', false)
            ->whereHas('suscripciones', fn ($q) => $conPlan($q)->whereHas('plan', fn ($p) => $p->where('periodicidad', '!=', Plan::PERIODICIDAD_PRUEBA)))
            ->count();
        $enPrueba = Cuenta::where('estado', 'activa')->where('interna', false)
            ->whereHas('suscripciones', fn ($q) => $conPlan($q)->whereHas('plan', fn ($p) => $p->where('periodicidad', Plan::PERIODICIDAD_PRUEBA)))
            ->count();
        $pendientes = Cuenta::where('estado', 'pendiente_pago')->count();
        $suspendidas = Cuenta::where('estado', 'suspendida')->count();

        $ingresos = (float) Pedido::where('estado', 'pagado')->where('updated_at', '>=', now()->startOfMonth())->sum('monto');
        $cap = app(CapacidadJsonpe::class)->resumen();

        return [
            Stat::make('Cuentas con plan pagado', number_format($pagando))
                ->description($enPrueba.' en prueba gratuita')
                ->url(CuentaResource::getUrl('index')),
            Stat::make('Cuentas sin plan vigente', number_format($pendientes))
                ->description($suspendidas.' suspendida'.($suspendidas === 1 ? '' : 's'))
                ->color($suspendidas ? 'danger' : 'gray'),
            Stat::make('Cobrado este mes', 'S/ '.number_format($ingresos, 2))
                ->description('Pagos confirmados (Culqi y manuales)'),
            Stat::make('Capacidad json.pe vendida', $cap['porcentaje'].'%')
                ->description(number_format($cap['comprometido']).' de '.number_format($cap['capacidad']).' créditos al mes')
                ->color(match ($cap['nivel']) { 'excedido' => 'danger', 'alerta' => 'warning', default => 'success' })
                ->url(ConsumoJsonpe::getUrl()),
        ];
    }
}
