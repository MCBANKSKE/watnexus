<?php

namespace App\Filament\SuperAdmin\Resources\Companies\RelationManagers;

use App\Models\ApiKey;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ApiKeysRelationManager extends RelationManager
{
    protected static string $relationship = 'apiKeys';

    protected static ?string $title = 'API keys';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('key_prefix')->label('Key')->fontFamily('mono'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_used_at')->since()->placeholder('Never'),
                TextColumn::make('expires_at')->date()->placeholder('Never'),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (ApiKey $record) => $record->is_active ? 'Revoke' : 'Restore')
                    ->color(fn (ApiKey $record) => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->action(fn (ApiKey $record) => $record->update(['is_active' => ! $record->is_active])),
            ]);
    }
}
