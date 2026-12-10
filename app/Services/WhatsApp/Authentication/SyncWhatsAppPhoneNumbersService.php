<?php

namespace App\Services\WhatsApp\Authentication;

use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use RuntimeException;

/**
 * Pull the phone numbers registered under a WhatsApp Business
 * Account from Meta and upsert them into our database.
 */
class SyncWhatsAppPhoneNumbersService
{
    use InteractsWithWhatsAppApi;

    protected const FIELDS = 'id,display_phone_number,verified_name,quality_rating,messaging_limit_tier,status,code_verification_status,name_status,platform_type';

    /**
     * Fetch and persist the phone numbers for the given account.
     *
     * @return array<int, WhatsAppPhoneNumber>
     */
    public function handle(WhatsAppAccount $account): array
    {
        $data = $this->fetchPhoneNumbers($account);

        $saved = [];

        foreach ($data as $phone) {
            $number = WhatsAppPhoneNumber::withoutGlobalScope(CompanyScope::class)
                ->firstOrNew(['phone_number_id' => $phone['id']]);

            $number->fill([
                'company_id' => $account->company_id,
                'whatsapp_account_id' => $account->id,
                'phone_number' => $phone['display_phone_number'] ?? $number->phone_number ?? '',
                'display_name' => $phone['verified_name'] ?? $number->display_name,
                'status' => $this->mapStatus($phone, $number),
                'quality_rating' => $phone['quality_rating'] ?? null,
                'messaging_limit' => $phone['messaging_limit_tier'] ?? $phone['messaging_limit'] ?? null,
                'country_code' => $phone['country_code'] ?? $number->country_code,
                'code_verification_status' => $phone['code_verification_status'] ?? null,
                'name_status' => $phone['name_status'] ?? null,
                // Keep our own sync state (coexistence history/contacts) across refreshes.
                'metadata' => array_merge($phone, array_intersect_key($number->metadata ?? [], ['coexistence' => true])),
            ]);

            $number->save();
            $saved[] = $number;
        }

        // The first connected number becomes the company's default sender.
        $hasDefault = WhatsAppPhoneNumber::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $account->company_id)
            ->where('is_default', true)
            ->exists();

        if (! $hasDefault) {
            collect($saved)->first(fn (WhatsAppPhoneNumber $n) => $n->status === 'connected')
                ?->update(['is_default' => true]);
        }

        return $saved;
    }

    /**
     * Map Meta's number status onto our status enum.
     *
     * Meta reports CONNECTED once the number is registered for the Cloud API.
     */
    protected function mapStatus(array $phone, WhatsAppPhoneNumber $existing): string
    {
        $status = strtoupper((string) ($phone['status'] ?? ''));

        // Older API versions / test fixtures may omit the status field.
        if ($status === '') {
            return 'connected';
        }

        return match ($status) {
            'CONNECTED', 'MIGRATED' => 'connected',
            'PENDING', 'UNVERIFIED', 'NOT_VERIFIED', 'UNKNOWN' => 'pending',
            'BANNED', 'RESTRICTED', 'RATE_LIMITED', 'FLAGGED' => 'suspended',
            default => 'disconnected',
        };
    }

    /**
     * Retrieve the phone number list from Meta.
     */
    protected function fetchPhoneNumbers(WhatsAppAccount $account): array
    {
        if (! $account->access_token) {
            throw new RuntimeException('WhatsApp access token is missing.');
        }

        if (! $account->business_account_id) {
            throw new RuntimeException('WhatsApp Business Account ID is missing.');
        }

        $response = $this->authenticatedHttp($account->access_token)
            ->get(
                $this->apiBaseUrl().'/'.$account->business_account_id.'/phone_numbers',
                ['fields' => self::FIELDS]
            );

        $this->ensureSuccessful($response, 'Unable to retrieve WhatsApp phone numbers');

        return $response->json('data', []);
    }
}
