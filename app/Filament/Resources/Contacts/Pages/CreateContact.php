<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Exceptions\SubscriptionRequiredException;
use App\Filament\Pages\Billing;
use App\Filament\Resources\Contacts\ContactResource;
use App\Services\Billing\BillingService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;

class CreateContact extends CreateRecord
{
    protected static string $resource = ContactResource::class;

    protected function beforeCreate(): void
    {
        $company = auth()->user()?->activeCompany();

        if (! $company) {
            return;
        }

        try {
            app(BillingService::class)->ensureCanAddContacts($company);
        } catch (SubscriptionRequiredException $e) {
            Notification::make()
                ->title('Contact limit reached')
                ->body($e->getMessage())
                ->danger()
                ->actions([Action::make('billing')->label('Go to Billing')->button()->url(Billing::getUrl())])
                ->send();

            throw new Halt;
        }
    }
}
