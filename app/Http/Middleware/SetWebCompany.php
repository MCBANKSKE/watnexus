<?php

namespace App\Http\Middleware;

use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser sessions: act for the signed-in user's active company, so every
 * query, JSON endpoint and broadcast is scoped to it.
 */
class SetWebCompany
{
    public function __construct(protected CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $company = $user?->activeCompany();

        if ($company) {
            $this->context->set($company);
            $request->attributes->set('company', $company);
        }

        return $next($request);
    }
}
