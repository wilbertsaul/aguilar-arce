<?php

namespace App\Filament\Resources\JsonpeConsumos\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class JsonpeConsumosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('funcion')->label('Funci�n')->badge(),
                TextColumn::make('creditos')->label('Cr�ditos')->numeric()->sortable(),
                TextColumn::make('user.name')->label('Usuario'),
                TextColumn::make('referencia')->label('Referencia')->limit(40),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('funcion')
                    ->label('Funci�n')
                    ->options([
                        'facturador' => 'Facturador',
                        'descarga_cliente' => 'Descarga cliente',
                        'descarga_simulador' => 'Descarga simulador',
                        'prueba' => 'Usuario de prueba',
                        'lote' => 'Lote',
                    ]),
            ]);
    }
}
