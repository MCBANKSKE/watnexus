<?php

namespace App\Filament\SuperAdmin\Support;

use App\Jobs\ProcessWebhookEventJob;
use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Company;
use App\Models\Message;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Account\AccountDeletionService;
use App\Services\Admin\ImpersonationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Operational actions reused across super admin resources.
 */
class AdminActions
{
    public static function suspendCompany(): Action
    {
        return Action::make('suspend')
            ->label('Suspend')
            ->icon('heroicon-o-pause-circle')
            ->color('danger')
            ->visible(fn (Company $record) => $record->status !== 'suspended')
            ->requiresConfirmation()
            ->modalDescription('The company loses access to the dashboard and API, and campaigns cannot be sent. No data is deleted.')
            ->schema([
                Textarea::make('reason')->label('Reason (internal)')->rows(2),
            ])
            ->action(function (Company $record, array $data) {
                $record->update([
                    'status' => 'suspended',
                    'metadata' => array_merge($record->metadata ?? [], [
                        'suspended_at' => now()->toIso8601String(),
                        'suspended_by' => auth()->id(),
                        'suspension_reason' => $data['reason'] ?? null,
                    ]),
                ]);
                Log::notice('Company suspended', ['company' => $record->id, 'by' => auth()->id()]);
                Notification::make()->title("{$record->name} suspended")->success()->send();
            });
    }

    public static function activateCompany(): Action
    {
        return Action::make('activate')
            ->label('Activate')
            ->icon('heroicon-o-play-circle')
            ->color('success')
            ->visible(fn (Company $record) => $record->status !== 'active')
            ->requiresConfirmation()
            ->action(function (Company $record) {
                $record->update(['status' => 'active']);
                Notification::make()->title("{$record->name} is active")->success()->send();
            });
    }

    public static function deleteCompany(): Action
    {
        return Action::make('deleteCompany')
            ->label('Delete permanently')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Delete this company and all of its data?')
            ->modalDescription('Removes WhatsApp connections, numbers, contacts, templates, campaigns, messages, API keys and logs. User logins are kept but lose access to the company. This cannot be undone.')
            ->schema([
                TextInput::make('confirm_name')
                    ->label('Type the company name to confirm')
                    ->required()
                    ->rule(fn (Company $record) => function ($attribute, $value, $fail) use ($record) {
                        if (trim((string) $value) !== $record->name) {
                            $fail('The name does not match.');
                        }
                    }),
            ])
            ->action(function (Company $record, $livewire) {
                $name = $record->name;
                app(AccountDeletionService::class)->deleteCompany($record);
                Log::warning('Company deleted by super admin', ['company' => $name, 'by' => auth()->id()]);
                Notification::make()->title("{$name} deleted")->success()->send();
                $livewire->redirect(\App\Filament\SuperAdmin\Resources\Companies\CompanyResource::getUrl('index'));
            });
    }

    public static function loginAsCompanyOwner(): Action
    {
        return Action::make('loginAsOwner')
            ->label('Log in as owner')
            ->icon('heroicon-o-arrow-right-end-on-rectangle')
            ->color('gray')
            ->visible(fn (Company $record) => $record->users()->exists())
            ->requiresConfirmation()
            ->modalDescription('You will see the dashboard exactly as the company owner does. A banner lets you return to the super admin panel.')
            ->action(function (Company $record) {
                $owner = $record->users()->wherePivot('role', 'admin')->first() ?? $record->users()->first();

                return static::impersonate($owner);
            });
    }

    public static function loginAsUser(): Action
    {
        return Action::make('loginAs')
            ->label('Log in as')
            ->icon('heroicon-o-arrow-right-end-on-rectangle')
            ->color('gray')
            ->visible(fn (User $record) => ! $record->isSuperAdmin() && $record->companies()->exists())
            ->requiresConfirmation()
            ->modalDescription('You will see the dashboard exactly as this user does. A banner lets you return to the super admin panel.')
            ->action(fn (User $record) => static::impersonate($record));
    }

    protected static function impersonate(?User $user)
    {
        if (! $user) {
            Notification::make()->title('This company has no users')->warning()->send();

            return null;
        }

        try {
            app(ImpersonationService::class)->start(auth()->user(), $user);
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return null;
        }

        return redirect('/admin');
    }

    public static function retryMessage(): Action
    {
        return Action::make('retry')
            ->label('Retry')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (Message $record) => $record->isOutbound() && $record->status === 'failed')
            ->requiresConfirmation()
            ->modalDescription('Queue this message for delivery again. Only retry after fixing the cause (e.g. template variables, phone number, payment method).')
            ->action(function (Message $record) {
                $number = $record->whatsappPhoneNumber()->withoutGlobalScopes()->first();

                if (! $number || $number->status !== 'connected') {
                    Notification::make()->title('The sending number is not connected')->danger()->send();

                    return;
                }

                $record->update(['status' => 'queued', 'error_code' => null, 'error_message' => null, 'failed_at' => null, 'queued_at' => now()]);
                SendWhatsAppMessageJob::dispatch($record, $number);
                Notification::make()->title('Message queued again')->success()->send();
            });
    }

    public static function reprocessWebhook(): Action
    {
        return Action::make('reprocess')
            ->label('Reprocess')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (WebhookEvent $record) => $record->status !== 'processed')
            ->action(function (WebhookEvent $record) {
                $record->update(['status' => 'received', 'error_message' => null, 'failed_at' => null]);
                ProcessWebhookEventJob::dispatch($record);
                Notification::make()->title('Event queued for processing')->success()->send();
            });
    }
}
