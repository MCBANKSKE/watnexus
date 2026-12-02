<?php

namespace App\Filament\SuperAdmin\Resources\ApiRequestLogs;

use App\Filament\SuperAdmin\Resources\ApiRequestLogs\Pages;
use App\Models\ApiRequestLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use App\Filament\SuperAdmin\Support\JsonEntry;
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

class ApiRequestLogResource extends Resource
{
    protected static ?string $model = ApiRequestLog::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|UnitEnum|null $navigationGroup = 'Developers';

    protected static ?string $navigationLabel = 'API request log';

    protected static ?string $modelLabel = 'API request';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('company.name')->label('Company')->placeholder('—'),
                TextEntry::make('apiKey.name')->label('API key')->placeholder('—'),
                TextEntry::make('method')->badge(),
                TextEntry::make('status_code')->badge(),
                TextEntry::make('endpoint')->columnSpan(2),
                TextEntry::make('response_time_ms')->label('Time')->suffix(' ms'),
                TextEntry::make('ip_address')->label('IP'),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('error_message')->placeholder('—')->columnSpan(3),
            ]),
            Section::make('Request')->columnSpanFull()->collapsed()->schema([JsonEntry::make('request_json', fn ($record) => $record->request_data)]),
            Section::make('Response')->columnSpanFull()->collapsed()->schema([JsonEntry::make('response_json', fn ($record) => $record->response_data)]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['company', 'apiKey']))
            ->columns([
                TextColumn::make('created_at')->label('Time')->dateTime('M j, H:i:s')->sortable(),
                TextColumn::make('company.name')->label('Company')->placeholder('—'),
                TextColumn::make('method')->badge()->color('gray'),
                TextColumn::make('endpoint')->limit(40)->searchable(),
                TextColumn::make('status_code')->label('Status')->badge()->color(fn ($state) => $state >= 500 ? 'danger' : ($state >= 400 ? 'warning' : 'success'))->sortable(),
                TextColumn::make('response_time_ms')->label('ms')->numeric()->sortable(),
                TextColumn::make('ip_address')->label('IP')->toggleable(),
            ])
            ->filters([
                Filter::make('errors')->label('Errors only (4xx/5xx)')->query(fn (Builder $query) => $query->where('status_code', '>=', 400)),
                SelectFilter::make('company')->relationship('company', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApiRequestLogs::route('/'),
            'view' => Pages\ViewApiRequestLog::route('/{record}'),
        ];
    }
}
