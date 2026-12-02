<?php

namespace App\Filament\SuperAdmin\Resources\WhatsAppAccounts\Pages;

use App\Filament\SuperAdmin\Resources\WhatsAppAccounts\WhatsAppAccountResource;
use Filament\Resources\Pages\ListRecords;

class ListWhatsAppAccounts extends ListRecords
{
    protected static string $resource = WhatsAppAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
