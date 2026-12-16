<?php

namespace App\Filament\Resources\ScanResource\Pages;

use App\Filament\Resources\ScanResource;
use Filament\Resources\Pages\ViewRecord;

class ViewScan extends ViewRecord
{
    protected static string $resource = ScanResource::class;

    protected function getHeaderActions(): array
    {
        return [ScanResource::cancelAction(), ScanResource::retryAction()];
    }
}
