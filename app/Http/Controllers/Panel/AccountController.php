<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Account\AccountDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/** Account settings: profile, password and permanent account deletion. */
class AccountController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();
        $company = $request->attributes->get('company');
        $others = $company ? DB::table('company_user')->where('company_id', $company->id)->where('user_id', '!=', $user->id)->count() : 0;

        return Inertia::render('Account', [
            'user' => ['name' => $user->name, 'email' => $user->email],
            'company' => $company?->name,
            'otherMembers' => $others,
            'counts' => $company && $others === 0 ? [
                'WhatsApp numbers' => WhatsAppPhoneNumber::query()->count(),
                'Contacts' => Contact::query()->count(),
                'Campaigns' => Campaign::query()->count(),
                'Messages' => Message::query()->count(),
            ] : [],
        ]);
    }

    public function profile(Request $request)
    {
        $request->user()->update($request->validate(['name' => ['required', 'string', 'max:255']]));

        return back()->with('success', 'Profile updated');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return back()->with('success', 'Password changed');
    }

    public function destroy(Request $request, AccountDeletionService $deletion)
    {
        $request->validate([
            'password' => ['required', 'current_password'],
            'confirmation' => ['required', 'in:DELETE'],
        ], ['confirmation.in' => 'Type DELETE in capital letters.']);

        $user = $request->user();
        // Log out first: logout() saves the remember token, which would re-insert the user row after deletion.
        Auth::logout();
        $deletion->delete($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Your account and data have been deleted.');
    }
}
