<?php

namespace App\Filament\SuperAdmin\Resources\PhoneNumbers\Pages;

use App\Filament\SuperAdmin\Resources\PhoneNumbers\PhoneNumberResource;
use Filament\Resources\Pages\ListRecords;

class ListPhoneNumbers extends ListRecords
{
    protected static string $resource = PhoneNumberResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
