<?php

namespace App\Filament\Resources\MessageTemplates\Schemas;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class MessageTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Template')
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(512)
                            ->helperText('Lowercase letters, numbers and underscores, e.g. order_update.')
                            ->dehydrateStateUsing(fn (?string $state) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $state)), '_')),
                        Select::make('category')
                            ->options([
                                'marketing' => 'Marketing (promotions, offers)',
                                'utility' => 'Utility (order / account updates)',
                                'authentication' => 'Authentication (OTP codes)',
                            ])
                            ->required()
                            ->live(),
                        Select::make('language')
                            ->options([
                                'en' => 'English', 'en_US' => 'English (US)', 'en_GB' => 'English (UK)',
                                'sw' => 'Swahili', 'fr' => 'French', 'es' => 'Spanish', 'pt_BR' => 'Portuguese (BR)',
                                'ar' => 'Arabic', 'hi' => 'Hindi', 'de' => 'German',
                            ])
                            ->default('en')
                            ->required(),
                    ]),

                Section::make('Content')
                    ->hidden(fn (Get $get) => $get('category') === 'authentication')
                    ->description('Use {{1}}, {{2}}, … for values filled in when sending.')
                    ->schema([
                        Hidden::make('header.type')->default('text'),
                        TextInput::make('header.text')
                            ->label('Header (optional)')
                            ->maxLength(60),
                        Textarea::make('body')
                            ->required(fn (Get $get) => $get('category') !== 'authentication')
                            ->rows(5)
                            ->maxLength(1024)
                            ->placeholder("Hi {{1}}, your order {{2}} has shipped!"),
                        TextInput::make('footer')
                            ->label('Footer (optional)')
                            ->maxLength(60),
                        Repeater::make('variables')
                            ->label('Sample values (required by Meta for review)')
                            ->schema([
                                TextInput::make('key')->label('Variable')->prefix('{{')->suffix('}}')->required(),
                                TextInput::make('value')->label('Sample')->required(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('Add sample value'),
                        Repeater::make('buttons')
                            ->schema([
                                Select::make('type')
                                    ->options(['QUICK_REPLY' => 'Quick reply', 'URL' => 'Website', 'PHONE_NUMBER' => 'Call'])
                                    ->default('QUICK_REPLY')
                                    ->required()
                                    ->live(),
                                TextInput::make('text')->label('Button text')->required()->maxLength(25),
                                TextInput::make('url')
                                    ->url()
                                    ->visible(fn (Get $get) => $get('type') === 'URL')
                                    ->required(fn (Get $get) => $get('type') === 'URL'),
                                TextInput::make('phone_number')
                                    ->tel()
                                    ->visible(fn (Get $get) => $get('type') === 'PHONE_NUMBER')
                                    ->required(fn (Get $get) => $get('type') === 'PHONE_NUMBER'),
                            ])
                            ->columns(3)
                            ->maxItems(10)
                            ->defaultItems(0)
                            ->addActionLabel('Add button'),
                    ]),

                Section::make('Authentication template')
                    ->visible(fn (Get $get) => $get('category') === 'authentication')
                    ->schema([
                        Hidden::make('body')->default('{{1}} is your verification code.'),
                        \Filament\Schemas\Components\Text::make('Meta generates the text: "<code> is your verification code. For your security, do not share this code." with a "Copy code" button. Use this template for the OTP API.'),
                    ]),

                Section::make('Meta review')
                    ->visibleOn(['view', 'edit'])
                    ->columns(2)
                    ->schema([
                        TextInput::make('status')->disabled()->dehydrated(false),
                        TextInput::make('whatsapp_template_id')->label('Meta template ID')->disabled()->dehydrated(false),
                        Textarea::make('rejection_reason')->disabled()->dehydrated(false)->columnSpanFull(),
                    ]),
            ]);
    }
}
