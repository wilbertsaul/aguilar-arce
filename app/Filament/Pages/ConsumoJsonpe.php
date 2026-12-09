<?php

namespace App\Filament\Pages;

use App\Services\Creditos\CapacidadJsonpe;
use App\Services\Creditos\JsonpeLedger;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class ConsumoJsonpe extends Page
{
    protected string $view = 'filament.pages.consumo-jsonpe';

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'json.pe';

    protected static ?string $navigationLabel = 'Presupuesto json.pe';

    protected static ?int $navigationSort = 4;

    public function getResumen(): array
    {
        return app(JsonpeLedger::class)->resumenMes();
    }

    public function getCapacidad(): array
    {
        return app(CapacidadJsonpe::class)->resumen();
    }

    public function getTotalConsumido(): int
    {
        return app(JsonpeLedger::class)->totalConsumidoMes();
    }
}
