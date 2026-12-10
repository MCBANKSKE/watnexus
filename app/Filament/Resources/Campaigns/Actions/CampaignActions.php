<?php

namespace App\Filament\Resources\Campaigns\Actions;

use App\Models\Campaign;
use App\Support\MetaBilling;
use App\Support\WhatsAppPricing;
use Illuminate\Support\HtmlString;
use App\Services\Campaign\SendCampaignService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use RuntimeException;

/**
 * Reusable campaign actions (table rows and view page header).
 */
class CampaignActions
{
    public static function send(): Action
    {
        return Action::make('sendNow')
            ->label('Send now')
            ->icon('heroicon-o-paper-airplane')
            ->color('success')
            ->visible(fn (Campaign $record) => $record->canBeSent())
            ->requiresConfirmation()
            ->modalHeading('Send this campaign now?')
            ->modalDescription(fn (Campaign $record) => self::sendDescription($record))
            ->action(function (Campaign $record) {
                try {
                    app(SendCampaignService::class)->handle($record);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Campaign not sent')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('Campaign is sending')
                    ->body('Messages are being queued. Delivery stats update automatically.')
                    ->success()
                    ->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelSchedule')
            ->label('Cancel schedule')
            ->icon('heroicon-o-x-mark')
            ->color('gray')
            ->visible(fn (Campaign $record) => $record->isScheduled())
            ->requiresConfirmation()
            ->action(function (Campaign $record) {
                $record->update(['status' => 'draft', 'scheduled_at' => null]);
                Notification::make()->title('Schedule cancelled — campaign is a draft again')->success()->send();
            });
    }

    public static function duplicate(): Action
    {
        return Action::make('duplicate')
            ->label('Duplicate')
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->action(function (Campaign $record) {
                $copy = $record->replicate([
                    'status', 'started_at', 'completed_at', 'scheduled_at', 'total_recipients',
                    'queued_count', 'sent_count', 'delivered_count', 'read_count', 'failed_count',
                ]);
                $copy->name = $record->name.' (copy)';
                $copy->status = 'draft';
                $copy->created_by = auth()->id();
                $copy->save();
                $copy->contactLists()->sync($record->contactLists()->pluck('contact_lists.id'));

                Notification::make()->title('Campaign duplicated')->success()->send();
            });
    }

    /** Confirmation text with Meta's estimated charges for this send. */
    public static function sendDescription(Campaign $record): HtmlString
    {
        $estimate = WhatsAppPricing::estimateAudience(
            $record->messageTemplate()->withoutGlobalScopes()->first(),
            $record->contactLists()->pluck('contact_lists.id')->all(),
            $record->contacts()->pluck('contacts.id')->all(),
        );

        $html = 'Every recipient will receive the template message. This cannot be undone.';

        if ($summary = WhatsAppPricing::summary($estimate)) {
            $html .= '<br><br><strong>Estimated cost:</strong> '.e($summary);
        }

        if (! MetaBilling::paymentMethodLikelyAdded()) {
            $html .= '<br><br><strong>Check that a payment method is added in Meta billing</strong>, or these messages will fail.';
        }

        return new HtmlString($html);
    }
}
