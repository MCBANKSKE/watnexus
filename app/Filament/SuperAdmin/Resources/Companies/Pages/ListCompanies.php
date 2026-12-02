<?php

namespace App\Filament\SuperAdmin\Resources\Companies\Pages;

use App\Filament\SuperAdmin\Resources\Companies\CompanyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCompanies extends ListRecords
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'active' => Tab::make('Active')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'active')),
            'suspended' => Tab::make('Suspended')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'suspended')),
            'no_number' => Tab::make('No WhatsApp yet')->modifyQueryUsing(fn (Builder $query) => $query->whereDoesntHave('whatsappPhoneNumbers', fn ($n) => $n->where('status', 'connected'))),
        ];
    }
}
