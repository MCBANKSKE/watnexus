<?php

namespace App\Filament\Resources\ApiKeys;

use App\Filament\Resources\ApiKeys\Pages\ListApiKeys;
use App\Models\ApiKey;
use App\Services\ApiKey\ApiKeyService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ApiKeyResource extends Resource
{
    use \App\Filament\Concerns\AdminOnly;

    protected static ?string $model = ApiKey::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $navigationLabel = 'API Keys';

    protected static string|UnitEnum|null $navigationGroup = 'Developers';

    protected static ?int $navigationSort = 40;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('key_prefix')
                    ->label('Key')
                    ->formatStateUsing(fn (string $state) => $state.'.••••••••')
                    ->fontFamily('mono'),
                TextColumn::make('permissions')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === '*' ? 'Full access' : (ApiKeyService::PERMISSION_LABELS[$state] ?? $state)),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_used_at')->label('Last used')->since()->placeholder('Never'),
                TextColumn::make('expires_at')->label('Expires')->date()->placeholder('Never'),
                TextColumn::make('creator.name')->label('Created by')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('rotate')
                    ->label('Rotate')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('The current secret stops working immediately.')
                    ->action(function (ApiKey $record) {
                        $result = app(ApiKeyService::class)->rotate($record);
                        static::showKey($result['plain_text_key']);
                    }),
                Action::make('toggle')
                    ->label(fn (ApiKey $record) => $record->is_active ? 'Revoke' : 'Restore')
                    ->icon(fn (ApiKey $record) => $record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check')
                    ->color(fn (ApiKey $record) => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->action(fn (ApiKey $record) => $record->is_active
                        ? app(ApiKeyService::class)->revoke($record)
                        : app(ApiKeyService::class)->restore($record)),
                DeleteAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * Display a newly generated secret once.
     */
    public static function showKey(string $plainTextKey): void
    {
        Notification::make()
            ->title('Copy your API key now')
            ->body('This is the only time the full key is shown: '.$plainTextKey)
            ->success()
            ->persistent()
            ->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApiKeys::route('/'),
        ];
    }
}
