<?php

namespace App\Filament\Resources\Cuentas\RelationManagers;

use App\Models\Cuenta;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsuariosRelationManager extends RelationManager
{
    protected static string $relationship = 'usuarios';

    protected static ?string $title = 'Usuarios';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->columns([
                TextColumn::make('name')->label('Nombre'),
                TextColumn::make('email')->label('Correo'),
                TextColumn::make('pivot.rol')->label('Rol')->badge()
                    ->formatStateUsing(fn ($state) => Cuenta::ROLES[$state] ?? $state),
                IconColumn::make('email_verified_at')->label('Correo verificado')->boolean()
                    ->state(fn ($record) => $record->email_verified_at !== null),
                IconColumn::make('activo')->label('Activo')->boolean(),
                TextColumn::make('pivot.created_at')->label('Desde')->dateTime('d/m/Y'),
            ]);
    }
}
