<?php

namespace App\Filament\Resources\ProviderSettingResource\Pages;

use App\Filament\Resources\ProviderSettingResource;
use Filament\Resources\Pages\EditRecord;

class EditProviderSetting extends EditRecord
{
    protected static string $resource = ProviderSettingResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ProviderSettingResource::applyCredentialInput($data, $this->record);
    }
}
