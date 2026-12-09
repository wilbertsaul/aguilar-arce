<?php

namespace App\Filament\Resources\Cuentas\RelationManagers;

use App\Filament\Resources\Empresas\EmpresaResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class EmpresasRelationManager extends RelationManager
{
    protected static string $relationship = 'empresas';

    protected static ?string $title = 'Empresas';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return EmpresaResource::table($table)->recordUrl(null);
    }
}
