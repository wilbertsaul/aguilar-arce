<?php

namespace App\Filament\Resources\Empresas;

use App\Filament\Resources\Cuentas\CuentaResource;
use App\Filament\Resources\Empresas\Pages\ListEmpresas;
use App\Models\Empresa;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Empresas de todas las cuentas, solo para consultar: las configura cada cliente.
 * No se muestran claves (SOL, certificado, API): solo si están configuradas.
 */
class EmpresaResource extends Resource
{
    protected static ?string $model = Empresa::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Facturación';

    protected static ?string $navigationLabel = 'Empresas';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Empresa';

    protected static ?string $pluralModelLabel = 'Empresas';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('cuenta:id,nombre')->withCount('comprobantes');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('ruc')->label('RUC')->searchable(),
                TextColumn::make('razon_social')->label('Razón social')->searchable()->wrap(),
                TextColumn::make('cuenta.nombre')->label('Cuenta')
                    ->url(fn (Empresa $r) => $r->cuenta_id ? CuentaResource::getUrl('view', ['record' => $r->cuenta_id]) : null),
                TextColumn::make('pos_tipo')->label('POS')->badge()->color('gray')->formatStateUsing(fn ($state) => Empresa::POS[$state] ?? $state),
                TextColumn::make('produccion')->label('Ambiente')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Producción' : 'Beta')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
                TextColumn::make('sunat_estado')->label('RUC')->badge()->placeholder('—')
                    ->color(fn ($state) => $state === 'ACTIVO' ? 'success' : 'danger'),
                TextColumn::make('certificado_vence_at')->label('Certificado vence')->date('d/m/Y')->placeholder('—')
                    ->color(fn ($state) => $state && $state->lt(now()->addDays(30)) ? 'danger' : null),
                IconColumn::make('sol')->label('SOL')->boolean()->state(fn (Empresa $r) => $r->tieneSol() && ! $r->usaSolDePrueba()),
                IconColumn::make('api')->label('API SUNAT')->boolean()->state(fn (Empresa $r) => $r->tieneApiSunat()),
                IconColumn::make('whatsapp')->label('WhatsApp')->boolean()->state(fn (Empresa $r) => $r->whatsappVinculado()),
                TextColumn::make('comprobantes_count')->label('Comprobantes')->numeric(),
                TextColumn::make('created_at')->label('Registro')->date('d/m/Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('produccion')->label('Ambiente')->trueLabel('Producción')->falseLabel('Beta'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListEmpresas::route('/')];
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
