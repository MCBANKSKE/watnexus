<?php

namespace App\Filament\SuperAdmin\Resources\ApiKeys;

use App\Filament\SuperAdmin\Resources\ApiKeys\Pages;
use App\Models\ApiKey;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class ApiKeyResource extends Resource
{
    protected static ?string $model = ApiKey::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|UnitEnum|null $navigationGroup = 'Developers';

    protected static ?string $navigationLabel = 'API keys';

    protected static ?string $modelLabel = 'API key';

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
                TextEntry::make('key_prefix')->label('Key prefix')->fontFamily('mono'),
                TextEntry::make('permissions')->badge(),
                TextEntry::make('allowed_ips')->label('Allowed IPs')->badge()->placeholder('Any'),
                TextEntry::make('is_active')->label('Active')->formatStateUsing(fn ($state) => $state ? 'Yes' : 'Revoked'),
                TextEntry::make('creator.email')->label('Created by')->placeholder('—'),
                TextEntry::make('last_used_at')->since()->placeholder('Never'),
                TextEntry::make('expires_at')->dateTime()->placeholder('Never'),
                TextEntry::make('requests_24h')->label('Requests (24h)')->state(fn (ApiKey $r) => $r->requestLogs()->withoutGlobalScopes()->where('created_at', '>=', now()->subDay())->count()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('company'))
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('company.name')->label('Company')->searchable()->sortable(),
                TextColumn::make('key_prefix')->label('Key')->fontFamily('mono')->searchable(),
                TextColumn::make('permissions')->badge()->color('gray')->limitList(3),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_used_at')->since()->placeholder('Never')->sortable(),
                TextColumn::make('created_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Active')])
            ->recordActions([ViewAction::make(), static::toggleAction()])
            ->defaultSort('last_used_at', 'desc');
    }

    public static function viewHeaderActions(): array
    {
        return [static::toggleAction()];
    }

    public static function toggleAction(): Action
    {
        return Action::make('toggle')
            ->label(fn (ApiKey $record) => $record->is_active ? 'Revoke' : 'Restore')
            ->icon(fn (ApiKey $record) => $record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check')
            ->color(fn (ApiKey $record) => $record->is_active ? 'danger' : 'success')
            ->requiresConfirmation()
            ->action(fn (ApiKey $record) => $record->update(['is_active' => ! $record->is_active]));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApiKeys::route('/'),
            'view' => Pages\ViewApiKey::route('/{record}'),
        ];
    }
}
