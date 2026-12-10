<?php

namespace App\Services\WhatsApp\Authentication;

use App\Models\Company;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Complete Meta's WhatsApp Embedded Signup for a company.
 *
 * Flow (https://developers.facebook.com/docs/whatsapp/embedded-signup):
 *  1. The browser opens Meta's signup popup (FB.login with config_id).
 *  2. Meta returns a short-lived code plus (via postMessage) the
 *     WABA ID and phone number ID the business selected/created.
 *  3. We exchange the code for a business integration token, store the
 *     account, subscribe our app to its webhooks, sync the numbers and
 *     register the chosen number on the Cloud API.
 *
 * The same flow with featureType "whatsapp_business_app_onboarding"
 * (coexistence) links a number already used in the WhatsApp Business
 * app by scanning a QR code; such numbers must not be re-registered.
 */
class EmbeddedSignupService
{
    use InteractsWithWhatsAppApi;

    public function __construct(
        protected ConnectWhatsAppService $connect,
        protected SyncWhatsAppPhoneNumbersService $syncNumbers,
        protected PhoneNumberOnboardingService $onboarding,
    ) {}

    /**
     * @return array{accounts: array<int, WhatsAppAccount>, numbers: array<int, WhatsAppPhoneNumber>, warnings: array<int, string>}
     */
    public function complete(
        Company $company,
        string $code,
        ?string $wabaId = null,
        ?string $phoneNumberId = null,
        bool $coexistence = false,
        ?string $redirectUri = null,
    ): array {
        $token = $this->exchangeCode($code, $redirectUri);

        $wabaIds = array_values(array_unique(array_filter(
            $wabaId ? [$wabaId] : $this->discoverWabaIds($token['access_token'])
        )));

        if (empty($wabaIds)) {
            throw new RuntimeException('Meta did not share any WhatsApp Business Account. Please run the signup again and select an account.');
        }

        $accounts = [];
        $numbers = [];
        $warnings = [];

        foreach ($wabaIds as $id) {
            $details = $this->wabaDetails($id, $token['access_token']);

            $account = $this->connect->handle(
                $company,
                $id,
                $token['access_token'],
                $details['name'] ?? 'WhatsApp Business Account',
                isset($token['expires_in']) && $token['expires_in']
                    ? now()->addSeconds((int) $token['expires_in'])->toDateTimeString()
                    : null,
                [
                    'source' => $coexistence ? 'coexistence' : 'embedded_signup',
                    'waba' => $details,
                ],
                $coexistence ? WhatsAppAccount::METHOD_COEXISTENCE : WhatsAppAccount::METHOD_EMBEDDED_SIGNUP,
            );

            try {
                $this->subscribeApp($account);
            } catch (RuntimeException $e) {
                $warnings[] = $e->getMessage();
            }

            foreach ($this->syncNumbers->handle($account) as $number) {
                $numbers[] = $number;
            }

            $accounts[] = $account;
        }

        // Register the number picked during signup so it can send messages.
        // Coexistence numbers stay registered to the WhatsApp Business app.
        if ($phoneNumberId && ! $coexistence) {
            $number = collect($numbers)->firstWhere('phone_number_id', $phoneNumberId);

            if ($number && $number->status !== 'connected') {
                try {
                    $this->onboarding->register($number);
                } catch (RuntimeException $e) {
                    $warnings[] = $e->getMessage();
                }
            }
        }

        // WhatsApp Business app numbers: ask Meta for the app's contacts and
        // chat history now — it's only allowed within 24 hours of connecting.
        if ($coexistence) {
            foreach ($numbers as $number) {
                if (! $phoneNumberId || $number->phone_number_id === $phoneNumberId) {
                    array_push($warnings, ...\App\Services\WhatsApp\Coexistence\CoexistenceSyncService::startQuietly($number));
                }
            }
        }

        if ($warnings) {
            Log::warning('Embedded signup completed with warnings', [
                'company' => $company->id,
                'warnings' => $warnings,
            ]);
        }

        return compact('accounts', 'numbers', 'warnings');
    }

    /**
     * Exchange the signup code for a business integration access token.
     *
     * @return array{access_token: string, expires_in?: int|null}
     */
    public function exchangeCode(string $code, ?string $redirectUri = null): array
    {
        [$appId, $secret] = explode('|', $this->appAccessToken(), 2);

        $query = [
            'client_id' => $appId,
            'client_secret' => $secret,
            'code' => $code,
        ];

        // Required only for the redirect-based (non JS SDK) login flow.
        if ($redirectUri) {
            $query['redirect_uri'] = $redirectUri;
        }

        $response = $this->apiHttp()->get($this->apiBaseUrl().'/oauth/access_token', $query);

        $this->ensureSuccessful($response, 'Could not exchange the Meta authorization code');

        if (! $response->json('access_token')) {
            throw new RuntimeException('Meta did not return an access token.');
        }

        return $response->json();
    }

    /**
     * Find the WABA IDs the business granted us access to.
     *
     * @return array<int, string>
     */
    public function discoverWabaIds(string $accessToken): array
    {
        $response = $this->apiHttp()->get($this->apiBaseUrl().'/debug_token', [
            'input_token' => $accessToken,
            'access_token' => $this->appAccessToken(),
        ]);

        $this->ensureSuccessful($response, 'Could not inspect the Meta access token');

        foreach ($response->json('data.granular_scopes', []) as $scope) {
            if (($scope['scope'] ?? null) === 'whatsapp_business_management') {
                return array_map('strval', $scope['target_ids'] ?? []);
            }
        }

        return [];
    }

    /**
     * Subscribe our Meta app to the WABA so webhooks (statuses, inbound
     * messages) are delivered to this platform.
     */
    public function subscribeApp(WhatsAppAccount $account): void
    {
        $response = $this->authenticatedHttp($account->access_token)
            ->post($this->apiBaseUrl().'/'.$account->business_account_id.'/subscribed_apps');

        $this->ensureSuccessful($response, 'Could not subscribe to WhatsApp webhooks');
    }

    /**
     * @return array<string, mixed>
     */
    protected function wabaDetails(string $wabaId, string $accessToken): array
    {
        $response = $this->authenticatedHttp($accessToken)
            ->get($this->apiBaseUrl().'/'.$wabaId, [
                'fields' => 'id,name,currency,timezone_id,message_template_namespace',
            ]);

        return $response->successful() ? $response->json() : ['id' => $wabaId];
    }
}
