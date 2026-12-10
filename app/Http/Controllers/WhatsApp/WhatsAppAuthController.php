<?php

namespace App\Http\Controllers\WhatsApp;

use App\Filament\Resources\WhatsAppAccounts\WhatsAppAccountResource;
use App\Http\Controllers\Controller;
use App\Services\WhatsApp\Authentication\EmbeddedSignupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Self-service WhatsApp onboarding for companies.
 */
class WhatsAppAuthController extends Controller
{
    public function __construct(
        protected EmbeddedSignupService $embeddedSignup
    ) {}

    /** Display the connection options. */
    public function show(Request $request)
    {
        $company = $request->user()->activeCompany();

        return view('whatsapp.connect', [
            'company' => $company,
            'accountsUrl' => WhatsAppAccountResource::getUrl('index', panel: 'admin'),
            'manualUrl' => WhatsAppAccountResource::getUrl('create', panel: 'admin'),
            'appId' => config('services.whatsapp.app_id'),
            'configId' => config('services.whatsapp.oauth_config_id'),
            'graphVersion' => config('services.whatsapp.graph_version', 'v27.0'),
            'embeddedSignupReady' => filled(config('services.whatsapp.app_id'))
                && filled(config('services.whatsapp.app_secret'))
                && filled(config('services.whatsapp.oauth_config_id')),
        ]);
    }

    /** Legacy entry point. */
    public function redirect()
    {
        return redirect()->route('whatsapp.connect');
    }

    /**
     * Finish Embedded Signup: the browser posts the code returned by
     * FB.login plus the WABA / phone number IDs from Meta's postMessage.
     */
    public function complete(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:2048'],
            'waba_id' => ['nullable', 'string', 'max:64'],
            'phone_number_id' => ['nullable', 'string', 'max:64'],
            'mode' => ['nullable', 'in:new,coexistence'],
        ]);

        $company = $request->user()->activeCompany();

        if (! $company) {
            return response()->json(['success' => false, 'message' => 'Create your company before connecting WhatsApp.'], 422);
        }

        try {
            $result = $this->embeddedSignup->complete(
                $company,
                $data['code'],
                $data['waba_id'] ?? null,
                $data['phone_number_id'] ?? null,
                ($data['mode'] ?? 'new') === 'coexistence',
            );
        } catch (Throwable $e) {
            Log::warning('Embedded signup failed', ['company' => $company->id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $connected = collect($result['numbers'])->where('status', 'connected')->count();

        \App\Support\MetaBilling::notifyNextStep();

        return response()->json([
            'success' => true,
            'message' => sprintf(
                'WhatsApp connected: %d account(s), %d phone number(s) (%d ready to send).',
                count($result['accounts']),
                count($result['numbers']),
                $connected
            ),
            'warnings' => $result['warnings'],
            'redirect' => WhatsAppAccountResource::getUrl('index', panel: 'admin'),
        ]);
    }
}
