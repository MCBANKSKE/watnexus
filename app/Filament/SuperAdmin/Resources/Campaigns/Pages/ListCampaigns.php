<?php

namespace App\Filament\SuperAdmin\Resources\Campaigns\Pages;

use App\Filament\SuperAdmin\Resources\Campaigns\CampaignResource;
use Filament\Resources\Pages\ListRecords;

class ListCampaigns extends ListRecords
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
