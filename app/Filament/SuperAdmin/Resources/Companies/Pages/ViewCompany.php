<?php

namespace App\Filament\SuperAdmin\Resources\Companies\Pages;

use App\Filament\SuperAdmin\Resources\Companies\CompanyResource;
use App\Filament\SuperAdmin\Support\AdminActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCompany extends ViewRecord
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AdminActions::loginAsCompanyOwner(),
            EditAction::make(),
            ActionGroup::make([
                AdminActions::suspendCompany(),
                AdminActions::activateCompany(),
                AdminActions::deleteCompany(),
            ]),
        ];
    }
}
