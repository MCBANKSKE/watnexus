<?php

namespace App\Filament\SuperAdmin\Resources\Messages\Pages;

use App\Filament\SuperAdmin\Resources\Messages\MessageResource;
use Filament\Resources\Pages\ListRecords;

class ListMessages extends ListRecords
{
    protected static string $resource = MessageResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
