<?php

namespace App\Filament\Resources\Usuarios\Schemas;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UsuarioForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Datos del usuario')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Nombre')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->label('Email')
                        ->email()
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                    TextInput::make('password')
                        ->label('Contraseña')
                        ->password()
                        ->revealable()
                        ->default(fn () => \Illuminate\Support\Str::random(12))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn ($state) => filled($state))
                        ->helperText('Se genera automáticamente. Cópiala antes de guardar.'),
                    Select::make('rol')
                        ->label('Rol base')
                        ->options(['admin' => 'Administrador', 'operador' => 'Operador'])
                        ->default('operador')
                        ->required(),
                    Toggle::make('activo')
                        ->label('Activo')
                        ->default(true),
                ]),

            Section::make('Roles (Spatie)')
                ->schema([
                    CheckboxList::make('roles')
                        ->label('Roles')
                        ->options(fn () => Role::query()->pluck('name', 'name'))
                        ->columns(2)
                        ->helperText('Sobrescribe el rol base si se asignan.'),
                ]),

            Section::make('Permisos directos')
                ->collapsed()
                ->schema([
                    CheckboxList::make('permissions')
                        ->label('Permisos')
                        ->options(fn () => Permission::query()->pluck('name', 'name'))
                        ->columns(2),
                ]),
        ]);
    }
}
