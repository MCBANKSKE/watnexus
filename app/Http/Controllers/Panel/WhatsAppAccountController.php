<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Authentication\ConnectWhatsAppService;
use App\Services\WhatsApp\Authentication\EmbeddedSignupService;
use App\Services\WhatsApp\Authentication\PhoneNumberOnboardingService;
use App\Services\WhatsApp\Authentication\SyncWhatsAppPhoneNumbersService;
use App\Services\WhatsApp\Authentication\TestWhatsAppConnectionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use RuntimeException;

class WhatsAppAccountController extends Controller
{
    public function index()
    {
        return Inertia::render('WhatsAppAccounts/Index', [
            'accounts' => WhatsAppAccount::query()->with(['phoneNumbers' => fn ($q) => $q->orderByDesc('is_default')])->latest()->get()
                ->map(fn (WhatsAppAccount $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'business_account_id' => $a->business_account_id,
                    'status' => $a->status,
                    'method' => $a->connection_method,
                    'token_expires_at' => $a->token_expires_at?->toIso8601String(),
                    'connected' => $a->isConnected(),
                    'created_at' => $a->created_at?->toIso8601String(),
                    'numbers' => $a->phoneNumbers->map(fn (WhatsAppPhoneNumber $n) => [
                        'id' => $n->id,
                        'phone_number' => $n->phone_number,
                        'display_name' => $n->display_name,
                        'name_status' => $n->name_status ? str($n->name_status)->replace('_', ' ')->lower()->toString() : null,
                        'status' => $n->status,
                        'is_default' => (bool) $n->is_default,
                        'quality_rating' => $n->quality_rating,
                        'messaging_limit' => $n->messaging_limit,
                        'phone_number_id' => $n->phone_number_id,
                        'code_verified' => strtoupper((string) $n->code_verification_status) === 'VERIFIED',
                    ]),
                ]),
        ]);
    }

    /** Manual setup with a system-user token. */
    public function store(Request $request, TestWhatsAppConnectionService $test, EmbeddedSignupService $signup, SyncWhatsAppPhoneNumbersService $sync)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'business_account_id' => ['required', 'string', 'max:255'],
            'access_token' => ['required', 'string', 'max:2000'],
            'token_expires_at' => ['nullable', 'date'],
        ], [], ['business_account_id' => 'WABA ID']);

        $account = WhatsAppAccount::create($data + [
            'company_id' => $request->attributes->get('company')->id,
            'connection_method' => WhatsAppAccount::METHOD_MANUAL,
            'status' => 'pending',
        ]);

        try {
            if (! $test->handle($account)) {
                return back()->with('warning', 'Meta rejected the request. The account remains pending; check the WABA ID and system-user token.');
            }
            $account->update(['status' => 'connected']);
            $warning = null;
            try {
                $signup->subscribeApp($account);
            } catch (RuntimeException $e) {
                $warning = ' Webhook subscription failed: '.$e->getMessage();
            }
            $numbers = $sync->handle($account);
        } catch (RuntimeException $e) {
            return back()->with('warning', 'The connection check could not run: '.$e->getMessage());
        }

        return back()->with($warning ? 'warning' : 'success', 'WhatsApp connected. '.count($numbers).' phone number(s) synced from Meta.'.$warning);
    }

    public function update(Request $request, WhatsAppAccount $account)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'business_account_id' => ['required', 'string', 'max:255'],
            'access_token' => ['nullable', 'string', 'max:2000'],
            'token_expires_at' => ['nullable', 'date'],
        ]);
        if (blank($data['access_token'] ?? null)) {
            unset($data['access_token']);
        }
        $account->update($data);

        return back()->with('success', 'Account saved');
    }

    public function destroy(WhatsAppAccount $account)
    {
        $account->delete();

        return back()->with('success', 'Account removed');
    }

    public function test(WhatsAppAccount $account, TestWhatsAppConnectionService $test)
    {
        return $test->handle($account)
            ? back()->with('success', 'Connection is working — the stored access token is valid.')
            : back()->with('error', 'Connection failed: Meta rejected the request. Check the WABA ID and access token.');
    }

    public function sync(WhatsAppAccount $account, SyncWhatsAppPhoneNumbersService $sync)
    {
        try {
            return back()->with('success', count($sync->handle($account)).' phone number(s) synced');
        } catch (RuntimeException $e) {
            return back()->with('error', 'Sync failed: '.$e->getMessage());
        }
    }

    public function disconnect(WhatsAppAccount $account, ConnectWhatsAppService $connect)
    {
        $connect->disconnect($account);

        return back()->with('warning', 'Account disconnected');
    }

    public function addNumber(Request $request, WhatsAppAccount $account, PhoneNumberOnboardingService $onboarding)
    {
        $data = $request->validate([
            'country_code' => ['required', 'regex:/^\d{1,4}$/'],
            'phone_number' => ['required', 'string', 'max:20'],
            'verified_name' => ['required', 'string', 'max:100'],
            'code_method' => ['required', Rule::in(['SMS', 'VOICE'])],
        ]);

        try {
            $number = $onboarding->add($account, $data['country_code'], $data['phone_number'], $data['verified_name']);
            $onboarding->requestCode($number, $data['code_method']);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Could not add the number: '.$e->getMessage());
        }

        return back()->with('success', 'Verification code sent. Enter it with “Verify & activate” on the new number.');
    }

    public function sendCode(Request $request, WhatsAppPhoneNumber $number, PhoneNumberOnboardingService $onboarding)
    {
        $method = $request->validate(['code_method' => ['required', Rule::in(['SMS', 'VOICE'])]])['code_method'];

        try {
            $onboarding->requestCode($number, $method);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Could not send the code: '.$e->getMessage());
        }

        return back()->with('success', 'Verification code sent');
    }

    public function verify(Request $request, WhatsAppPhoneNumber $number, PhoneNumberOnboardingService $onboarding, SyncWhatsAppPhoneNumbersService $sync)
    {
        $data = $request->validate(['code' => ['nullable', 'string', 'max:10'], 'pin' => ['nullable', 'regex:/^\d{6}$/']], [], ['pin' => 'PIN']);

        try {
            if (filled($data['code'] ?? null)) {
                $onboarding->verifyCode($number, $data['code']);
            }
            $onboarding->register($number, $data['pin'] ?? null);
            $sync->handle($number->whatsappAccount);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Activation failed: '.$e->getMessage());
        }

        return back()->with('success', 'Number is live — it can now send WhatsApp messages.');
    }

    public function deregister(WhatsAppPhoneNumber $number, PhoneNumberOnboardingService $onboarding)
    {
        try {
            $onboarding->deregister($number);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Could not deregister: '.$e->getMessage());
        }

        return back()->with('warning', 'Number deregistered');
    }
}
