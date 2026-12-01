<?php

namespace App\Filament\Resources\Campaigns\Pages;

use App\Filament\Resources\Campaigns\Actions\CampaignActions;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Models\Campaign;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCampaign extends ViewRecord
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CampaignActions::send(),
            CampaignActions::cancel(),
            CampaignActions::duplicate(),
            EditAction::make()->visible(fn (Campaign $record) => $record->canBeSent()),
        ];
    }
}
