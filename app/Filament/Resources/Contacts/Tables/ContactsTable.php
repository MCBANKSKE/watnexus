<?php

namespace App\Filament\Resources\Contacts\Tables;

use App\Models\ContactList;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class ContactsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('phone')
                    ->prefix('+')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('country')
                    ->label('Country')
                    ->state(fn ($record) => ($c = \App\Support\Countries::detect($record->phone)) ? trim($c['emoji'].' '.$c['name']) : null)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('email')
                    ->searchable()
                    ->toggleable()
                    ->placeholder('-'),
                TextColumn::make('whatsapp_name')
                    ->label('WhatsApp name')
                    ->toggleable()
                    ->placeholder('-'),
                TextColumn::make('contactLists.name')
                    ->label('Lists')
                    ->badge()
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'success',
                        'blocked' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'active' => 'Active', 'blocked' => 'Blocked', 'archived' => 'Archived',
                ]),
                SelectFilter::make('contactLists')
                    ->label('List')
                    ->relationship('contactLists', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('addToList')
                    ->label('Add to list')
                    ->icon('heroicon-o-queue-list')
                    ->schema([
                        Select::make('contact_list_id')
                            ->label('List')
                            ->options(fn () => ContactList::query()->pluck('name', 'id'))
                            ->required(),
                    ])
                    ->action(function (Collection $records, array $data) {
                        $list = ContactList::findOrFail($data['contact_list_id']);
                        $list->contacts()->syncWithoutDetaching($records->modelKeys());
                        $list->update(['contacts_count' => $list->contacts()->count()]);

                        Notification::make()->title($records->count().' contact(s) added to '.$list->name)->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
