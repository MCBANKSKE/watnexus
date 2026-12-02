<?php

namespace App\Filament\Resources\WhatsAppAccounts\RelationManagers;

use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Authentication\PhoneNumberOnboardingService;
use App\Services\WhatsApp\Authentication\SyncWhatsAppPhoneNumbersService;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use RuntimeException;

/**
 * Manage the phone numbers of a WhatsApp Business Account:
 * add a new number, verify it by SMS/voice, register it on the
 * Cloud API and choose the company's default sender.
 */
class PhoneNumbersRelationManager extends RelationManager
{
    protected static string $relationship = 'phoneNumbers';

    protected static ?string $title = 'Phone numbers';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('phone_number')
                    ->label('Number')
                    ->icon('heroicon-o-phone')
                    ->copyable(),

                TextColumn::make('display_name')
                    ->label('Display name')
                    ->description(fn (WhatsAppPhoneNumber $record) => $record->name_status ? 'Name: '.str($record->name_status)->replace('_', ' ')->lower() : null)
                    ->placeholder('-'),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'connected' => 'success',
                        'pending' => 'warning',
                        default => 'danger',
                    }),

                IconColumn::make('is_default')
                    ->label('Default sender')
                    ->boolean(),

                TextColumn::make('quality_rating')
                    ->label('Quality')
                    ->badge()
                    ->color(fn (?string $state) => match (strtolower((string) $state)) {
                        'green' => 'success',
                        'yellow', 'orange' => 'warning',
                        'red' => 'danger',
                        default => 'gray',
                    })
                    ->placeholder('-'),

                TextColumn::make('messaging_limit')
                    ->label('Messaging tier')
                    ->placeholder('-'),

                TextColumn::make('phone_number_id')
                    ->label('Phone number ID')
                    ->fontFamily('mono')
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([
                Action::make('addNumber')
                    ->label('Add phone number')
                    ->icon('heroicon-o-plus')
                    ->modalDescription('The number must be able to receive an SMS or voice call and must not be registered on another WhatsApp account (delete it from WhatsApp / WhatsApp Business app first).')
                    ->schema([
                        TextInput::make('country_code')
                            ->label('Country code')
                            ->prefix('+')
                            ->placeholder('254')
                            ->required()
                            ->regex('/^\d{1,4}$/'),
                        TextInput::make('phone_number')
                            ->label('Phone number (without country code)')
                            ->placeholder('712345678')
                            ->tel()
                            ->required(),
                        TextInput::make('verified_name')
                            ->label('Display name')
                            ->helperText('Shown to customers. Must follow Meta\'s display name guidelines and match your business.')
                            ->required()
                            ->maxLength(100),
                        Radio::make('code_method')
                            ->label('Send verification code by')
                            ->options(['SMS' => 'SMS', 'VOICE' => 'Voice call'])
                            ->default('SMS')
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $service = app(PhoneNumberOnboardingService::class);

                        try {
                            $number = $service->add(
                                $this->getOwnerRecord(),
                                $data['country_code'],
                                $data['phone_number'],
                                $data['verified_name']
                            );
                            $service->requestCode($number, $data['code_method']);
                        } catch (RuntimeException $e) {
                            Notification::make()->title('Could not add the number')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title('Verification code sent')
                            ->body('Enter the code you received using the "Verify" action on the new number.')
                            ->success()
                            ->send();
                    }),

                Action::make('sync')
                    ->label('Sync from Meta')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->action(function () {
                        try {
                            $numbers = app(SyncWhatsAppPhoneNumbersService::class)->handle($this->getOwnerRecord());
                            Notification::make()->title(count($numbers).' phone number(s) synced')->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title('Sync failed')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('resendCode')
                    ->label('Send code')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color('gray')
                    ->visible(fn (WhatsAppPhoneNumber $record) => $record->status !== 'connected'
                        && strtoupper((string) $record->code_verification_status) !== 'VERIFIED')
                    ->schema([
                        Radio::make('code_method')
                            ->options(['SMS' => 'SMS', 'VOICE' => 'Voice call'])
                            ->default('SMS')
                            ->required(),
                    ])
                    ->action(function (WhatsAppPhoneNumber $record, array $data) {
                        try {
                            app(PhoneNumberOnboardingService::class)->requestCode($record, $data['code_method']);
                            Notification::make()->title('Verification code sent')->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title('Could not send code')->body($e->getMessage())->danger()->send();
                        }
                    }),

                Action::make('verify')
                    ->label('Verify & activate')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (WhatsAppPhoneNumber $record) => $record->status !== 'connected')
                    ->schema(fn (WhatsAppPhoneNumber $record) => array_filter([
                        strtoupper((string) $record->code_verification_status) === 'VERIFIED'
                            ? null
                            : TextInput::make('code')
                                ->label('Verification code')
                                ->required()
                                ->maxLength(10),
                        TextInput::make('pin')
                            ->label('Two-step verification PIN')
                            ->helperText('6 digits. Leave empty to generate one. If the number already has two-step verification enabled, enter that PIN.')
                            ->password()
                            ->revealable()
                            ->regex('/^\d{6}$/'),
                    ]))
                    ->action(function (WhatsAppPhoneNumber $record, array $data) {
                        $service = app(PhoneNumberOnboardingService::class);

                        try {
                            if (! empty($data['code'])) {
                                $service->verifyCode($record, $data['code']);
                            }
                            $service->register($record, $data['pin'] ?? null);
                            app(SyncWhatsAppPhoneNumbersService::class)->handle($this->getOwnerRecord());
                        } catch (RuntimeException $e) {
                            Notification::make()->title('Activation failed')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title('Number is live')
                            ->body('This number can now send WhatsApp messages.')
                            ->success()
                            ->send();
                    }),

                Action::make('makeDefault')
                    ->label('Make default')
                    ->icon('heroicon-o-star')
                    ->color('warning')
                    ->visible(fn (WhatsAppPhoneNumber $record) => $record->status === 'connected' && ! $record->is_default)
                    ->action(function (WhatsAppPhoneNumber $record) {
                        WhatsAppPhoneNumber::query()
                            ->where('company_id', $record->company_id)
                            ->update(['is_default' => false]);
                        $record->update(['is_default' => true]);

                        Notification::make()->title('Default sender updated')->success()->send();
                    }),

                Action::make('deregister')
                    ->label('Deregister')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('The number will stop sending and receiving messages through this platform.')
                    ->visible(fn (WhatsAppPhoneNumber $record) => $record->status === 'connected')
                    ->action(function (WhatsAppPhoneNumber $record) {
                        try {
                            app(PhoneNumberOnboardingService::class)->deregister($record);
                            Notification::make()->title('Number deregistered')->warning()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title('Could not deregister')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }
}
