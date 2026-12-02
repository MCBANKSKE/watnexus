<?php

namespace App\Filament\SuperAdmin\Resources\OtpVerifications\Pages;

use App\Filament\SuperAdmin\Resources\OtpVerifications\OtpVerificationResource;
use Filament\Resources\Pages\ListRecords;

class ListOtpVerifications extends ListRecords
{
    protected static string $resource = OtpVerificationResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
