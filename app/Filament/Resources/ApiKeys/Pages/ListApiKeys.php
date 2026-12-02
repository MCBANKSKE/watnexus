<?php

namespace App\Filament\Resources\ApiKeys\Pages;

use App\Filament\Resources\ApiKeys\ApiKeyResource;
use App\Services\ApiKey\ApiKeyService;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;

class ListApiKeys extends ListRecords
{
    protected static string $resource = ApiKeyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('webhookSettings')
                ->label('Webhook settings')
                ->icon('heroicon-o-bolt')
                ->color('gray')
                ->modalDescription('We POST message status updates (sent, delivered, read, failed) and incoming customer messages to this URL. Each request is signed with the X-WatNexus-Signature header (HMAC-SHA256 of the body using your secret).')
                ->fillForm(fn () => [
                    'url' => auth()->user()->activeCompany()?->settings['webhook']['url'] ?? null,
                    'secret' => auth()->user()->activeCompany()?->settings['webhook']['secret'] ?? null,
                ])
                ->schema([
                    TextInput::make('url')->label('Webhook URL')->url()->placeholder('https://example.com/whatsapp/webhook'),
                    TextInput::make('secret')
                        ->label('Signing secret')
                        ->default(fn () => Str::random(40))
                        ->helperText('Keep this secret; use it to verify the signature.')
                        ->required(fn (Get $get) => filled($get('url'))),
                ])
                ->action(function (array $data) {
                    $company = auth()->user()->activeCompany();
                    $settings = $company->settings ?? [];
                    $settings['webhook'] = array_filter([
                        'url' => $data['url'] ?? null,
                        'secret' => $data['secret'] ?? null,
                    ]);
                    $company->update(['settings' => $settings]);

                    Notification::make()->title('Webhook settings saved')->success()->send();
                }),

            Action::make('generate')
                ->label('Create API key')
                ->icon('heroicon-o-plus')
                ->schema([
                    TextInput::make('name')
                        ->label('Key name')
                        ->placeholder('e.g. Production website')
                        ->required()
                        ->maxLength(255),
                    Toggle::make('full_access')
                        ->label('Full access')
                        ->default(true)
                        ->live(),
                    CheckboxList::make('permissions')
                        ->options(ApiKeyService::PERMISSION_LABELS)
                        ->columns(2)
                        ->hidden(fn (Get $get) => $get('full_access'))
                        ->required(fn (Get $get) => ! $get('full_access')),
                    TagsInput::make('allowed_ips')
                        ->label('Allowed IPs (optional)')
                        ->placeholder('203.0.113.10 or 203.0.113.0/24')
                        ->helperText('Leave empty to allow requests from any IP.'),
                    TextInput::make('expires_in_days')
                        ->label('Expires after (days, optional)')
                        ->numeric()
                        ->minValue(1),
                ])
                ->action(function (array $data) {
                    $result = app(ApiKeyService::class)->generate(
                        auth()->user()->activeCompany(),
                        auth()->user(),
                        $data['name'],
                        $data['full_access'] ? ['*'] : array_values($data['permissions'] ?? []),
                        ! empty($data['expires_in_days']) ? (int) $data['expires_in_days'] : null,
                        array_values($data['allowed_ips'] ?? []),
                    );

                    ApiKeyResource::showKey($result['plain_text_key']);
                }),
        ];
    }
}
