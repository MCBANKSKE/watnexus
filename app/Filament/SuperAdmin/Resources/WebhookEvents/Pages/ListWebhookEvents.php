<?php

namespace App\Filament\SuperAdmin\Resources\WebhookEvents\Pages;

use App\Filament\SuperAdmin\Resources\WebhookEvents\WebhookEventResource;
use Filament\Resources\Pages\ListRecords;

class ListWebhookEvents extends ListRecords
{
    protected static string $resource = WebhookEventResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
