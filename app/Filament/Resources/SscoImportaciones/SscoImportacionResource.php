<?php

namespace App\Filament\Resources\SscoImportaciones;

use App\Filament\Resources\SscoImportaciones\Pages\ManageSscoImportaciones;
use App\Models\SscoImportacion;
use App\Models\SscoSujeto;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Historial de revisiones de las listas SSCO: aquí se ve si SUNAT cambió el formato. */
class SscoImportacionResource extends Resource
{
    protected static ?string $model = SscoImportacion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = 'Facturación';

    protected static ?string $navigationLabel = 'Listas SSCO';

    protected static ?int $navigationSort = 7;

    protected static ?string $modelLabel = 'Revisión SSCO';

    protected static ?string $pluralModelLabel = 'Listas SSCO';

    protected static ?string $slug = 'listas-ssco';

    public static function getNavigationBadge(): ?string
    {
        // Avisa si la última revisión de alguna lista no fue correcta.
        $malas = collect(array_keys(SscoSujeto::LISTAS))->filter(fn ($l) => in_array(
            SscoImportacion::where('lista', $l)->latest('id')->value('resultado'), ['rechazado', 'error'], true))->count();

        return $malas ? (string) $malas : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Revisada')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('lista')->label('Lista')->formatStateUsing(fn ($state) => SscoSujeto::LISTAS[$state] ?? $state)->wrap(),
                TextColumn::make('resultado')->label('Resultado')->badge()
                    ->formatStateUsing(fn ($state) => SscoImportacion::RESULTADOS[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'ok' => 'success', 'sin_cambios' => 'gray', default => 'danger'
                    }),
                TextColumn::make('archivo_fecha')->label('Archivo de SUNAT')->dateTime('d/m/Y H:i'),
                TextColumn::make('sujetos')->label('Contribuyentes'),
                TextColumn::make('retirados')->label('Salieron'),
                TextColumn::make('mensaje')->label('Detalle')->wrap(),
            ])
            ->filters([SelectFilter::make('resultado')->options(SscoImportacion::RESULTADOS)])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageSscoImportaciones::route('/')];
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
