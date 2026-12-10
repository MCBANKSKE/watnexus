<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerifyRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = Auth::user();

        if (! $user) {
            return redirect()->route('login')->with('error', 'Please log in to access this page.');
        }

        // /super-admin is restricted to system super_admins
        if ($role === 'super_admin') {
            if ($user->hasRole('super_admin')) {
                return $next($request);
            }

            return redirect('/');
        }

        // /admin is restricted to company admins (is_superadmin flag) or users with the admin role
        if ($role === 'admin') {
            // Team members (admins and agents) of an active company.
            if ($user->is_superadmin || $user->hasRole('admin') || $user->activeCompany()) {
                return $next($request);
            }

            return redirect('/customer');
        }

        // Allow access if user has the required role
        if ($user->hasRole($role)) {
            return $next($request);
        }

        if ($user->hasRole('admin')) {
            return redirect('/admin');
        }
        if ($user->hasRole('customer')) {
            return redirect('/customer');
        }

        Auth::logout();

        return redirect()->route('login')
            ->with('error', 'You do not have permission to access this area.');
    }
}
