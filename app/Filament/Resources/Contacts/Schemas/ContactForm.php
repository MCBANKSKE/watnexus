<?php

namespace App\Filament\Resources\Contacts\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class ContactForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->maxLength(255),
                TextInput::make('phone')
                    ->label('WhatsApp number')
                    ->required()
                    ->tel()
                    ->maxLength(20)
                    ->helperText(fn () => 'Include the country code (e.g. +254712345678). Local numbers like 0712… are saved with +'.(auth()->user()?->activeCompany()?->dialCode() ?? '254').'.')
                    ->dehydrateStateUsing(fn (?string $state) => \App\Support\Phone::normalize($state, auth()->user()?->activeCompany()?->dialCode()))
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        if (! \App\Support\Phone::isValid(\App\Support\Phone::normalize($value, auth()->user()?->activeCompany()?->dialCode()))) {
                            $fail('Enter a valid WhatsApp number with country code, e.g. +254712345678.');
                        }
                    })
                    ->unique(
                        table: 'contacts',
                        column: 'phone',
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('company_id', auth()->user()?->activeCompany()?->id)
                    ),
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
