<?php

namespace App\Filament\SuperAdmin\Resources\Campaigns\Pages;

use App\Filament\SuperAdmin\Resources\Campaigns\CampaignResource;
use Filament\Resources\Pages\ViewRecord;

class ViewCampaign extends ViewRecord
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(CampaignResource::class, 'viewHeaderActions') ? CampaignResource::viewHeaderActions() : [];
    }
}
