<?php

namespace App\Filament\Resources\ProviderSettingResource\Pages;

use App\Filament\Resources\ProviderSettingResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProviderSetting extends CreateRecord
{
    protected static string $resource = ProviderSettingResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ProviderSettingResource::applyCredentialInput($data, null);
    }
}
