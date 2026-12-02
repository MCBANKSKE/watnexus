<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class RegisterController extends Controller
{
    protected $redirectTo = '/company-setup';

    public function showRegistrationForm()
    {
        return view('auth.register');
    }

    /**
     * Register the account owner. The company itself is created in the
     * next onboarding step (/company-setup), after which the user is
     * promoted to company admin.
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                // Marks the account owner as the admin of the company they create.
                'is_superadmin' => true,
            ]);

            $user->assignRole(Role::findOrCreate('pending_company_setup', 'web'));

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect($this->redirectTo);
    }
}
