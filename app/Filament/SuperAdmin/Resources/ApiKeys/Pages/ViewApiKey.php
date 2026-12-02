<?php

namespace App\Filament\SuperAdmin\Resources\ApiKeys\Pages;

use App\Filament\SuperAdmin\Resources\ApiKeys\ApiKeyResource;
use Filament\Resources\Pages\ViewRecord;

class ViewApiKey extends ViewRecord
{
    protected static string $resource = ApiKeyResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(ApiKeyResource::class, 'viewHeaderActions') ? ApiKeyResource::viewHeaderActions() : [];
    }
}
