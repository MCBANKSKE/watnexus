<?php

namespace App\Filament\Resources\MessageTemplates\Tables;

use App\Filament\Resources\MessageTemplates\Actions\TemplateActions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MessageTemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->badge()
                    ->sortable(),
                TextColumn::make('language')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected', 'disabled' => 'danger',
                        default => 'gray',
                    })
                    ->description(fn ($record) => $record->rejection_reason),
                TextColumn::make('body')
                    ->limit(60)
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('synced_at')
                    ->label('Synced')
                    ->since()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'draft' => 'Draft', 'pending' => 'Pending review', 'approved' => 'Approved',
                    'rejected' => 'Rejected', 'paused' => 'Paused', 'disabled' => 'Disabled',
                ]),
                SelectFilter::make('category')->options([
                    'marketing' => 'Marketing', 'utility' => 'Utility', 'authentication' => 'Authentication',
                ]),
            ])
            ->recordActions([
                TemplateActions::submit(),
                ViewAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
