<?php

namespace App\Filament\Resources\Ai;

use App\Filament\Resources\AiPromptVersionResource;
use Filament\Resources\Pages\ManageRecords;

class ManageAiPromptVersions extends ManageRecords
{
    protected static string $resource = AiPromptVersionResource::class;
}
