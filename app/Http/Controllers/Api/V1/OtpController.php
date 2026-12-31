<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\V1\GenerateOtpRequest;
use App\Http\Requests\Api\V1\VerifyOtpRequest;
use App\Services\Messaging\OutboundMessageService;
use App\Services\Otp\GenerateOtpService;
use App\Services\Otp\OtpDeliveryException;
use App\Services\Otp\OtpThrottledException;
use App\Services\Otp\VerifyOtpService;
use App\Support\ApiResponse;
use RuntimeException;

class OtpController extends ApiController
{
    /**
     * Generate a code and deliver it on WhatsApp.
     */
    public function generate(GenerateOtpRequest $request, GenerateOtpService $otp, OutboundMessageService $outbound)
    {
        $data = $request->validated();
        $company = $this->company($request);

        try {
            $sender = $outbound->resolveSender($company, $data['phone_number_id'] ?? null, $this->apiKey($request));

            $result = $otp->handle(
                $company,
                $data['to'],
                (int) ($data['length'] ?? 6),
                (int) ($data['expires_in_minutes'] ?? 5),
                null,
                $sender,
                $data['template_name'] ?? null,
                $data['variables'] ?? [],
                false,
                $data['language'] ?? null,
            );
        } catch (OtpThrottledException $e) {
            return ApiResponse::error($e->getMessage(), 429);
        } catch (OtpDeliveryException $e) {
            return ApiResponse::error('The code could not be delivered: '.$e->getMessage(), 502);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        $verification = $result['verification'];

        return ApiResponse::data([
            'reference' => $verification->reference,
            'to' => $verification->phone,
            'expires_at' => $verification->expires_at?->toIso8601String(),
            'message_id' => $result['message']?->id,
            'delivery_status' => $result['message']?->status,
        ], 'OTP sent.', 201);
    }

    /**
     * Verify a submitted code (by reference, or by the latest code sent to a number).
     */
    public function verify(VerifyOtpRequest $request, VerifyOtpService $verifier)
    {
        $data = $request->validated();

        $result = $verifier->check($data['reference'] ?? null, $data['to'] ?? null, $data['code']);

        if (! $result['valid']) {
            $message = match ($result['status']) {
                'not_found' => 'No OTP found for this reference.',
                'expired' => 'This code has expired. Request a new one.',
                'verified' => 'This code was already used.',
                'failed' => 'Too many wrong attempts. Request a new code.',
                'cancelled' => 'This code was replaced by a newer one.',
                default => 'Incorrect code.',
            };

            return ApiResponse::error($message, 400, [
                'status' => $result['status'],
                'attempts_remaining' => $result['attempts_remaining'],
            ]);
        }

        return ApiResponse::data(['verified' => true], 'OTP verified successfully.');
    }
}
