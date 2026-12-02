<?php

namespace App\Filament\SuperAdmin\Widgets;

use App\Filament\SuperAdmin\Resources\Companies\CompanyResource;
use App\Models\Company;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestCompanies extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Newest companies';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Company::query()
                ->withCount(['whatsappPhoneNumbers as connected_numbers_count' => fn ($query) => $query->where('status', 'connected')])
                ->latest()
                ->limit(8))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->description(fn (Company $r) => $r->email),
                TextColumn::make('status')->badge()->color(fn ($state) => CompanyResource::statusColor($state)),
                TextColumn::make('connected_numbers_count')->label('WhatsApp')->formatStateUsing(fn ($state) => $state ? "{$state} connected" : 'Not connected')->badge()->color(fn ($state) => $state ? 'success' : 'warning'),
                TextColumn::make('created_at')->label('Joined')->since(),
            ])
            ->recordUrl(fn (Company $record) => CompanyResource::getUrl('view', ['record' => $record]));
    }
}
