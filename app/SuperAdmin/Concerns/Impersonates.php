<?php

namespace App\SuperAdmin\Concerns;

use App\Models\User;
use App\Services\Admin\ImpersonationService;
use RuntimeException;

trait Impersonates
{
    protected function impersonate(?User $user)
    {
        if (! $user) {
            return back()->with('warning', 'This company has no users');
        }

        try {
            app(ImpersonationService::class)->start(auth()->user(), $user);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return \Inertia\Inertia::location('/admin');
    }
}
