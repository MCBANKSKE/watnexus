<?php

namespace App\Filament\Concerns;

/**
 * Pages and resources only company admins may open. Agents don't see them
 * in the menu and get a 403 on the URL.
 */
trait AdminOnly
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canManageCompany();
    }
}
