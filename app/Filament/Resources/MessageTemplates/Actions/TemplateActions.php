<?php

namespace App\Filament\Resources\MessageTemplates\Actions;

use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\Templates\SubmitTemplateService;
use App\Services\WhatsApp\Templates\SyncTemplatesService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use RuntimeException;

class TemplateActions
{
    public static function submit(): Action
    {
        return Action::make('submitToMeta')
            ->label('Submit to Meta')
            ->icon('heroicon-o-paper-airplane')
            ->color('primary')
            ->visible(fn (MessageTemplate $record) => in_array($record->status, ['draft', 'rejected'], true))
            ->requiresConfirmation()
            ->modalDescription('Meta usually reviews templates within minutes. You can send it once it is approved.')
            ->action(function (MessageTemplate $record) {
                try {
                    app(SubmitTemplateService::class)->handle($record);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Submission failed')->body($e->getMessage())->danger()->persistent()->send();

                    return;
                }

                Notification::make()->title('Template submitted for review')->success()->send();
            });
    }

    public static function sync(): Action
    {
        return Action::make('syncFromMeta')
            ->label('Sync from Meta')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->action(function () {
                $accounts = WhatsAppAccount::query()->where('status', 'connected')->get();

                if ($accounts->isEmpty()) {
                    Notification::make()->title('Connect WhatsApp first')->warning()->send();

                    return;
                }

                $count = 0;

                try {
                    foreach ($accounts as $account) {
                        $count += count(app(SyncTemplatesService::class)->handle($account));
                    }
                } catch (RuntimeException $e) {
                    Notification::make()->title('Sync failed')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title("{$count} template(s) synced from Meta")->success()->send();
            });
    }
}
