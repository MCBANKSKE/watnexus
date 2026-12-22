<?php

namespace App\Services\WhatsApp\Messaging;

use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use App\Support\Phone;
use RuntimeException;

/**
 * Send a plain text WhatsApp message.
 */
class SendTextMessageService
{
    use InteractsWithWhatsAppApi;

    /**
     * Send a text message to a customer.
     */
    public function handle(
        WhatsAppPhoneNumber $phoneNumber,
        string $to,
        string $body,
        bool $previewUrl = false
    ): array {
        $response = $this->authenticatedHttp(
            $this->accessTokenFor($phoneNumber)
        )->post(
            $this->apiBaseUrl().'/'.$phoneNumber->phone_number_id.'/messages',
            [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => Phone::normalize($to),
                'type' => 'text',
                'text' => [
                    'preview_url' => $previewUrl,
                    'body' => $body,
                ],
            ]
        );

        $this->ensureSuccessful($response, 'WhatsApp rejected the message');

        return $response->json();
    }

    /**
     * Send an interactive message (buttons, call permission request…).
     *
     * @param  array<string, mixed>  $interactive
     */
    public function interactive(WhatsAppPhoneNumber $phoneNumber, string $to, array $interactive): array
    {
        $response = $this->authenticatedHttp($this->accessTokenFor($phoneNumber))->post(
            $this->apiBaseUrl().'/'.$phoneNumber->phone_number_id.'/messages',
            [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => Phone::normalize($to),
                'type' => 'interactive',
                'interactive' => $interactive,
            ]
        );

        $this->ensureSuccessful($response, 'WhatsApp rejected the message');

        return $response->json();
    }
}
