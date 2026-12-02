<?php

namespace App\Filament\SuperAdmin\Resources\Templates\Pages;

use App\Filament\SuperAdmin\Resources\Templates\TemplateResource;
use Filament\Resources\Pages\ListRecords;

class ListTemplates extends ListRecords
{
    protected static string $resource = TemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
