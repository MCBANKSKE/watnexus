<?php

namespace App\Filament\SuperAdmin\Resources\Templates\Pages;

use App\Filament\SuperAdmin\Resources\Templates\TemplateResource;
use Filament\Resources\Pages\ViewRecord;

class ViewTemplate extends ViewRecord
{
    protected static string $resource = TemplateResource::class;

    protected function getHeaderActions(): array
    {
        return method_exists(TemplateResource::class, 'viewHeaderActions') ? TemplateResource::viewHeaderActions() : [];
    }
}
