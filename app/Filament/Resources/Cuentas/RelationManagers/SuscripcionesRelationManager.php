<?php

namespace App\Filament\Resources\Cuentas\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SuscripcionesRelationManager extends RelationManager
{
    protected static string $relationship = 'suscripciones';

    protected static ?string $title = 'Suscripciones';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('plan.nombre')->label('Plan'),
                TextColumn::make('periodo')->label('Periodicidad')->badge(),
                TextColumn::make('estado')->label('Estado')->badge()
                    ->color(fn ($state, $record) => $state === 'activa' && $record->expira_at?->isFuture() ? 'success' : 'gray'),
                TextColumn::make('inicia_at')->label('Inicio')->dateTime('d/m/Y'),
                TextColumn::make('expira_at')->label('Vence')->dateTime('d/m/Y'),
            ])
            ->defaultSort('expira_at', 'desc');
    }
}
