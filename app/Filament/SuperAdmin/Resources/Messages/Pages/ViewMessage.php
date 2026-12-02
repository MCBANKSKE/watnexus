<?php

namespace App\Filament\SuperAdmin\Resources\Messages\Pages;

use App\Filament\SuperAdmin\Resources\Messages\MessageResource;
use Filament\Resources\Pages\ViewRecord;

class ViewMessage extends ViewRecord
{
    protected static string $resource = MessageResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(MessageResource::class, 'viewHeaderActions') ? MessageResource::viewHeaderActions() : [];
    }
}
