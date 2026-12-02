<?php

namespace App\Filament\Resources\Conversations\Schemas;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\WhatsAppPhoneNumber;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ConversationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('whatsapp_phone_number_id')
                    ->label('Business number')
                    ->relationship('whatsappPhoneNumber', 'phone_number', fn (Builder $query) => $query->where('status', 'connected'))
                    ->getOptionLabelFromRecordUsing(fn (WhatsAppPhoneNumber $record) => $record->label ?: $record->phone_number_id)
                    ->required()
                    ->preload()
                    ->disabledOn('edit'),

                Select::make('contact_id')
                    ->label('Customer')
                    ->relationship('contact', 'phone')
                    // Contacts created from replies or the API often have no name.
                    ->getOptionLabelFromRecordUsing(fn (Contact $record) => $record->name ? "{$record->name} (+{$record->phone})" : '+'.$record->phone)
                    ->searchable(['name', 'phone'])
                    ->preload()
                    ->required()
                    ->disabledOn('edit')
                    ->rules([
                        fn (Get $get, ?Conversation $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                            $exists = Conversation::query()
                                ->where('contact_id', $value)
                                ->where('whatsapp_phone_number_id', $get('whatsapp_phone_number_id'))
                                ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                                ->exists();

                            if ($exists) {
                                $fail('A conversation with this customer on this number already exists. Open it from the list or the Chat page.');
                            }
                        },
                    ]),

                Select::make('status')
                    ->options([
                        'open' => 'Open',
                        'pending' => 'Pending',
                        'closed' => 'Closed',
                    ])
                    ->default('open')
                    ->required(),

                Select::make('assigned_to')
                    ->label('Assigned to')
                    // Only members of the signed-in user's company.
                    ->options(fn () => auth()->user()?->activeCompany()?->users()->orderBy('name')->pluck('users.name', 'users.id') ?? [])
                    ->searchable()
                    ->nullable(),

                Textarea::make('last_message')
                    ->label('Last message')
                    ->rows(3)
                    ->disabled()
                    ->dehydrated(false)
                    ->visibleOn(['edit', 'view']),
            ]);
    }
}
