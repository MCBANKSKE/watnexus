<?php

namespace App\Filament\Resources\Campaigns\Tables;

use App\Filament\Resources\Campaigns\Actions\CampaignActions;
use App\Models\Campaign;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CampaignsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('messageTemplate.name')
                    ->label('Template')
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'draft' => 'gray',
                        'scheduled' => 'info',
                        'running' => 'warning',
                        'completed' => 'success',
                        'failed', 'cancelled' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('scheduled_at')
                    ->label('Scheduled')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('total_recipients')
                    ->label('Recipients')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('sent_count')
                    ->label('Sent')
                    ->numeric(),
                TextColumn::make('delivered_count')
                    ->label('Delivered')
                    ->numeric()
                    ->description(fn (Campaign $r) => $r->total_recipients
                        ? round($r->delivered_count / $r->total_recipients * 100).'%'
                        : null),
                TextColumn::make('read_count')
                    ->label('Read')
                    ->numeric(),
                TextColumn::make('failed_count')
                    ->label('Failed')
                    ->numeric()
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'draft' => 'Draft', 'scheduled' => 'Scheduled', 'running' => 'Sending',
                    'completed' => 'Completed', 'failed' => 'Failed',
                ]),
            ])
            ->recordActions([
                CampaignActions::send(),
                ViewAction::make(),
                EditAction::make()->visible(fn (Campaign $record) => $record->canBeSent()),
            ])
            ->poll('10s')
            ->defaultSort('created_at', 'desc');
    }
}
