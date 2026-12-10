<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only company admins (not agents) may continue.
 */
class EnsureCompanyAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && ($user->isSuperAdmin() || $user->canManageCompany()), 403, 'Only company admins can do this. Ask an admin on your team.');

        return $next($request);
    }
}
