<?php

namespace App\Filament\Resources\Planes\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Paquete')
                ->columns(2)
                ->schema([
                    TextInput::make('nombre')
                        ->label('Nombre')
                        ->required()
                        ->maxLength(60),
                    TextInput::make('slug')
                        ->label('Slug')
                        ->required()
                        ->maxLength(60)
                        ->unique(ignoreRecord: true),
                    Select::make('tipo')
                        ->label('Tipo de plan')
                        ->options(['descargas' => 'Descargas SUNAT (/paquetes)', 'facturacion' => 'Facturación electrónica (/planes)'])
                        ->required()
                        ->default('descargas')
                        ->live(),
                    Select::make('periodicidad')
                        ->label('Periodicidad')
                        ->options(['mensual' => 'Mensual', 'anual' => 'Anual'])
                        ->required()
                        ->default('mensual'),
                    TextInput::make('consultas')
                        ->label('Consultas incluidas')
                        ->numeric()
                        ->required()
                        ->default(0)
                        ->minValue(fn (Get $get) => $get('tipo') === 'facturacion' ? 0 : 1)
                        ->visible(fn (Get $get) => $get('tipo') !== 'facturacion'),
                    TextInput::make('precio')
                        ->label('Precio (S/)')
                        ->numeric()
                        ->required()
                        ->prefix('S/'),
                    TextInput::make('orden')
                        ->label('Orden')
                        ->numeric()
                        ->default(0),
                    Toggle::make('destacado')
                        ->label('Destacado')
                        ->default(false),
                    Toggle::make('activo')
                        ->label('Activo')
                        ->default(true),
                    Textarea::make('beneficios')
                        ->label('Beneficios (uno por línea)')
                        ->rows(6)
                        ->columnSpanFull()
                        ->helperText('Se guardan como lista. Ej: Descarga individual, Soporte WhatsApp.')
                        ->formatStateUsing(fn ($state) => is_array($state) ? implode("\n", $state) : $state)
                        ->dehydrateStateUsing(fn ($state) => $state ? array_values(array_filter(array_map('trim', explode("\n", $state)))) : []),
                ]),
            Section::make('Límites y cupos mensuales (facturación)')
                ->description('Los planes anuales renuevan estos cupos cada mes. Un cambio no afecta lo ya usado en el mes.')
                ->columns(3)
                ->visible(fn (Get $get) => $get('tipo') === 'facturacion')
                ->schema([
                    TextInput::make('max_empresas')->label('Empresas (RUC)')->numeric()->minValue(0)->default(0),
                    TextInput::make('max_usuarios')->label('Administradores de empresa')->helperText('No cuenta a quien compró la cuenta.')->numeric()->minValue(0)->default(0),
                    TextInput::make('max_operadores')->label('Operadores')->helperText('Vacío: igual que los administradores.')->numeric()->minValue(0),
                    TextInput::make('cupo_comprobantes')->label('Comprobantes / mes')->numeric()->minValue(0)->default(0),
                    TextInput::make('cupo_consultas_doc')->label('Consultas DNI/RUC / mes')->numeric()->minValue(0)->default(0),
                    TextInput::make('cupo_compras')->label('Descargas de compras / mes')->numeric()->minValue(0)->default(0),
                    TextInput::make('soporte')->label('Soporte')->maxLength(40),
                    Toggle::make('permite_lote')->label('Descarga por lote'),
                    Toggle::make('permite_whatsapp')->label('Envío por WhatsApp'),
                    Toggle::make('permite_pos')->label('Punto de venta (POS)'),
                ]),
        ]);
    }
}
