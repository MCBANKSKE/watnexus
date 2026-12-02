<?php

namespace App\Filament\SuperAdmin\Resources\WebhookEvents;

use App\Filament\SuperAdmin\Resources\WebhookEvents\Pages;
use App\Filament\SuperAdmin\Support\AdminActions;
use App\Jobs\ProcessWebhookEventJob;
use App\Models\WebhookEvent;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use App\Filament\SuperAdmin\Support\JsonEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use UnitEnum;

class WebhookEventResource extends Resource
{
    protected static ?string $model = WebhookEvent::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Meta webhooks';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $failed = WebhookEvent::where('status', 'failed')->count();

        return $failed ? (string) $failed : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('company.name')->label('Company')->placeholder('Unknown'),
                TextEntry::make('event_type')->badge()->color('gray'),
                TextEntry::make('status')->badge(),
                TextEntry::make('attempts'),
                TextEntry::make('event_id')->label('Event ID')->placeholder('—')->copyable(),
                TextEntry::make('created_at')->label('Received')->dateTime(),
                TextEntry::make('processed_at')->dateTime()->placeholder('—'),
                TextEntry::make('error_message')->placeholder('—')->color('danger'),
            ]),
            Section::make('Payload')->columnSpanFull()->schema([
                JsonEntry::make('payload_json', fn (WebhookEvent $record) => $record->payload),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('company'))
            ->columns([
                TextColumn::make('created_at')->label('Received')->dateTime('M j, H:i:s')->sortable(),
                TextColumn::make('company.name')->label('Company')->placeholder('Unknown'),
                TextColumn::make('event_type')->badge()->color('gray'),
                TextColumn::make('summary')->label('Contains')->state(fn (WebhookEvent $r) => collect([
                    isset($r->payload['statuses']) ? count($r->payload['statuses']).' status' : null,
                    isset($r->payload['messages']) ? count($r->payload['messages']).' message' : null,
                    isset($r->payload['message_template_id']) ? 'template '.($r->payload['event'] ?? '') : null,
                ])->filter()->implode(', ') ?: '—'),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'processed' => 'success', 'failed' => 'danger', default => 'warning' }),
                TextColumn::make('attempts')->numeric(),
                TextColumn::make('error_message')->limit(40)->placeholder('')->color('danger')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['received' => 'Received', 'processing' => 'Processing', 'processed' => 'Processed', 'failed' => 'Failed']),
                SelectFilter::make('event_type')->options(fn () => WebhookEvent::query()->distinct()->pluck('event_type', 'event_type')->all()),
            ])
            ->recordActions([ViewAction::make(), AdminActions::reprocessWebhook()])
            ->toolbarActions([
                BulkAction::make('reprocessSelected')
                    ->label('Reprocess selected')
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->action(function (Collection $records) {
                        $records->each(function (WebhookEvent $event) {
                            $event->update(['status' => 'received', 'error_message' => null, 'failed_at' => null]);
                            ProcessWebhookEventJob::dispatch($event);
                        });
                        Notification::make()->title($records->count().' event(s) queued')->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function viewHeaderActions(): array
    {
        return [AdminActions::reprocessWebhook()];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWebhookEvents::route('/'),
            'view' => Pages\ViewWebhookEvent::route('/{record}'),
        ];
    }
}
