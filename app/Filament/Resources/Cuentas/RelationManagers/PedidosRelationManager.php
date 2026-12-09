<?php

namespace App\Filament\Resources\Cuentas\RelationManagers;

use App\Filament\Resources\Pedidos\PedidoResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class PedidosRelationManager extends RelationManager
{
    protected static string $relationship = 'pedidos';

    protected static ?string $title = 'Pagos';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return PedidoResource::table($table);
    }
}
