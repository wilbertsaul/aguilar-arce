<?php

namespace App\Filament\Resources\Cuentas\Pages;

use App\Filament\Resources\Cuentas\CuentaResource;
use App\Models\Cuenta;
use App\Models\Plan;
use App\Services\AdminCuentaService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewCuenta extends ViewRecord
{
    protected static string $resource = CuentaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('activarPlan')
                ->label('Activar plan')
                ->icon('heroicon-o-check-badge')
                ->visible(fn (Cuenta $record) => ! $record->estaSuspendida() && ! $record->interna)
                ->modalDescription('Para pagos fuera de Culqi (transferencia), cortesías o correcciones. Si la cuenta tiene un plan vigente, se renueva o se cambia como en un pago normal.')
                ->schema([
                    Select::make('plan_id')->label('Plan')->required()
                        ->options(fn () => Plan::facturacion()->where('activo', true)->orderBy('orden')->get()
                            ->mapWithKeys(fn (Plan $p) => [$p->id => $p->nombre.' · '.$p->periodicidad.' · S/ '.number_format((float) $p->precio, 2)]))
                        ->live()
                        ->afterStateUpdated(fn ($state, callable $set) => $set('monto', Plan::find($state)?->precio)),
                    TextInput::make('monto')->label('Monto cobrado (S/)')->numeric()->minValue(0)->required()
                        ->helperText('0 si es cortesía. Con monto, queda pendiente el comprobante de BYT SOLUTION.'),
                    Textarea::make('notas')->label('Motivo / referencia del pago')->required()->maxLength(300),
                ])
                ->action(function (array $data, Cuenta $record) {
                    try {
                        app(AdminCuentaService::class)->activarPlan($record, Plan::findOrFail($data['plan_id']), (float) $data['monto'], $data['notas'], auth()->user());
                        Notification::make()->success()->title('Plan activado')->send();
                    } catch (\RuntimeException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
            Action::make('marcarInterna')
                ->label('Es la cuenta de BYT SOLUTION')
                ->icon('heroicon-o-building-library')
                ->color('gray')
                ->visible(fn (Cuenta $record) => ! $record->interna && ! Cuenta::where('interna', true)->exists())
                ->requiresConfirmation()
                ->modalHeading('Marcar como cuenta interna de BYT SOLUTION')
                ->modalDescription('Para la cuenta con la que BYT SOLUTION emite sus propios comprobantes (por ejemplo, los del cobro de planes). Queda activa sin plan, sin vencimiento ni límites, y no cuenta como cliente en las métricas. Solo puede haber una.')
                ->action(function (Cuenta $record) {
                    try {
                        app(AdminCuentaService::class)->marcarInterna($record, auth()->user());
                        Notification::make()->success()->title('Ahora es la cuenta interna de BYT SOLUTION')->send();
                    } catch (\RuntimeException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
            Action::make('pruebaPos')
                ->label(fn (Cuenta $record) => $record->prueba_pos ? 'Quitar POS de prueba' : 'Habilitar POS de prueba')
                ->icon('heroicon-o-beaker')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn (Cuenta $record) => $record->prueba_pos
                    ? 'La cuenta vuelve a depender de su plan para el punto de venta. Las empresas no cambian de rubro: si el plan no lo incluye, solo podrán pasar a «Ninguno».'
                    : 'Para cuentas de prueba: podrán elegir y cambiar el rubro (Market, Ferretería, Hotel) aunque su plan aún no incluya el punto de venta. El rubro igual queda fijo cuando la empresa emite su primer comprobante real.')
                ->action(function (Cuenta $record) {
                    $record->update(['prueba_pos' => ! $record->prueba_pos]);
                    Notification::make()->success()->title($record->prueba_pos ? 'POS de prueba habilitado' : 'POS de prueba quitado')->send();
                }),
            Action::make('suspender')
                ->label('Suspender')
                ->color('danger')
                ->icon('heroicon-o-no-symbol')
                ->visible(fn (Cuenta $record) => ! $record->estaSuspendida())
                ->requiresConfirmation()
                ->modalDescription('La cuenta queda en solo lectura: puede ver y descargar lo que tiene, pero no emitir, descargar compras ni pagar.')
                ->schema([Textarea::make('motivo')->label('Motivo')->required()->maxLength(300)])
                ->action(function (array $data, Cuenta $record) {
                    app(AdminCuentaService::class)->suspender($record, auth()->user(), $data['motivo']);
                    Notification::make()->success()->title('Cuenta suspendida')->send();
                }),
            Action::make('reactivar')
                ->label('Reactivar')
                ->color('success')
                ->icon('heroicon-o-arrow-path')
                ->visible(fn (Cuenta $record) => $record->estaSuspendida())
                ->requiresConfirmation()
                ->action(function (Cuenta $record) {
                    app(AdminCuentaService::class)->reactivar($record, auth()->user());
                    Notification::make()->success()->title('Cuenta reactivada')->send();
                }),
            EditAction::make(),
        ];
    }
}
