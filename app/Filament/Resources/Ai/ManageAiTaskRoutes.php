<?php

namespace App\Filament\Resources\Ai;

use App\Filament\Resources\AiTaskRouteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAiTaskRoutes extends ManageRecords
{
    protected static string $resource = AiTaskRouteResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
