<?php

namespace App\Filament\Resources\Ai;

use App\Filament\Resources\RecommendationResource;
use Filament\Resources\Pages\ListRecords;

class ListRecommendations extends ListRecords
{
    protected static string $resource = RecommendationResource::class;
}
