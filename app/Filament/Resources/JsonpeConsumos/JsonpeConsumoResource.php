<?php

namespace App\Filament\Resources\JsonpeConsumos;

use App\Filament\Resources\JsonpeConsumos\Pages\ListJsonpeConsumos;
use App\Filament\Resources\JsonpeConsumos\Tables\JsonpeConsumosTable;
use App\Models\JsonpeConsumo;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class JsonpeConsumoResource extends Resource
{
    protected static ?string $model = JsonpeConsumo::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Descargas SUNAT';

    protected static ?string $navigationLabel = 'Consumo json.pe';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Consumo json.pe';

    protected static ?string $pluralModelLabel = 'Consumos json.pe';

    public static function table(Table $table): Table
    {
        return JsonpeConsumosTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJsonpeConsumos::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
