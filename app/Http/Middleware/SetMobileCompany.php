<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the mobile app (Sanctum token): pick the company the request acts on
 * (the `X-Company-Id` header, or the user's first active company) and make
 * it the tenant for every query.
 */
class SetMobileCompany
{
    public function __construct(protected CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $companies = $user->companies()->wherePivot('is_active', true)->orderBy('companies.id');
        $requested = $request->header('X-Company-Id');

        $company = $requested
            ? (clone $companies)->where('companies.id', (int) $requested)->first()
            : $companies->first();

        if (! $company) {
            return ApiResponse::error(
                $requested ? 'You are not a member of that company.' : 'Your access to this company is turned off. Ask your admin to turn it back on.',
                403
            );
        }

        if ($company->isSuspended()) {
            return ApiResponse::error('This account is suspended. Contact support.', 403);
        }

        $this->context->set($company);
        $request->attributes->set('company', $company);

        return $next($request);
    }
}
