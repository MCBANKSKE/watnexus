<?php

namespace App\Filament\SuperAdmin\Resources\WebhookEvents\Pages;

use App\Filament\SuperAdmin\Resources\WebhookEvents\WebhookEventResource;
use Filament\Resources\Pages\ViewRecord;

class ViewWebhookEvent extends ViewRecord
{
    protected static string $resource = WebhookEventResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(WebhookEventResource::class, 'viewHeaderActions') ? WebhookEventResource::viewHeaderActions() : [];
    }
}
