<?php

namespace App\Filament\Resources\Conversations\Tables;

use App\Models\Message;
use App\Models\User;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn;

class ConversationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->addSelect([
                // Team member who sent the latest reply in each chat.
                'last_replied_by' => User::query()->select('users.name')
                    ->join('messages', 'messages.sender_id', '=', 'users.id')
                    ->whereColumn('messages.conversation_id', 'conversations.id')
                    ->where('messages.direction', 'outbound')
                    ->orderByDesc('messages.created_at')->orderByDesc('messages.id')
                    ->limit(1),
            ]))
            ->columns([
                TextColumn::make('contact.name')
                    ->label('Contact')
                    ->getStateUsing(fn ($record) => $record->contact?->name ?: ($record->contact ? '+'.$record->contact->phone : null))
                    ->description(fn ($record) => $record->contact?->name ? '+'.$record->contact->phone : null)
                    ->searchable(['name', 'phone']),
                TextColumn::make('whatsappPhoneNumber.phone_number')
                    ->label('Phone Number')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('last_message')
                    ->label('Last Message')
                    ->limit(50)
                    ->searchable(),
                TextColumn::make('last_message_at')
                    ->label('Last Message At')
                    ->dateTime()
                    ->sortable(),
                BadgeColumn::make('status')
                    ->colors([
                        'success' => 'open',
                        'danger' => 'closed',
                        'warning' => 'pending',
                    ]),
                TextColumn::make('last_replied_by')
                    ->label('Last reply by')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('assignedUser.name')
                    ->label('Assigned To')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('unread_count')
                    ->label('Unread')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('replied_by')
                    ->label('Replied by')
                    ->options(fn () => auth()->user()?->activeCompany()?->users()->orderBy('name')->pluck('users.name', 'users.id') ?? [])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $userId) => $q->whereIn(
                        'conversations.id',
                        Message::withoutGlobalScopes()->select('conversation_id')->where('direction', 'outbound')->where('sender_id', $userId)
                    ))),
                SelectFilter::make('assigned_to')
                    ->label('Assigned to')
                    ->options(fn () => auth()->user()?->activeCompany()?->users()->orderBy('name')->pluck('users.name', 'users.id') ?? []),
            ])
            ->defaultSort('last_message_at', 'desc');
    }
}
