<?php

namespace App\Services\WhatsApp\Authentication;

use App\Models\Company;
use App\Models\WhatsAppAccount;
use RuntimeException;

/**
 * Redirect-based variant of Embedded Signup (Facebook Login for Business).
 *
 * Meta redirects back with ?code=...; the WABA IDs are discovered from
 * the token's granular scopes.
 */
class OAuthCallbackService
{
    public function __construct(
        protected EmbeddedSignupService $embeddedSignup
    ) {}

    /**
     * Handle OAuth callback and connect the shared WhatsApp account(s).
     */
    public function handle(string $code, Company $company): WhatsAppAccount
    {
        $result = $this->embeddedSignup->complete(
            $company,
            $code,
            redirectUri: route('whatsapp.oauth.callback'),
        );

        $account = $result['accounts'][0] ?? null;

        if (! $account) {
            throw new RuntimeException('No WhatsApp Business Account was connected.');
        }

        $account->update(['connection_method' => WhatsAppAccount::METHOD_OAUTH]);

        return $account;
    }

    /**
     * Business integration tokens from Embedded Signup do not expire and
     * cannot be refreshed; the business must reconnect if access is revoked.
     */
    public function refreshToken(WhatsAppAccount $account): string
    {
        throw new RuntimeException('This connection cannot be refreshed automatically. Please reconnect WhatsApp from the Connect page.');
    }
}
