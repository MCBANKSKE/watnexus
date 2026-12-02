<?php

namespace App\Filament\Resources\Contacts\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use App\Models\Contact;
use App\Support\Countries;
use App\Support\Phone;
use Filament\Schemas\Components\Utilities\Get;

class ContactForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->maxLength(255),
                Select::make('phone_country')
                    ->label('Country')
                    ->options(fn () => Countries::options())
                    ->searchable()
                    ->default(fn () => auth()->user()?->activeCompany()?->countryIso2())
                    ->afterStateHydrated(function (Select $component, $state, $record) {
                        if ($record?->phone) {
                            $component->state(Countries::detect($record->phone)['iso2'] ?? $state);
                        } elseif (! $state) {
                            $component->state(auth()->user()?->activeCompany()?->countryIso2());
                        }
                    })
                    ->live()
                    ->dehydrated(false)
                    ->helperText('Customers can be in any country.'),
                TextInput::make('phone')
                    ->label('WhatsApp number')
                    ->required()
                    ->tel()
                    ->maxLength(25)
                    ->placeholder('712 345 678 or +44 7911 123456')
                    ->formatStateUsing(fn (?string $state) => $state ? '+'.$state : $state)
                    ->dehydrateStateUsing(fn (?string $state, Get $get) => Phone::withCountry($state, Countries::codeFor($get('phone_country')) ?? auth()->user()?->activeCompany()?->dialCode()))
                    ->rule(fn (Get $get, ?Contact $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                        $number = Phone::withCountry($value, Countries::codeFor($get('phone_country')) ?? auth()->user()?->activeCompany()?->dialCode());

                        if (! Phone::isValid($number)) {
                            $fail('Enter a valid WhatsApp number (pick the country, or type it with + and the country code).');

                            return;
                        }

                        $duplicate = Contact::query()
                            ->where('phone', $number)
                            ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                            ->exists();

                        if ($duplicate) {
                            $fail('A contact with this number already exists.');
                        }
                    }),
                TextInput::make('email')
                    ->email()
                    ->maxLength(255),
                Select::make('status')
                    ->options([
                        'active' => 'Active (can receive campaigns)',
                        'blocked' => 'Blocked / opted out',
                        'archived' => 'Archived',
                    ])
                    ->default('active')
                    ->required(),
                Select::make('contactLists')
                    ->label('Lists')
                    ->relationship('contactLists', 'name')
                    ->multiple()
                    ->preload(),
                TextInput::make('whatsapp_name')
                    ->label('WhatsApp profile name')
                    ->disabled()
                    ->dehydrated(false),
            ]);
    }
}
