<?php

namespace App\Services\WhatsApp\Concerns;

use App\Models\WhatsAppPhoneNumber;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Shared HTTP helpers for the WhatsApp Graph API.
 */
trait InteractsWithWhatsAppApi
{
    /**
     * Build the Graph API base URL using the configured version.
     */
    protected function apiBaseUrl(): string
    {
        return rtrim(config('services.whatsapp.api_url', 'https://graph.facebook.com'), '/')
            .'/'.config('services.whatsapp.graph_version', 'v27.0');
    }

    /**
     * Base HTTP client with JSON/timeout defaults.
     */
    protected function apiHttp(): PendingRequest
    {
        return Http::acceptJson()->timeout(20);
    }

    /**
     * HTTP client with the WhatsApp access token attached.
     */
    protected function authenticatedHttp(string $token): PendingRequest
    {
        return $this->apiHttp()->withToken($token);
    }

    /**
     * App access token ("{app-id}|{app-secret}") used for debug_token.
     */
    protected function appAccessToken(): string
    {
        $appId = config('services.whatsapp.app_id');
        $secret = config('services.whatsapp.app_secret');

        if (! $appId || ! $secret) {
            throw new RuntimeException('Meta App ID / App Secret are not configured (WHATSAPP_APP_ID, WHATSAPP_APP_SECRET).');
        }

        return $appId.'|'.$secret;
    }

    /**
     * Throw a readable exception when Meta returns an error.
     */
    protected function ensureSuccessful(Response $response, string $action): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $message = $response->json('error.error_user_msg')
            ?? $response->json('error.message')
            ?? $response->body();

        throw new RuntimeException($action.': '.$message, (int) ($response->json('error.code') ?? 0));
    }

    /**
     * Resolve the decrypted access token for a phone number's account.
     */
    protected function accessTokenFor(WhatsAppPhoneNumber $phoneNumber): string
    {
        $account = $phoneNumber->whatsappAccount()->withoutGlobalScopes()->first();

        $token = $account?->access_token;

        if (empty($token)) {
            throw new RuntimeException(
                'WhatsApp access token is missing for phone number '
                .$phoneNumber->phone_number_id.'.'
            );
        }

        return $token;
    }
}
