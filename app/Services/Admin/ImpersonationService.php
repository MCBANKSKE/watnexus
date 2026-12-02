<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Let a platform super admin temporarily sign in as a company user to
 * see exactly what they see (support), then switch back.
 */
class ImpersonationService
{
    public const SESSION_KEY = 'impersonator_id';

    public function start(User $admin, User $target): void
    {
        if (! $admin->isSuperAdmin()) {
            throw new RuntimeException('Only platform super admins can log in as another user.');
        }

        if ($target->isSuperAdmin()) {
            throw new RuntimeException('You cannot log in as another super admin.');
        }

        if ($this->isImpersonating()) {
            throw new RuntimeException('Stop the current "log in as" session first.');
        }

        Log::notice('Impersonation started', ['admin' => $admin->id, 'target' => $target->id]);

        session()->put(self::SESSION_KEY, $admin->id);
        $this->switchTo($target);
    }

    public function stop(): ?User
    {
        $adminId = session()->pull(self::SESSION_KEY);
        $admin = $adminId ? User::find($adminId) : null;

        if (! $admin) {
            return null;
        }

        Log::notice('Impersonation stopped', ['admin' => $admin->id, 'target' => Auth::id()]);

        $this->switchTo($admin);

        return $admin;
    }

    public function isImpersonating(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    public function impersonator(): ?User
    {
        return $this->isImpersonating() ? User::find(session(self::SESSION_KEY)) : null;
    }

    protected function switchTo(User $user): void
    {
        Auth::guard('web')->login($user);

        // AuthenticateSession compares this hash on every request; keep it
        // in sync so switching users does not log everyone out.
        session()->put('password_hash_web', $user->getAuthPassword());
        session()->migrate(true);
    }
}
