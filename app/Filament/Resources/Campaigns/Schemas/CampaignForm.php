<?php

namespace App\Filament\Resources\Campaigns\Schemas;

use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\TemplateComponentBuilder;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class CampaignForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Campaign')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        Select::make('whatsapp_phone_number_id')
                            ->label('Send from')
                            ->options(fn () => WhatsAppPhoneNumber::query()
                                ->where('status', 'connected')
                                ->orderByDesc('is_default')
                                ->get()
                                ->mapWithKeys(fn (WhatsAppPhoneNumber $n) => [$n->id => $n->label]))
                            ->placeholder('Default sender')
                            ->helperText('Only numbers that are connected and registered can send.'),
                        Textarea::make('description')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('Message')
                    ->description('Bulk messages must use a template approved by Meta. Personalise each message with variables.')
                    ->schema([
                        Select::make('message_template_id')
                            ->label('Template')
                            ->relationship(
                                'messageTemplate',
                                'name',
                                fn (Builder $query) => $query->where('status', 'approved')->where('category', '!=', 'authentication')
                            )
                            ->getOptionLabelFromRecordUsing(fn (MessageTemplate $t) => "{$t->name} ({$t->language}, {$t->category})")
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->helperText(function (Get $get) {
                                $template = MessageTemplate::find($get('message_template_id'));

                                if (! $template) {
                                    return 'No approved templates? Create one under Message Templates and submit it to Meta.';
                                }

                                $count = $template->bodyPlaceholderCount();

                                return new HtmlString(
                                    '<strong>Preview:</strong> '.nl2br(e($template->bodyText()))
                                    .($count ? '<br><em>This template needs '.$count.' variable(s).</em>' : '')
                                );
                            }),

                        Repeater::make('template_variables')
                            ->label('Template variables')
                            ->simple(
                                TextInput::make('value')
                                    ->required()
                                    ->maxLength(1024)
                                    ->placeholder('e.g. {{contact.first_name}} or SALE20')
                            )
                            ->addActionLabel('Add variable')
                            ->reorderable()
                            ->defaultItems(0)
                            ->helperText(new HtmlString(
                                'Variable 1 fills {{1}}, variable 2 fills {{2}}, … Personalise with: '
                                .collect(TemplateComponentBuilder::TOKENS)
                                    ->map(fn ($label, $token) => '<code>'.e($token).'</code> '.e(strtolower($label)))
                                    ->implode(', ')
                            )),

                        Grid::make(2)->schema([
                            TextInput::make('settings.header_media_url')
                                ->label('Header media URL')
                                ->url()
                                ->helperText('Only for templates with an image, video or document header.'),
                            TextInput::make('settings.button_params.0')
                                ->label('Dynamic button value')
                                ->helperText('Only for templates with a dynamic URL or coupon-code button.'),
                        ]),
                    ]),

                Section::make('Audience')
                    ->description('Recipients from all selected lists and contacts are de-duplicated. Blocked or archived contacts are skipped.')
                    ->columns(2)
                    ->schema([
                        Select::make('contactLists')
                            ->label('Contact lists')
                            ->relationship('contactLists', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable(),
                        Select::make('contacts')
                            ->label('Individual contacts')
                            ->relationship('contacts', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Contact $c) => $c->name ? "{$c->name} (+{$c->phone})" : '+'.$c->phone)
                            ->searchable(['name', 'phone'])
                            ->multiple(),
                    ]),

                Section::make('Schedule')
                    ->schema([
                        DateTimePicker::make('scheduled_at')
                            ->label('Send at (optional)')
                            ->helperText('Leave empty and use “Send now”, or pick a time to send automatically.')
                            ->minDate(now()->subMinutes(5))
                            ->native(false),
                    ]),

                Section::make('Delivery')
                    ->columns(6)
                    ->visibleOn('view')
                    ->schema([
                        TextInput::make('total_recipients')->label('Recipients')->disabled(),
                        TextInput::make('queued_count')->label('Queued')->disabled(),
                        TextInput::make('sent_count')->label('Sent')->disabled(),
                        TextInput::make('delivered_count')->label('Delivered')->disabled(),
                        TextInput::make('read_count')->label('Read')->disabled(),
                        TextInput::make('failed_count')->label('Failed')->disabled(),
                    ]),
            ]);
    }
}
