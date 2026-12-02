<?php

namespace App\Filament\SuperAdmin\Resources\Messages;

use App\Filament\SuperAdmin\Resources\Messages\Pages;
use App\Filament\SuperAdmin\Support\AdminActions;
use App\Models\Message;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class MessageResource extends Resource
{
    protected static ?string $model = Message::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = 'Messaging';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $failed = Message::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count();

        return $failed ? (string) $failed : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Failed in the last 24 hours';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('company.name')->label('Company'),
                TextEntry::make('direction')->badge(),
                TextEntry::make('type')->badge()->color('gray'),
                TextEntry::make('status')->badge(),
                TextEntry::make('contact.phone')->label('Customer')->prefix('+'),
                TextEntry::make('whatsappPhoneNumber.phone_number')->label('Business number'),
                TextEntry::make('messageTemplate.name')->label('Template')->placeholder('—'),
                TextEntry::make('whatsapp_message_id')->label('Meta message ID')->placeholder('—')->copyable(),
                TextEntry::make('body')->columnSpanFull()->placeholder('—'),
                TextEntry::make('error_code')->placeholder('—'),
                TextEntry::make('error_message')->columnSpan(3)->placeholder('—')->color('danger'),
                TextEntry::make('queued_at')->dateTime()->placeholder('—'),
                TextEntry::make('sent_at')->dateTime()->placeholder('—'),
                TextEntry::make('delivered_at')->dateTime()->placeholder('—'),
                TextEntry::make('read_at')->dateTime()->placeholder('—'),
            ]),
            Section::make('Status history')->columnSpanFull()->schema([
                RepeatableEntry::make('statuses')->hiddenLabel()->columns(3)->schema([
                    TextEntry::make('status')->badge(),
                    TextEntry::make('occurred_at')->dateTime(),
                    TextEntry::make('error_message')->placeholder('—'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['company', 'contact' => fn ($c) => $c->withoutGlobalScopes()]))
            ->columns([
                TextColumn::make('created_at')->label('Time')->dateTime('M j, H:i')->sortable(),
                TextColumn::make('company.name')->label('Company')->searchable(),
                TextColumn::make('direction')->badge()->color(fn ($state) => $state === 'inbound' ? 'info' : 'gray'),
                TextColumn::make('contact.phone')->label('Customer')->prefix('+')->searchable(),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('body')->limit(50)->placeholder('—')->searchable(),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'read', 'delivered' => 'success', 'sent' => 'info', 'failed' => 'danger', default => 'warning' }),
                TextColumn::make('error_message')->label('Error')->limit(40)->placeholder('')->color('danger')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['queued' => 'Queued', 'sending' => 'Sending', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Failed']),
                SelectFilter::make('direction')->options(['outbound' => 'Outbound', 'inbound' => 'Inbound']),
                SelectFilter::make('type')->options(['text' => 'Text', 'template' => 'Template', 'image' => 'Image', 'document' => 'Document', 'video' => 'Video', 'audio' => 'Audio']),
                SelectFilter::make('company')->relationship('company', 'name')->searchable(),
                Filter::make('today')->label('Last 24 hours')->query(fn (Builder $query) => $query->where('created_at', '>=', now()->subDay())),
            ])
            ->recordActions([ViewAction::make(), AdminActions::retryMessage()])
            ->defaultSort('created_at', 'desc');
    }

    public static function viewHeaderActions(): array
    {
        return [AdminActions::retryMessage()];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMessages::route('/'),
            'view' => Pages\ViewMessage::route('/{record}'),
        ];
    }
}
