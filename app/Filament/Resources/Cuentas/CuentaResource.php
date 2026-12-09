<?php

namespace App\Filament\Resources\Cuentas;

use App\Filament\Resources\Cuentas\Pages\EditCuenta;
use App\Filament\Resources\Cuentas\Pages\ListCuentas;
use App\Filament\Resources\Cuentas\Pages\ViewCuenta;
use App\Filament\Resources\Cuentas\RelationManagers\EmpresasRelationManager;
use App\Filament\Resources\Cuentas\RelationManagers\PedidosRelationManager;
use App\Filament\Resources\Cuentas\RelationManagers\SuscripcionesRelationManager;
use App\Filament\Resources\Cuentas\RelationManagers\UsuariosRelationManager;
use App\Models\Cuenta;
use App\Services\CupoService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Cuentas del sistema de facturación: estado, plan, consumo y acciones de soporte. */
class CuentaResource extends Resource
{
    protected static ?string $model = Cuenta::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Facturación';

    protected static ?string $navigationLabel = 'Cuentas';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Cuenta';

    protected static ?string $pluralModelLabel = 'Cuentas';

    public const ESTADOS = ['pendiente_pago' => 'Pendiente de pago', 'activa' => 'Activa', 'suspendida' => 'Suspendida'];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('owner:id,name,email')->withCount(['empresas', 'usuarios']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cuenta')->columns(2)->schema([
                TextInput::make('nombre')->label('Nombre')->required()->maxLength(150),
            ]),
            Section::make('Datos para el comprobante de BYT SOLUTION')->columns(2)->schema([
                Select::make('fact_tipo_doc')->label('Documento')->options(['1' => 'DNI (boleta)', '6' => 'RUC (factura)'])->required(),
                TextInput::make('fact_num_doc')->label('Número')->required()->maxLength(11),
                TextInput::make('fact_nombre')->label('Nombre o razón social')->required()->maxLength(250),
                TextInput::make('fact_direccion')->label('Dirección')->maxLength(250),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cuenta')->columns(3)->schema([
                TextEntry::make('nombre')->label('Nombre'),
                TextEntry::make('owner.email')->label('Dueño'),
                TextEntry::make('estado')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state, Cuenta $record) => $record->interna ? 'Interna de BYT SOLUTION' : (self::ESTADOS[$state] ?? $state))
                    ->color(fn ($state, Cuenta $record) => $record->interna ? 'info' : self::colorEstado($state)),
                TextEntry::make('plan')->label('Plan vigente')
                    ->state(fn (Cuenta $r) => $r->suscripcionVigente()?->plan?->nombre ?? 'Sin plan vigente'),
                TextEntry::make('vence')->label('Vence')
                    ->state(fn (Cuenta $r) => $r->suscripcionVigente()?->expira_at?->format('d/m/Y') ?? '—'),
                TextEntry::make('created_at')->label('Registrada')->dateTime('d/m/Y H:i'),
            ]),
            Section::make('Consumo del periodo')->columns(3)->schema(
                collect(\App\Models\SuscripcionCupo::RECURSOS)->map(fn ($etiqueta, $recurso) => TextEntry::make('consumo_'.$recurso)
                    ->label($etiqueta)
                    ->state(function (Cuenta $r) use ($recurso) {
                        $c = app(CupoService::class)->resumen($r)[$recurso] ?? null;

                        return $c ? number_format($c['usado']).' de '.number_format($c['incluido']) : '—';
                    }))->values()->all()
            ),
            Section::make('Datos para el comprobante de BYT SOLUTION')->columns(3)->collapsed()->schema([
                TextEntry::make('fact_tipo_doc')->label('Documento')->formatStateUsing(fn ($s) => $s === '6' ? 'RUC' : 'DNI'),
                TextEntry::make('fact_num_doc')->label('Número'),
                TextEntry::make('fact_nombre')->label('Nombre'),
                TextEntry::make('fact_direccion')->label('Dirección')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('nombre')->label('Cuenta')->searchable()->sortable(),
                TextColumn::make('owner.email')->label('Dueño')->searchable(),
                TextColumn::make('estado')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state, Cuenta $record) => $record->interna ? 'Interna BYT' : (self::ESTADOS[$state] ?? $state))
                    ->color(fn ($state, Cuenta $record) => $record->interna ? 'info' : self::colorEstado($state)),
                TextColumn::make('plan')->label('Plan')
                    ->state(fn (Cuenta $r) => $r->suscripcionVigente()?->plan?->nombre ?? '—'),
                TextColumn::make('vence')->label('Vence')
                    ->state(fn (Cuenta $r) => $r->suscripcionVigente()?->expira_at?->format('d/m/Y') ?? '—'),
                TextColumn::make('empresas_count')->label('Empresas')->numeric(),
                TextColumn::make('usuarios_count')->label('Usuarios')->numeric(),
                TextColumn::make('created_at')->label('Registro')->dateTime('d/m/Y')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('estado')->label('Estado')->options(self::ESTADOS),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function colorEstado(?string $estado): string
    {
        return match ($estado) {
            'activa' => 'success',
            'suspendida' => 'danger',
            default => 'warning',
        };
    }

    public static function getRelations(): array
    {
        return [
            EmpresasRelationManager::class,
            UsuariosRelationManager::class,
            SuscripcionesRelationManager::class,
            PedidosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCuentas::route('/'),
            'view' => ViewCuenta::route('/{record}'),
            'edit' => EditCuenta::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }
}
