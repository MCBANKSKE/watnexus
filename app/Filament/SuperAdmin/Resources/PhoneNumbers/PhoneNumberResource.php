<?php

namespace App\Filament\SuperAdmin\Resources\PhoneNumbers;

use App\Filament\SuperAdmin\Resources\PhoneNumbers\Pages;
use App\Models\WhatsAppPhoneNumber;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PhoneNumberResource extends Resource
{
    protected static ?string $model = WhatsAppPhoneNumber::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-phone';

    protected static string|UnitEnum|null $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'Phone numbers';

    protected static ?string $modelLabel = 'phone number';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(3)->schema([
                TextEntry::make('company.name')->label('Company'),
                TextEntry::make('phone_number'),
                TextEntry::make('display_name')->placeholder('—'),
                TextEntry::make('status')->badge(),
                TextEntry::make('quality_rating')->placeholder('—'),
                TextEntry::make('messaging_limit')->label('Messaging tier')->placeholder('—'),
                TextEntry::make('code_verification_status')->placeholder('—'),
                TextEntry::make('name_status')->placeholder('—'),
                TextEntry::make('phone_number_id')->label('Meta phone number ID')->copyable()->fontFamily('mono'),
                TextEntry::make('registered_at')->dateTime()->placeholder('—'),
                TextEntry::make('messages_30d')->label('Messages (30 days)')->state(fn (WhatsAppPhoneNumber $r) => $r->messages()->withoutGlobalScopes()->where('created_at', '>=', now()->subDays(30))->count()),
            ]),
            Section::make('Meta data')->columnSpanFull()->collapsed()->schema([
                KeyValueEntry::make('metadata')->hiddenLabel()->state(fn (WhatsAppPhoneNumber $r) => collect($r->metadata ?? [])->map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v))->all()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('company'))
            ->columns([
                TextColumn::make('phone_number')->label('Number')->searchable()->copyable(),
                TextColumn::make('company.name')->label('Company')->searchable()->sortable(),
                TextColumn::make('display_name')->placeholder('—')->searchable(),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'connected' ? 'success' : ($state === 'pending' ? 'warning' : 'danger')),
                IconColumn::make('is_default')->label('Default')->boolean(),
                TextColumn::make('quality_rating')->label('Quality')->badge()->color(fn ($state) => match (strtolower((string) $state)) { 'green' => 'success', 'yellow' => 'warning', 'red' => 'danger', default => 'gray' })->placeholder('—'),
                TextColumn::make('messaging_limit')->label('Tier')->placeholder('—'),
                TextColumn::make('created_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(['connected' => 'Connected', 'pending' => 'Pending', 'disconnected' => 'Disconnected', 'suspended' => 'Suspended']),
                SelectFilter::make('quality_rating')->label('Quality')->options(['GREEN' => 'Green', 'YELLOW' => 'Yellow', 'RED' => 'Red']),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPhoneNumbers::route('/'),
            'view' => Pages\ViewPhoneNumber::route('/{record}'),
        ];
    }
}
