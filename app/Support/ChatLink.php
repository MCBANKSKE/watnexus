<?php

namespace App\Support;

use App\Models\WhatsAppPhoneNumber;

/**
 * "Click to chat" links (wa.me) and QR codes for a company's number.
 * Customers who message first open WhatsApp's 24-hour window, so the
 * business can reply freely without a template.
 */
class ChatLink
{
    public static function url(WhatsAppPhoneNumber|string $number, ?string $text = null): string
    {
        $digits = preg_replace('/\D+/', '', $number instanceof WhatsAppPhoneNumber ? (string) $number->phone_number : $number);

        return 'https://wa.me/'.$digits.(filled($text) ? '?text='.rawurlencode($text) : '');
    }

    /** SVG data URI of a QR code for $url, or null if the QR library is missing. */
    public static function qrDataUri(string $url): ?string
    {
        if (! class_exists(\chillerlan\QRCode\QRCode::class)) {
            return null;
        }

        try {
            $options = new \chillerlan\QRCode\QROptions([
                'outputType' => 'svg',
                'outputBase64' => true,
                'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
                'addQuietzone' => true,
                'drawLightModules' => false,
                'svgAddXmlHeader' => true,
            ]);

            return (new \chillerlan\QRCode\QRCode($options))->render($url);
        } catch (\Throwable) {
            return null;
        }
    }
}
