<?php

namespace App\Filament\Resources\Pedidos;

use App\Filament\Resources\Pedidos\Pages\ListPedidos;
use App\Models\Pedido;
use App\Services\Facturacion\ComprobanteByt;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Pagos de planes (Culqi y activaciones manuales), de facturación y de descargas. */
class PedidoResource extends Resource
{
    protected static ?string $model = Pedido::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Facturación';

    protected static ?string $navigationLabel = 'Pagos';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Pago';

    protected static ?string $pluralModelLabel = 'Pagos';

    public const ESTADOS = ['pendiente' => 'Pendiente', 'procesando' => 'Procesando', 'pagado' => 'Pagado', 'fallido' => 'Fallido'];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['cuenta:id,nombre', 'user:id,email', 'plan:id,nombre,tipo', 'comprobante:id,serie,numero,estado']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('cliente')->label('Cliente')
                    ->state(fn (Pedido $r) => $r->cuenta?->nombre ?? $r->user?->email ?? '—')
                    ->description(fn (Pedido $r) => $r->cuenta ? $r->user?->email : 'Descargas'),
                TextColumn::make('plan.nombre')->label('Plan'),
                TextColumn::make('monto')->label('Monto')->money('PEN')->sortable(),
                TextColumn::make('metodo')->label('Medio')->badge()->placeholder('—'),
                TextColumn::make('estado')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => self::ESTADOS[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'pagado' => 'success',
                        'fallido' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('comprobante_estado')->label('Comprobante BYT')->badge()->placeholder('—')
                    ->color(fn ($state) => match ($state) {
                        'emitido' => 'success',
                        'error' => 'danger',
                        'pendiente', 'emitiendo' => 'warning',
                        default => 'gray',
                    })
                    ->description(fn (Pedido $r) => $r->comprobante ? $r->comprobante->serie.'-'.$r->comprobante->numero.' · '.$r->comprobante->estado : null),
                TextColumn::make('referencia')->label('Referencia')->limit(24)->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('notas')->label('Notas')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('emitirComprobante')
                    ->label(fn (Pedido $r) => $r->comprobante_estado === 'error' ? 'Reintentar comprobante' : 'Emitir comprobante')
                    ->icon('heroicon-o-document-check')
                    ->visible(fn (Pedido $r) => $r->estado === 'pagado' && ! $r->comprobante_id
                        && in_array($r->comprobante_estado, ['pendiente', 'error'], true) && app(ComprobanteByt::class)->activo())
                    ->requiresConfirmation()
                    ->action(function (Pedido $r) {
                        $resultado = app(ComprobanteByt::class)->emitir($r);
                        $r->refresh();
                        $aviso = Notification::make()->title($resultado === 'emitido'
                            ? 'Comprobante emitido: se envía a SUNAT en segundo plano'
                            : 'No se emitió ('.$resultado.')');
                        ($resultado === 'emitido' ? $aviso->success() : $aviso->danger()->body($r->notas))->send();
                    }),
            ])
            ->filters([
                SelectFilter::make('comprobante_estado')->label('Comprobante BYT')->options([
                    'pendiente' => 'Pendiente', 'emitido' => 'Emitido', 'error' => 'Error', 'no_aplica' => 'No aplica',
                ]),
                SelectFilter::make('estado')->label('Estado')->options(self::ESTADOS),
                SelectFilter::make('metodo')->label('Medio')->options(['tarjeta' => 'Tarjeta', 'yape' => 'Yape', 'manual' => 'Manual']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPedidos::route('/')];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }
}
