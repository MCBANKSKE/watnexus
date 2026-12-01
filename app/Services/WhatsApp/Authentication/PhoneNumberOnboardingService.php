<?php

namespace App\Services\WhatsApp\Authentication;

use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use RuntimeException;

/**
 * Add a new phone number to a connected WhatsApp Business Account
 * and bring it live on the Cloud API:
 *
 *   add  -> request_code (SMS/voice) -> verify_code -> register (PIN)
 */
class PhoneNumberOnboardingService
{
    use InteractsWithWhatsAppApi;

    /**
     * Create the phone number under the WABA.
     */
    public function add(
        WhatsAppAccount $account,
        string $countryCode,
        string $phoneNumber,
        string $verifiedName
    ): WhatsAppPhoneNumber {
        $countryCode = preg_replace('/\D+/', '', $countryCode);
        $phoneNumber = preg_replace('/\D+/', '', $phoneNumber);

        if ($countryCode === '' || $phoneNumber === '') {
            throw new RuntimeException('A valid country code and phone number are required.');
        }

        $response = $this->authenticatedHttp($account->access_token)
            ->post($this->apiBaseUrl().'/'.$account->business_account_id.'/phone_numbers', [
                'cc' => $countryCode,
                'phone_number' => $phoneNumber,
                'verified_name' => $verifiedName,
            ]);

        $this->ensureSuccessful($response, 'Meta rejected the phone number');

        return WhatsAppPhoneNumber::create([
            'company_id' => $account->company_id,
            'whatsapp_account_id' => $account->id,
            'phone_number_id' => (string) $response->json('id'),
            'phone_number' => '+'.$countryCode.' '.$phoneNumber,
            'display_name' => $verifiedName,
            'country_code' => $countryCode,
            'status' => 'pending',
            'code_verification_status' => 'NOT_VERIFIED',
        ]);
    }

    /**
     * Ask Meta to send a verification code by SMS or voice call.
     */
    public function requestCode(WhatsAppPhoneNumber $number, string $method = 'SMS', string $language = 'en_US'): void
    {
        $method = strtoupper($method) === 'VOICE' ? 'VOICE' : 'SMS';

        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->post($this->apiBaseUrl().'/'.$number->phone_number_id.'/request_code', [
                'code_method' => $method,
                'language' => $language,
            ]);

        $this->ensureSuccessful($response, 'Could not send the verification code');
    }

    /**
     * Verify the code the business received.
     */
    public function verifyCode(WhatsAppPhoneNumber $number, string $code): void
    {
        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->post($this->apiBaseUrl().'/'.$number->phone_number_id.'/verify_code', [
                'code' => preg_replace('/\D+/', '', $code),
            ]);

        $this->ensureSuccessful($response, 'The verification code was not accepted');

        $number->update(['code_verification_status' => 'VERIFIED']);
    }

    /**
     * Register the number for Cloud API messaging using a 6-digit
     * two-step verification PIN (generated and stored encrypted when
     * not supplied).
     */
    public function register(WhatsAppPhoneNumber $number, ?string $pin = null): void
    {
        $pin = $pin ?: ($number->pin ?: str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT));

        if (! preg_match('/^\d{6}$/', $pin)) {
            throw new RuntimeException('The two-step verification PIN must be exactly 6 digits.');
        }

        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->post($this->apiBaseUrl().'/'.$number->phone_number_id.'/register', [
                'messaging_product' => 'whatsapp',
                'pin' => $pin,
            ]);

        $this->ensureSuccessful($response, 'Could not register the phone number on WhatsApp');

        $number->update([
            'pin' => $pin,
            'status' => 'connected',
            'registered_at' => now(),
        ]);

        // Make it the default sender if the company has none yet.
        $hasDefault = WhatsAppPhoneNumber::withoutGlobalScopes()
            ->where('company_id', $number->company_id)
            ->where('is_default', true)
            ->exists();

        if (! $hasDefault) {
            $number->update(['is_default' => true]);
        }
    }

    /**
     * Remove the number from the Cloud API (it stays in the WABA).
     */
    public function deregister(WhatsAppPhoneNumber $number): void
    {
        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->post($this->apiBaseUrl().'/'.$number->phone_number_id.'/deregister');

        $this->ensureSuccessful($response, 'Could not deregister the phone number');

        $number->update(['status' => 'disconnected', 'is_default' => false]);
    }
}
