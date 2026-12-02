<?php

namespace App\Filament\SuperAdmin\Resources\ApiRequestLogs\Pages;

use App\Filament\SuperAdmin\Resources\ApiRequestLogs\ApiRequestLogResource;
use Filament\Resources\Pages\ViewRecord;

class ViewApiRequestLog extends ViewRecord
{
    protected static string $resource = ApiRequestLogResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(ApiRequestLogResource::class, 'viewHeaderActions') ? ApiRequestLogResource::viewHeaderActions() : [];
    }
}
