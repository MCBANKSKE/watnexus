<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Sign in to the mobile app with the same email and password as the web
 * dashboard. Each device gets its own token, revoked on sign out.
 */
class AuthController extends MobileController
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return ApiResponse::error('Wrong email or password.', 422, ['email' => ['Wrong email or password.']]);
        }

        $company = $user->activeCompany();

        if (! $company) {
            return ApiResponse::error(
                $user->hasDisabledMembership()
                    ? 'Your access has been turned off. Ask your company admin to turn it back on.'
                    : 'This account is not part of a company yet. Finish setting up on the website first.',
                403
            );
        }

        $token = $user->createToken(
            'mobile:'.trim($data['device_name'] ?? 'WatNexus app'),
            ['mobile']
        )->plainTextToken;

        return ApiResponse::data(
            array_merge(['token' => $token], $this->profile($user, $company)),
            'Signed in.'
        );
    }

    public function me(Request $request)
    {
        return ApiResponse::data($this->profile($request->user(), $this->company($request)));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::message('Signed out.');
    }

    protected function profile(User $user, $company): array
    {
        return [
            'user' => static::user($user, $company),
            'company' => static::companySummary($company),
            'companies' => $user->companies()
                ->wherePivot('is_active', true)
                ->orderBy('companies.id')
                ->get()
                ->map(fn ($c) => static::companySummary($c))
                ->values(),
        ];
    }
}
