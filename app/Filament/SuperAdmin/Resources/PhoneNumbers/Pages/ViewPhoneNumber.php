<?php

namespace App\Filament\SuperAdmin\Resources\PhoneNumbers\Pages;

use App\Filament\SuperAdmin\Resources\PhoneNumbers\PhoneNumberResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPhoneNumber extends ViewRecord
{
    protected static string $resource = PhoneNumberResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(PhoneNumberResource::class, 'viewHeaderActions') ? PhoneNumberResource::viewHeaderActions() : [];
    }
}
