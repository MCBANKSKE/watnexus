<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $this->ensureIsNotRateLimited($request);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials)) {
            RateLimiter::clear($this->throttleKey($request));
            $request->session()->regenerate();

            $user = Auth::user();
            $user->load('roles');
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            // Accepting a team invitation comes before anything else.
            if (str_contains((string) session('url.intended'), '/team/invitations/')) {
                return redirect()->intended();
            }

            if ($user->hasDisabledMembership()) {
                $company = $user->companies()->first()?->name;
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('error', "Your access to {$company} has been turned off. Ask your company admin to turn it back on.");
            }

            // Anyone without a company finishes onboarding first.
            if ($user->needsCompanySetup()) {
                return redirect()->route('company.setup.index');
            }

            if ($user->hasRole('super_admin')) {
                return redirect('/super-admin');
            } elseif ($user->is_superadmin || $user->activeCompany()) {
                return redirect('/admin');
            } elseif ($user->hasRole('customer')) {
                // ✅ Check if email is verified
                if (is_null($user->email_verified_at)) {
                    return redirect()->route('verification.notice');
                }

                return redirect()->intended('/customer');
            }

            return redirect()->intended('/');
        }

        RateLimiter::hit($this->throttleKey($request), 60); // lock for 60 seconds

        throw ValidationException::withMessages([
            'email' => __('auth.failed'),
        ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    protected function ensureIsNotRateLimited(Request $request): void
    {
        $key = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }
    }

    protected function throttleKey(Request $request): string
    {
        return Str::lower($request->input('email')).'|'.$request->ip();
    }
}
