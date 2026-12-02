<?php

namespace App\Filament\SuperAdmin\Resources\WhatsAppAccounts;

use App\Filament\SuperAdmin\Resources\WhatsAppAccounts\Pages;
use App\Jobs\SyncTemplatesJob;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\Authentication\ConnectWhatsAppService;
use App\Services\WhatsApp\Authentication\EmbeddedSignupService;
use App\Services\WhatsApp\Authentication\SyncWhatsAppPhoneNumbersService;
use App\Services\WhatsApp\Authentication\TestWhatsAppConnectionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use RuntimeException;
use Throwable;
use UnitEnum;

class WhatsAppAccountResource extends Resource
{
    protected static ?string $model = WhatsAppAccount::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static string|UnitEnum|null $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'WhatsApp accounts';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(3)->schema([
                TextEntry::make('company.name')->label('Company'),
                TextEntry::make('name'),
                TextEntry::make('business_account_id')->label('WABA ID')->copyable()->fontFamily('mono'),
                TextEntry::make('status')->badge(),
                TextEntry::make('connection_method')->label('Connected via')->badge()->color('gray'),
                TextEntry::make('token_expires_at')->label('Token expires')->dateTime()->placeholder('Never'),
                TextEntry::make('phone_numbers_count')->label('Phone numbers')->state(fn (WhatsAppAccount $r) => $r->phoneNumbers()->count()),
                TextEntry::make('created_at')->label('Connected')->dateTime(),
                TextEntry::make('updated_at')->label('Updated')->since(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('company')->withCount('phoneNumbers'))
            ->columns([
                TextColumn::make('company.name')->label('Company')->searchable()->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('business_account_id')->label('WABA ID')->fontFamily('mono')->copyable()->searchable(),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'connected' ? 'success' : ($state === 'pending' ? 'warning' : 'danger')),
                TextColumn::make('connection_method')->label('Via')->badge()->color('gray'),
                TextColumn::make('phone_numbers_count')->label('Numbers')->numeric(),
                TextColumn::make('created_at')->label('Connected')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['connected' => 'Connected', 'pending' => 'Pending', 'disconnected' => 'Disconnected', 'suspended' => 'Suspended']),
                SelectFilter::make('connection_method')->label('Connected via')->options(['embedded_signup' => 'Embedded Signup', 'coexistence' => 'QR (coexistence)', 'oauth' => 'OAuth redirect', 'manual' => 'Manual']),
            ])
            ->recordActions([ViewAction::make(), ActionGroup::make(static::accountActions())])
            ->defaultSort('created_at', 'desc');
    }

    public static function viewHeaderActions(): array
    {
        return static::accountActions();
    }

    /**
     * @return array<int, Action>
     */
    public static function accountActions(): array
    {
        return [
            Action::make('test')
                ->label('Test connection')
                ->icon('heroicon-o-signal')
                ->action(function (WhatsAppAccount $record) {
                    $ok = app(TestWhatsAppConnectionService::class)->handle($record);
                    Notification::make()->title($ok ? 'Meta accepted the token' : 'Meta rejected the token')->status($ok ? 'success' : 'danger')->send();
                }),
            Action::make('syncNumbers')
                ->label('Sync phone numbers')
                ->icon('heroicon-o-arrow-path')
                ->action(function (WhatsAppAccount $record) {
                    try {
                        $n = app(SyncWhatsAppPhoneNumbersService::class)->handle($record);
                        Notification::make()->title(count($n).' number(s) synced')->success()->send();
                    } catch (RuntimeException $e) {
                        Notification::make()->title('Sync failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('syncTemplates')
                ->label('Sync templates')
                ->icon('heroicon-o-document-text')
                ->action(function (WhatsAppAccount $record) {
                    SyncTemplatesJob::dispatch($record);
                    Notification::make()->title('Template sync queued')->success()->send();
                }),
            Action::make('resubscribe')
                ->label('Re-subscribe webhooks')
                ->icon('heroicon-o-bolt')
                ->action(function (WhatsAppAccount $record) {
                    try {
                        app(EmbeddedSignupService::class)->subscribeApp($record);
                        Notification::make()->title('Webhooks subscribed')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Subscription failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('disconnect')
                ->label('Disconnect')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (WhatsAppAccount $record) => $record->isConnected())
                ->requiresConfirmation()
                ->action(function (WhatsAppAccount $record) {
                    app(ConnectWhatsAppService::class)->disconnect($record);
                    Notification::make()->title('Account disconnected')->warning()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWhatsAppAccounts::route('/'),
            'view' => Pages\ViewWhatsAppAccount::route('/{record}'),
        ];
    }
}
