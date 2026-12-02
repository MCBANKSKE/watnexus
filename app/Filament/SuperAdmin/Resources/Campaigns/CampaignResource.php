<?php

namespace App\Filament\SuperAdmin\Resources\Campaigns;

use App\Filament\SuperAdmin\Resources\Campaigns\Pages;
use App\Models\Campaign;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class CampaignResource extends Resource
{
    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = 'Messaging';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $running = Campaign::where('status', 'running')->count();

        return $running ? (string) $running : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sending now';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('company.name')->label('Company'),
                TextEntry::make('name'),
                TextEntry::make('status')->badge(),
                TextEntry::make('messageTemplate.name')->label('Template')->placeholder('—'),
                TextEntry::make('creator.email')->label('Created by')->placeholder('—'),
                TextEntry::make('scheduled_at')->dateTime()->placeholder('—'),
                TextEntry::make('started_at')->dateTime()->placeholder('—'),
                TextEntry::make('completed_at')->dateTime()->placeholder('—'),
            ]),
            Section::make('Delivery')->columnSpanFull()->columns(6)->schema([
                TextEntry::make('total_recipients')->label('Recipients'),
                TextEntry::make('queued_count')->label('Queued'),
                TextEntry::make('sent_count')->label('Sent'),
                TextEntry::make('delivered_count')->label('Delivered'),
                TextEntry::make('read_count')->label('Read'),
                TextEntry::make('failed_count')->label('Failed'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('company'))
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('company.name')->label('Company')->searchable()->sortable(),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'running' => 'warning', 'completed' => 'success', 'failed', 'cancelled' => 'danger', 'scheduled' => 'info', default => 'gray' }),
                TextColumn::make('total_recipients')->label('Recipients')->numeric()->sortable(),
                TextColumn::make('sent_count')->label('Sent')->numeric(),
                TextColumn::make('delivered_count')->label('Delivered')->numeric(),
                TextColumn::make('failed_count')->label('Failed')->numeric()->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('scheduled_at')->dateTime()->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['draft' => 'Draft', 'scheduled' => 'Scheduled', 'running' => 'Sending', 'completed' => 'Completed', 'failed' => 'Failed', 'cancelled' => 'Cancelled']),
                SelectFilter::make('company')->relationship('company', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make(), static::cancelAction()])
            ->poll('15s')
            ->defaultSort('created_at', 'desc');
    }

    public static function viewHeaderActions(): array
    {
        return [static::cancelAction()];
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancel')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Campaign $record) => in_array($record->status, ['scheduled', 'draft'], true))
            ->requiresConfirmation()
            ->modalDescription('The campaign will not be sent. Use this for abusive or mistaken campaigns.')
            ->action(function (Campaign $record) {
                $record->update(['status' => 'cancelled', 'scheduled_at' => null]);
                Notification::make()->title('Campaign cancelled')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCampaigns::route('/'),
            'view' => Pages\ViewCampaign::route('/{record}'),
        ];
    }
}
