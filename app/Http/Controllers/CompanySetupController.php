<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

class CompanySetupController extends Controller
{
    public function showCompanySetupForm()
    {
        $user = Auth::user();

        if (! $user->needsCompanySetup()) {
            return redirect('/admin')->with('info', 'You already have a company configured.');
        }

        $countries = Country::orderBy('name')->get();

        return view('company-setup', compact('countries', 'user'));
    }

    /**
     * Create the company, attach the current user as its admin and
     * promote them from "pending_company_setup" to "admin".
     */
    public function storeCompanySetup(Request $request)
    {
        $user = Auth::user();

        if (! $user->needsCompanySetup()) {
            return redirect('/admin')->with('info', 'You already have a company configured.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'website' => ['nullable', 'url', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:255'],
            'logo_path' => ['nullable', 'image', 'max:2048'],
            'address' => ['nullable', 'string', 'max:500'],
            'country_id' => ['nullable', 'exists:countries,id'],
            'city_id' => ['nullable', 'exists:cities,id'],
            'currency_id' => ['nullable', 'exists:countries,id'],
            'timezone' => ['nullable', 'timezone'],
        ]);

        try {
            DB::transaction(function () use ($request, $validated, $user) {
                $logoPath = null;

                if ($request->hasFile('logo_path') && $request->file('logo_path')->isValid()) {
                    $logoPath = $request->file('logo_path')->store('company-logos', 'public');
                }

                $company = Company::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'phone' => $validated['phone'] ?? null,
                    'website' => $validated['website'] ?? null,
                    'registration_number' => $validated['registration_number'] ?? null,
                    'tax_number' => $validated['tax_number'] ?? null,
                    'logo' => $logoPath,
                    'address' => $validated['address'] ?? null,
                    'country_id' => $validated['country_id'] ?? null,
                    'city_id' => $validated['city_id'] ?? null,
                    'currency_id' => $validated['currency_id'] ?? null,
                    'timezone' => $validated['timezone'] ?? config('app.timezone', 'UTC'),
                    'status' => 'active',
                ]);

                $user->attachToCompany($company, 'admin');

                // The account owner administers the company.
                $user->forceFill(['is_superadmin' => true])->save();
                if ($user->hasRole('pending_company_setup')) {
                    $user->removeRole('pending_company_setup');
                }
                $user->assignRole([
                    Role::findOrCreate('admin', 'web'),
                    Role::findOrCreate('company_admin', 'web'),
                ]);
            });
        } catch (\Throwable $e) {
            Log::error('Company setup failed', ['user' => $user->id, 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'There was an error setting up your company. Please try again.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();

            return redirect()->route('verification.notice')->with('status', 'verification-link-sent');
        }

        return redirect('/admin')->with('success', 'Company setup completed! Next step: connect your WhatsApp number.');
    }
}
