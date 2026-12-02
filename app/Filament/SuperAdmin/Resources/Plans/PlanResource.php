<?php

namespace App\Filament\SuperAdmin\Resources\Plans;

use App\Filament\SuperAdmin\Resources\Plans\Pages;
use App\Models\Plan;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $limit = fn (string $name, string $label) => TextInput::make($name)->label($label)->numeric()->minValue(0)->placeholder('Unlimited')->helperText('Empty = unlimited');

        return $schema->components([
            Section::make('Plan')->columnSpanFull()->columns(3)->schema([
                TextInput::make('name')->label('Code')->required()->alphaDash()->unique(ignoreRecord: true)->helperText('e.g. starter'),
                TextInput::make('display_name')->required(),
                Select::make('billing_interval')->options(['monthly' => 'Monthly', 'yearly' => 'Yearly'])->default('monthly')->required(),
                TextInput::make('price')->numeric()->minValue(0)->required()->default(0),
                TextInput::make('currency')->default('KES')->maxLength(3)->required(),
                TextInput::make('sort_order')->numeric()->default(0),
                Textarea::make('description')->rows(2)->columnSpanFull(),
                Toggle::make('is_active')->label('Available for sign-up')->default(true),
                Toggle::make('is_default')->label('Default plan for new companies'),
            ]),
            Section::make('Limits per billing period')->columnSpanFull()->columns(4)->schema([
                $limit('messages_limit', 'Messages'),
                $limit('otp_limit', 'OTPs'),
                $limit('campaigns_limit', 'Campaigns'),
                $limit('contacts_limit', 'Contacts'),
                $limit('api_requests_limit', 'API requests'),
                $limit('users_limit', 'Team members'),
                $limit('whatsapp_numbers_limit', 'WhatsApp numbers'),
            ]),
            Section::make('Features')->columnSpanFull()->schema([
                TagsInput::make('features')->placeholder('e.g. api, campaigns, webhooks')->helperText('Shown on pricing; limits are not enforced yet.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['subscriptions as active_subscriptions_count' => fn ($s) => $s->whereIn('status', ['active', 'trialing'])]))
            ->columns([
                TextColumn::make('display_name')->label('Plan')->description(fn (Plan $r) => $r->name)->searchable(),
                TextColumn::make('price')->formatStateUsing(fn ($state, Plan $r) => $r->currency.' '.number_format((float) $state, 2).' / '.($r->billing_interval === 'yearly' ? 'yr' : 'mo')),
                TextColumn::make('messages_limit')->label('Messages')->placeholder('∞')->numeric(),
                TextColumn::make('whatsapp_numbers_limit')->label('Numbers')->placeholder('∞'),
                TextColumn::make('active_subscriptions_count')->label('Subscribers')->numeric(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                IconColumn::make('is_default')->label('Default')->boolean(),
            ])
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlans::route('/'),
            'create' => Pages\CreatePlan::route('/create'),
            'edit' => Pages\EditPlan::route('/{record}/edit'),
            'view' => Pages\ViewPlan::route('/{record}'),
        ];
    }
}
