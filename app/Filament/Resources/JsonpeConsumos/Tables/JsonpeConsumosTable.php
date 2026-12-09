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
                TextColumn::make('funcion')->label('Función')->badge(),
                TextColumn::make('creditos')->label('Créditos')->numeric()->sortable(),
                TextColumn::make('user.name')->label('Usuario'),
                TextColumn::make('referencia')->label('Referencia')->limit(40),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('funcion')
                    ->label('Función')
                    ->options([
                        'facturador' => 'Facturador',
                        'facturacion' => 'Sistema de facturación',
                        'descarga_cliente' => 'Descarga cliente',
                        'descarga_simulador' => 'Descarga simulador',
                        'prueba' => 'Usuario de prueba',
                        'lote' => 'Lote',
                    ]),
            ]);
    }
}
