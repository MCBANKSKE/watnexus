<?php

namespace App\Filament\Resources\WhatsAppPhoneNumbers\Tables;

use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Coexistence\CoexistenceSyncService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use RuntimeException;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WhatsAppPhoneNumbersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('phone_number')
                    ->label('Number')
                    ->icon('heroicon-o-phone')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('display_name')
                    ->label('Verified name')
                    ->searchable()
                    ->placeholder('-'),

                TextColumn::make('status')
                    ->badge()
                    ->colors([
                        'success' => 'connected',
                        'danger' => ['disconnected', 'suspended'],
                        'warning' => 'pending',
                    ])
                    ->sortable(),

                TextColumn::make('plan_status')
                    ->label('Plan')
                    ->badge()
                    ->state(function (WhatsAppPhoneNumber $record): ?string {
                        if ($record->status !== 'connected' || ! ($company = auth()->user()?->activeCompany())) {
                            return null;
                        }

                        return in_array($record->id, app(\App\Services\Billing\BillingService::class)->includedNumberIds($company), true) ? 'Included' : 'Paused';
                    })
                    ->color(fn (?string $state) => $state === 'Paused' ? 'danger' : 'success')
                    ->tooltip(fn (?string $state) => $state === 'Paused' ? 'Your plan includes fewer numbers. Upgrade or choose numbers under Billing.' : null)
                    ->placeholder('-'),

                TextColumn::make('quality_rating')
                    ->label('Quality')
                    ->badge()
                    ->colors([
                        'success' => 'green',
                        'warning' => ['yellow', 'orange'],
                        'danger' => 'red',
                    ])
                    ->placeholder('-'),

                TextColumn::make('messaging_limit')
                    ->label('Tier')
                    ->placeholder('-'),

                TextColumn::make('whatsappAccount.name')
                    ->label('Account')
                    ->searchable(),

                TextColumn::make('conversations_count')
                    ->label('Chats')
                    ->numeric(),

                TextColumn::make('app_sync')
                    ->label('WhatsApp app import')
                    ->badge()
                    ->state(fn (WhatsAppPhoneNumber $record) => self::syncLabel($record))
                    ->color(fn (?string $state) => match (true) {
                        $state === null => 'gray',
                        str_starts_with($state, 'Imported') => 'success',
                        str_starts_with($state, 'Importing'), str_starts_with($state, 'Waiting') => 'info',
                        default => 'warning',
                    })
                    ->tooltip(fn (WhatsAppPhoneNumber $record) => CoexistenceSyncService::state($record)['history']['error'] ?? null)
                    ->placeholder('-'),
            ])
            ->recordActions([
                Action::make('chatLink')
                    ->label('Chat link & QR')
                    ->icon('heroicon-o-qr-code')
                    ->color('gray')
                    ->modalHeading(fn (WhatsAppPhoneNumber $record) => 'Let customers message '.$record->phone_number)
                    ->modalDescription('When a customer messages you first, you can reply freely for 24 hours — no template needed. Share this link or QR code on receipts, your shop counter, flyers, your website and social media.')
                    ->modalContent(fn (WhatsAppPhoneNumber $record) => view('filament.admin.chat-link', [
                        'number' => $record,
                        'company' => auth()->user()?->activeCompany()?->name,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                ViewAction::make(),
                Action::make('importFromApp')
                    ->label('Import from WhatsApp app')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn (WhatsAppPhoneNumber $record) => CoexistenceSyncService::isCoexistence($record))
                    ->modalHeading('Import chats and contacts from the WhatsApp Business app')
                    ->modalDescription(fn (WhatsAppPhoneNumber $record) => self::importDescription($record))
                    ->modalSubmitActionLabel('Request import')
                    ->action(function (WhatsAppPhoneNumber $record) {
                        $errors = [];
                        foreach (array_keys(CoexistenceSyncService::TYPES) as $type) {
                            try {
                                app(CoexistenceSyncService::class)->request($record, $type);
                            } catch (RuntimeException $e) {
                                $errors[] = $e->getMessage();
                            }
                        }

                        $errors
                            ? Notification::make()->title('WhatsApp did not accept the import')
                                ->body(implode(' ', $errors).' Meta only allows this within 24 hours of connecting. To try again, disconnect the number in the WhatsApp Business app (Settings → Account → Business Platform) and connect it again with the QR option.')
                                ->danger()->persistent()->send()
                            : Notification::make()->title('Import requested')
                                ->body('Open the WhatsApp Business app on the phone and approve sharing chat history if asked. Chats and contacts appear here over the next minutes (large histories can take a few hours).')
                                ->success()->persistent()->send();
                    }),
            ]);
    }

    protected static function syncLabel(WhatsAppPhoneNumber $record): ?string
    {
        if (! CoexistenceSyncService::isCoexistence($record)) {
            return null;
        }

        $state = CoexistenceSyncService::state($record);
        $history = $state['history'] ?? [];

        return match ($history['status'] ?? null) {
            'completed' => 'Imported '.number_format((int) ($history['messages'] ?? 0)).' messages',
            'importing' => 'Importing… '.(int) ($history['progress'] ?? 0).'%',
            'requested' => 'Waiting for the phone',
            'declined' => 'History not shared',
            'failed' => 'Import failed',
            default => 'Not imported',
        };
    }

    protected static function importDescription(WhatsAppPhoneNumber $record): string
    {
        $ends = CoexistenceSyncService::windowEndsAt($record);
        $state = CoexistenceSyncService::state($record);

        $lines = [
            'WatNexus asks WhatsApp for this number\'s contacts and up to 6 months of chats. The phone owner approves sharing the chat history in the WhatsApp Business app.',
            'Messages you send from the phone app also show up here automatically.',
        ];

        if ($ends) {
            $lines[] = $ends->isFuture()
                ? 'You can request this until '.$ends->format('j M Y H:i').'.'
                : 'Meta only allows this within 24 hours of connecting, and that time has passed. To import, disconnect the number in the WhatsApp Business app and connect it again with the QR option.';
        } else {
            $lines[] = 'Meta only allows this within 24 hours of connecting. If it\'s been longer, the request will be refused.';
        }

        if ($contacts = $state['contacts']['contacts'] ?? null) {
            $lines[] = number_format($contacts).' contacts imported so far.';
        }

        return implode(' ', $lines);
    }
}
