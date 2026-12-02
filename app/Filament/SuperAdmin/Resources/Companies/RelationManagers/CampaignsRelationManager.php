<?php

namespace App\Filament\SuperAdmin\Resources\Companies\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CampaignsRelationManager extends RelationManager
{
    protected static string $relationship = 'campaigns';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('total_recipients')->label('Recipients')->numeric(),
                TextColumn::make('sent_count')->label('Sent')->numeric(),
                TextColumn::make('delivered_count')->label('Delivered')->numeric(),
                TextColumn::make('failed_count')->label('Failed')->numeric(),
                TextColumn::make('created_at')->since(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
