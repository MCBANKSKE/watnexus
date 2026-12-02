<?php

namespace App\Filament\SuperAdmin\Resources\Users\Pages;

use App\Filament\SuperAdmin\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function afterSave(): void
    {
        $verified = (bool) ($this->data['email_verified'] ?? false);

        if ($verified !== ($this->record->email_verified_at !== null)) {
            $this->record->forceFill(['email_verified_at' => $verified ? now() : null])->save();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
