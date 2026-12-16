<?php

namespace App\Filament\Resources\ApiBudgetResource\Pages;

use App\Filament\Resources\ApiBudgetResource;
use App\Filament\Support\CostControlActions;
use Filament\Resources\Pages\ListRecords;

class ListApiBudgets extends ListRecords
{
    protected static string $resource = ApiBudgetResource::class;

    protected function getHeaderActions(): array
    {
        return CostControlActions::make();
    }
}
