<?php

namespace App\Filament\SuperAdmin\Resources\OtpVerifications\Pages;

use App\Filament\SuperAdmin\Resources\OtpVerifications\OtpVerificationResource;
use Filament\Resources\Pages\ViewRecord;

class ViewOtpVerification extends ViewRecord
{
    protected static string $resource = OtpVerificationResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(OtpVerificationResource::class, 'viewHeaderActions') ? OtpVerificationResource::viewHeaderActions() : [];
    }
}
