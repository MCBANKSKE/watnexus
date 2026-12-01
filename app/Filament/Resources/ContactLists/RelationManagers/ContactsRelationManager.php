<?php

namespace App\Filament\Resources\ContactLists\RelationManagers;

use App\Filament\Actions\ImportContactsAction;
use App\Models\Contact;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (Contact $record) => $record->name ? "{$record->name} (+{$record->phone})" : '+'.$record->phone)
            ->columns([
                TextColumn::make('name')->searchable()->placeholder('-'),
                TextColumn::make('phone')->prefix('+')->searchable(),
                TextColumn::make('email')->toggleable()->placeholder('-'),
                TextColumn::make('status')->badge(),
            ])
            ->headerActions([
                ImportContactsAction::make(fn () => $this->getOwnerRecord()),
                AttachAction::make()
                    ->label('Add contacts')
                    ->multiple()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name', 'phone']),
            ])
            ->recordActions([
                DetachAction::make()->label('Remove'),
            ])
            ->toolbarActions([
                DetachBulkAction::make()->label('Remove selected'),
            ]);
    }
}
