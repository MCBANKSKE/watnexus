<?php

namespace App\Services\Otp;

use App\Models\OtpVerification;
use App\Support\Phone;

/**
 * Verify a submitted OTP code. Lookups are scoped to the API key's
 * company by the CompanyScope.
 */
class VerifyOtpService
{
    /**
     * @return array{valid: bool, status: string, attempts_remaining: int}
     */
    public function check(?string $reference, ?string $phone, string $code): array
    {
        $query = OtpVerification::query();

        $verification = $reference
            ? $query->where('reference', $reference)->first()
            : $query->where('phone', Phone::normalize($phone))->latest('id')->first();

        if (! $verification) {
            return ['valid' => false, 'status' => 'not_found', 'attempts_remaining' => 0];
        }

        $valid = $verification->verifyCode(trim($code));
        $verification->refresh();

        return [
            'valid' => $valid,
            'status' => $verification->isExpired() && ! $valid && $verification->status === 'pending' ? 'expired' : $verification->status,
            'attempts_remaining' => max(0, $verification->max_attempts - $verification->attempts),
        ];
    }

    /**
     * Backwards compatible boolean check by reference.
     */
    public function handle(string $reference, string $code): bool
    {
        return $this->check($reference, null, $code)['valid'];
    }
}
