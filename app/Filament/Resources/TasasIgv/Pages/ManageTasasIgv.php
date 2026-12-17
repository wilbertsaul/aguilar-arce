<?php

namespace App\Filament\Resources\TasasIgv\Pages;

use App\Filament\Resources\TasasIgv\TasaIgvResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTasasIgv extends ManageRecords
{
    protected static string $resource = TasaIgvResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
