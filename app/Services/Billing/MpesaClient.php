<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin client for Safaricom's Daraja API: OAuth, STK Push (Lipa na M-Pesa
 * Online), STK status query and C2B URL registration.
 */
class MpesaClient
{
    public function baseUrl(): string
    {
        return config('services.mpesa.environment') === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    public function shortcode(): string
    {
        return (string) config('services.mpesa.shortcode');
    }

    public function isConfigured(): bool
    {
        return filled(config('services.mpesa.consumer_key'))
            && filled(config('services.mpesa.consumer_secret'))
            && filled($this->shortcode())
            && filled(config('services.mpesa.passkey'));
    }

    /** Secret path segment that Safaricom's callbacks must carry. */
    public static function callbackToken(): string
    {
        return (string) (config('services.mpesa.callback_token')
            ?: substr(hash_hmac('sha256', 'mpesa-callback', (string) config('app.key')), 0, 32));
    }

    public function accessToken(): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('M-Pesa payments are not set up yet. Please contact support.');
        }

        return Cache::remember($this->tokenCacheKey(), now()->addMinutes(50), function () {
            $response = Http::timeout(20)
                ->withBasicAuth(config('services.mpesa.consumer_key'), config('services.mpesa.consumer_secret'))
                ->get($this->baseUrl().'/oauth/v1/generate', ['grant_type' => 'client_credentials']);

            $token = $response->json('access_token');

            if (! $response->successful() || ! $token) {
                throw new RuntimeException('Could not connect to M-Pesa. Please try again in a moment.');
            }

            return $token;
        });
    }

    protected function tokenCacheKey(): string
    {
        return 'mpesa:token:'.md5(config('services.mpesa.consumer_key').$this->baseUrl());
    }

    /** Drop the cached token, e.g. after products were added to the Daraja app. */
    public function forgetToken(): void
    {
        Cache::forget($this->tokenCacheKey());
    }

    protected function http(): PendingRequest
    {
        return Http::timeout(30)->acceptJson()->withToken($this->accessToken());
    }

    /** @return array{0: string, 1: string} password, timestamp */
    protected function password(): array
    {
        $timestamp = now('Africa/Nairobi')->format('YmdHis');

        return [base64_encode($this->shortcode().config('services.mpesa.passkey').$timestamp), $timestamp];
    }

    /**
     * Send a PIN prompt to the customer's phone (Paybill: CustomerPayBillOnline).
     *
     * @return array{MerchantRequestID: string, CheckoutRequestID: string, CustomerMessage?: string}
     */
    public function stkPush(string $phone, int $amount, string $accountReference, string $description, string $callbackUrl): array
    {
        [$password, $timestamp] = $this->password();

        $response = $this->http()->post($this->baseUrl().'/mpesa/stkpush/v1/processrequest', [
            'BusinessShortCode' => $this->shortcode(),
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => $amount,
            'PartyA' => $phone,
            'PartyB' => $this->shortcode(),
            'PhoneNumber' => $phone,
            'CallBackURL' => $callbackUrl,
            'AccountReference' => substr($accountReference, 0, 12),
            'TransactionDesc' => substr($description, 0, 13),
        ]);

        if (! $response->successful() || (string) $response->json('ResponseCode') !== '0') {
            throw new RuntimeException('M-Pesa could not send the prompt: '.$this->errorMessage($response));
        }

        return $response->json();
    }

    /**
     * Ask Safaricom for the result of an STK Push.
     *
     * @return array{state: 'paid'|'failed'|'cancelled'|'pending', code: ?string, description: ?string}
     */
    public function stkQuery(string $checkoutRequestId): array
    {
        [$password, $timestamp] = $this->password();

        $response = $this->http()->post($this->baseUrl().'/mpesa/stkpushquery/v1/query', [
            'BusinessShortCode' => $this->shortcode(),
            'Password' => $password,
            'Timestamp' => $timestamp,
            'CheckoutRequestID' => $checkoutRequestId,
        ]);

        $code = $response->json('ResultCode');

        // Still waiting for the customer (errorCode 500.001.1001) or Safaricom is busy.
        if ($code === null) {
            return ['state' => 'pending', 'code' => $response->json('errorCode'), 'description' => $response->json('errorMessage')];
        }

        return [
            'state' => self::stateForResultCode((string) $code),
            'code' => (string) $code,
            'description' => $response->json('ResultDesc'),
        ];
    }

    /** Register the Paybill confirmation/validation URLs with Safaricom. */
    public function registerC2bUrls(string $confirmationUrl, string $validationUrl, ?string $version = null): array
    {
        $version ??= config('services.mpesa.c2b_version', 'v1');
        $version = $version === 'v2' ? 'v2' : 'v1';

        $send = fn () => $this->http()->post($this->baseUrl()."/mpesa/c2b/{$version}/registerurl", [
            'ShortCode' => $this->shortcode(),
            'ResponseType' => 'Completed',
            'ConfirmationURL' => $confirmationUrl,
            'ValidationURL' => $validationUrl,
        ]);

        $response = $send();

        // A cached token from before the app got the C2B product: retry with a fresh one.
        if (self::isInvalidToken($response)) {
            $this->forgetToken();
            $response = $send();
        }

        if (! $response->successful()) {
            if (self::isInvalidToken($response)) {
                throw new InvalidMpesaTokenException('Safaricom rejected the URL registration ('.$version.'): '.$this->errorMessage($response));
            }

            throw new RuntimeException('Safaricom rejected the URL registration: '.$this->errorMessage($response));
        }

        return $response->json() ?? [];
    }

    public static function isInvalidToken(Response $response): bool
    {
        return $response->status() === 401 || str_contains(strtolower((string) $response->json('errorMessage')), 'invalid access token');
    }

    /** Map Daraja ResultCodes to payment states. */
    public static function stateForResultCode(string $code): string
    {
        return match ($code) {
            '0' => 'paid',
            '1032' => 'cancelled', // cancelled by the customer
            default => 'failed',   // 1 insufficient funds, 1037 timeout, 2001 wrong PIN, ...
        };
    }

    protected function errorMessage(Response $response): string
    {
        return (string) ($response->json('errorMessage') ?? $response->json('ResponseDescription') ?? $response->json('CustomerMessage') ?? 'HTTP '.$response->status());
    }
}
