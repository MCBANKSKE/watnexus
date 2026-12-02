<?php

namespace App\Filament\SuperAdmin\Resources\Companies\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PhoneNumbersRelationManager extends RelationManager
{
    protected static string $relationship = 'whatsappPhoneNumbers';

    protected static ?string $title = 'WhatsApp numbers';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('phone_number')->label('Number'),
                TextColumn::make('display_name')->placeholder('—'),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'connected' ? 'success' : ($state === 'pending' ? 'warning' : 'danger')),
                IconColumn::make('is_default')->label('Default')->boolean(),
                TextColumn::make('quality_rating')->label('Quality')->badge()->placeholder('—'),
                TextColumn::make('messaging_limit')->label('Tier')->placeholder('—'),
                TextColumn::make('phone_number_id')->label('Meta ID')->fontFamily('mono')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ]);
    }
}
