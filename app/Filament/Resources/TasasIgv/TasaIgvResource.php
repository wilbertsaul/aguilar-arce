<?php

namespace App\Filament\Resources\TasasIgv;

use App\Filament\Resources\TasasIgv\Pages\ManageTasasIgv;
use App\Models\TasaIgv;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Tasas de IGV por régimen y fecha. Cargar una tasa de un régimen especial lo
 * habilita para que las empresas lo elijan. No se borran: sustentan lo emitido.
 */
class TasaIgvResource extends Resource
{
    protected static ?string $model = TasaIgv::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Facturación';

    protected static ?string $navigationLabel = 'Tasas de IGV';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'Tasa de IGV';

    protected static ?string $pluralModelLabel = 'Tasas de IGV';

    protected static ?string $slug = 'tasas-igv';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('regimen')->label('Régimen')->options(TasaIgv::REGIMENES)->required()
                ->helperText('Carga un régimen especial solo con la confirmación de un contador: desde ese momento las empresas podrán elegirlo.'),
            DatePicker::make('desde')->label('Rige desde')->required(),
            TextInput::make('tasa')->label('Tasa total (IGV + IPM)')->numeric()->minValue(0.01)->maxValue(30)->suffix('%')->required(),
            TextInput::make('nota')->label('Sustento (norma)')->maxLength(200),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('regimen')->label('Régimen')->formatStateUsing(fn ($state) => TasaIgv::REGIMENES[$state] ?? $state),
                TextColumn::make('desde')->label('Rige desde')->date('d/m/Y')->sortable(),
                TextColumn::make('tasa')->label('Tasa')->suffix(' %'),
                TextColumn::make('nota')->label('Sustento')->wrap(),
            ])
            ->defaultSort('desde', 'desc')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTasasIgv::route('/')];
    }

    public static function canDelete($record): bool
    {
        return false;
    }
}
