<?php

namespace App\Filament\SuperAdmin\Resources\WhatsAppAccounts\Pages;

use App\Filament\SuperAdmin\Resources\WhatsAppAccounts\WhatsAppAccountResource;
use Filament\Resources\Pages\ViewRecord;

class ViewWhatsAppAccount extends ViewRecord
{
    protected static string $resource = WhatsAppAccountResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(WhatsAppAccountResource::class, 'viewHeaderActions') ? WhatsAppAccountResource::viewHeaderActions() : [];
    }
}
