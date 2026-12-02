<?php

namespace App\Filament\Resources\Campaigns\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Per-recipient delivery status of a campaign.
 */
class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Recipients';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->placeholder('-')->searchable(),
                TextColumn::make('phone')->prefix('+')->searchable(),
                TextColumn::make('pivot.status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (?string $state) => match ($state) {
                        'read', 'delivered' => 'success',
                        'sent' => 'info',
                        'queued', 'pending' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('pivot.sent_at')->label('Sent')->dateTime()->placeholder('-'),
                TextColumn::make('pivot.delivered_at')->label('Delivered')->dateTime()->placeholder('-'),
                TextColumn::make('pivot.read_at')->label('Read')->dateTime()->placeholder('-'),
                TextColumn::make('pivot.error_message')->label('Error')->limit(60)->tooltip(fn ($state) => $state)->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'queued' => 'Queued', 'sent' => 'Sent', 'delivered' => 'Delivered',
                        'read' => 'Read', 'failed' => 'Failed', 'cancelled' => 'Skipped',
                    ])
                    ->query(fn ($query, array $data) => $data['value']
                        ? $query->where('campaign_contact.status', $data['value'])
                        : $query),
            ]);
    }
}
