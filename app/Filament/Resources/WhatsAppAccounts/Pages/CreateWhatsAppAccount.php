<?php

namespace App\Filament\Resources\WhatsAppAccounts\Pages;

use App\Filament\Resources\WhatsAppAccounts\WhatsAppAccountResource;
use App\Services\WhatsApp\Authentication\EmbeddedSignupService;
use App\Services\WhatsApp\Authentication\SyncWhatsAppPhoneNumbersService;
use App\Services\WhatsApp\Authentication\TestWhatsAppConnectionService;
use App\Models\Company;
use App\Models\WhatsAppAccount;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use RuntimeException;

class CreateWhatsAppAccount extends CreateRecord
{
    protected static string $resource = WhatsAppAccountResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * The company is derived from the authenticated membership, never from
     * browser-supplied form input. This prevents a cross-company connection.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $company = auth()->user()?->companies()->wherePivot('is_active', true)->first();

        if (! $company instanceof Company) {
            throw new RuntimeException('An active company is required before connecting WhatsApp.');
        }

        $data['company_id'] = $company->id;
        $data['connection_method'] = WhatsAppAccount::METHOD_MANUAL;
        $data['status'] = 'pending';

        return $data;
    }

    protected function afterCreate(): void
    {
        $account = $this->record;

        try {
            if (! app(TestWhatsAppConnectionService::class)->handle($account)) {
                Notification::make()
                    ->title('Connection check failed')
                    ->body('Meta rejected the request. The account remains pending; verify the WABA ID and system-user token.')
                    ->warning()
                    ->send();

                return;
            }

            $account->update(['status' => 'connected']);

            $warning = null;

            try {
                // Deliver status updates and inbound messages to this platform.
                app(EmbeddedSignupService::class)->subscribeApp($account);
            } catch (RuntimeException $e) {
                $warning = ' Webhook subscription failed: '.$e->getMessage();
            }

            $numbers = app(SyncWhatsAppPhoneNumbersService::class)->handle($account);

            Notification::make()
                ->title('WhatsApp connected')
                ->body(count($numbers).' phone number(s) synced from Meta.'.$warning)
                ->status($warning ? 'warning' : 'success')
                ->send();
        } catch (RuntimeException $e) {
            Notification::make()
                ->title('Connection check could not run')
                ->body($e->getMessage())
                ->warning()
                ->send();
        }
    }
}
