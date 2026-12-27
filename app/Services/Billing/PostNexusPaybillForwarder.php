<?php

namespace App\Services\Billing;

use App\Jobs\ForwardPaybillToPostNexusJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PostNexus plans are paid on the same PayBill. Payments whose account number
 * starts with PN belong to PostNexus: WatNexus passes them on, signed, and
 * records nothing about them itself.
 */
class PostNexusPaybillForwarder
{
    public function enabled(): bool
    {
        return filled(config('services.postnexus.paybill_url')) && filled(config('services.postnexus.paybill_secret'));
    }

    /** True for PostNexus account numbers, e.g. PN7K3QX#BUSINESS (case and spaces ignored). */
    public function isPostNexusAccount(?string $account): bool
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $account));
        $prefix = strtoupper((string) config('services.postnexus.account_prefix', 'PN'));

        return $prefix !== '' && str_starts_with($clean, $prefix);
    }

    /** Send it now; if PostNexus doesn't take it, queue retries. */
    public function forward(array $payload): void
    {
        if (! $this->enabled()) {
            // Never happens for accepted payments (validation rejects PN accounts while this is off), but keep the record.
            Log::error('PostNexus PayBill payment received but forwarding is not set up', ['payload' => $payload]);

            return;
        }

        try {
            if ($this->send($payload)) {
                return;
            }
        } catch (\Throwable $e) {
            Log::warning('PostNexus PayBill forward failed, will retry', ['receipt' => $payload['TransID'] ?? null, 'error' => $e->getMessage()]);
        }

        ForwardPaybillToPostNexusJob::dispatch($payload);
    }

    /** POST the Safaricom confirmation as it came, signed: X-PostNexus-Signature = HMAC_SHA256("{timestamp}.{body}", secret). */
    public function send(array $payload): bool
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();

        $response = Http::timeout(10)
            ->withHeaders([
                'X-PostNexus-Timestamp' => $timestamp,
                'X-PostNexus-Signature' => hash_hmac('sha256', $timestamp.'.'.$body, (string) config('services.postnexus.paybill_secret')),
            ])
            ->withBody($body, 'application/json')
            ->post((string) config('services.postnexus.paybill_url'));

        if (! $response->successful()) {
            Log::warning('PostNexus did not accept a forwarded PayBill payment', ['receipt' => $payload['TransID'] ?? null, 'status' => $response->status()]);
        }

        return $response->successful();
    }
}
