<?php

namespace App\Filament\SuperAdmin\Resources\ApiKeys\Pages;

use App\Filament\SuperAdmin\Resources\ApiKeys\ApiKeyResource;
use Filament\Resources\Pages\ListRecords;

class ListApiKeys extends ListRecords
{
    protected static string $resource = ApiKeyResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
