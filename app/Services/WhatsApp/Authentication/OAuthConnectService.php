<?php

namespace App\Services\WhatsApp\Authentication;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class OAuthConnectService
{
    /**
     * Build the Facebook Login for Business URL (redirect variant of
     * Embedded Signup). When WHATSAPP_OAUTH_CONFIG_ID is set Meta shows
     * the WhatsApp onboarding screens configured for that configuration.
     */
    public function getAuthorizationUrl(string $state): string
    {
        $params = [
            'client_id' => config('services.whatsapp.app_id'),
            'redirect_uri' => route('whatsapp.oauth.callback'),
            'response_type' => 'code',
            'state' => $state,
        ];

        if ($configId = config('services.whatsapp.oauth_config_id')) {
            $params['config_id'] = $configId;
            $params['override_default_response_type'] = 'true';
        } else {
            $params['scope'] = 'whatsapp_business_management,whatsapp_business_messaging,business_management';
        }

        return 'https://www.facebook.com/'.config('services.whatsapp.graph_version', 'v23.0')
            .'/dialog/oauth?'.http_build_query($params);
    }

    /**
     * Generate an encrypted state parameter carrying the company context.
     *
     * The state is decrypted on callback to identify the company without
     * relying on the web session (Meta's redirect carries no auth token).
     */
    public function generateState(int $companyId): string
    {
        $payload = [
            'company_id' => $companyId,
            'nonce' => Str::uuid()->toString(),
            'expires_at' => now()->addMinutes(15)->getTimestamp(),
        ];

        return Crypt::encryptString(json_encode($payload));
    }

    /**
     * Decrypt and validate a state parameter from the OAuth callback.
     *
     * @return array{company_id: int}|null Null when the state is invalid,
     *                                    tampered with, or expired.
     */
    public function resolveState(string $state): ?array
    {
        try {
            $payload = json_decode(Crypt::decryptString($state), true);
        } catch (\Throwable) {
            return null;
        }

        if (
            ! is_array($payload)
            || ! isset($payload['company_id'], $payload['nonce'], $payload['expires_at'])
            || ! is_numeric($payload['company_id'])
            || ! is_numeric($payload['expires_at'])
            || $payload['expires_at'] < now()->getTimestamp()
        ) {
            return null;
        }

        return ['company_id' => (int) $payload['company_id']];
    }
}
