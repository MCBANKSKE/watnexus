<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile API routes only company admins may use (after SetMobileCompany).
 */
class EnsureMobileAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->canManageCompany()) {
            return ApiResponse::error('Only company admins can do this. Ask your admin for access.', 403);
        }

        return $next($request);
    }
}
