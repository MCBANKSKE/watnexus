<?php

namespace App\Services\WhatsApp\Profile;

use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use RuntimeException;

/**
 * Read and update the WhatsApp Business profile customers see for a
 * phone number: photo, about, description, address, email, websites
 * and business category.
 */
class BusinessProfileService
{
    use InteractsWithWhatsAppApi;

    public const FIELDS = 'about,address,description,email,profile_picture_url,websites,vertical';

    /**
     * Business categories accepted by Meta.
     *
     * @var array<string, string>
     */
    public const VERTICALS = [
        'OTHER' => 'Other',
        'AUTO' => 'Automotive',
        'BEAUTY' => 'Beauty, spa and salon',
        'APPAREL' => 'Clothing and apparel',
        'EDU' => 'Education',
        'ENTERTAIN' => 'Entertainment',
        'EVENT_PLAN' => 'Event planning and service',
        'FINANCE' => 'Finance and banking',
        'GROCERY' => 'Food and grocery',
        'GOVT' => 'Public service',
        'HOTEL' => 'Hotel and lodging',
        'HEALTH' => 'Medical and health',
        'NONPROFIT' => 'Non-profit',
        'PROF_SERVICES' => 'Professional services',
        'RETAIL' => 'Shopping and retail',
        'TRAVEL' => 'Travel and transportation',
        'RESTAURANT' => 'Restaurant',
    ];

    /** Meta's limits per field. */
    public const LIMITS = ['about' => 139, 'address' => 256, 'description' => 512, 'email' => 128, 'website' => 256];

    /**
     * @return array{about: ?string, address: ?string, description: ?string, email: ?string, profile_picture_url: ?string, websites: array<int, string>, vertical: ?string}
     */
    public function get(WhatsAppPhoneNumber $number): array
    {
        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->get($this->apiBaseUrl().'/'.$number->phone_number_id.'/whatsapp_business_profile', ['fields' => self::FIELDS]);

        $this->ensureSuccessful($response, 'Could not load the business profile');

        $profile = $response->json('data.0', []);

        $normalised = [
            'about' => $profile['about'] ?? null,
            'address' => $profile['address'] ?? null,
            'description' => $profile['description'] ?? null,
            'email' => $profile['email'] ?? null,
            'profile_picture_url' => $profile['profile_picture_url'] ?? null,
            'websites' => array_values($profile['websites'] ?? []),
            'vertical' => $profile['vertical'] ?? null,
        ];

        // Keep a copy so the page can still show it if Meta is unreachable.
        $number->forceFill(['metadata' => array_merge($number->metadata ?? [], [
            'business_profile' => $normalised,
            'business_profile_synced_at' => now()->toIso8601String(),
        ])])->saveQuietly();

        return $normalised;
    }

    /**
     * Update text fields and, optionally, the profile photo.
     *
     * @param  array{about?: ?string, address?: ?string, description?: ?string, email?: ?string, websites?: array<int, ?string>, vertical?: ?string}  $data
     */
    public function update(WhatsAppPhoneNumber $number, array $data, ?string $photoPath = null, ?string $photoMime = null): void
    {
        $payload = ['messaging_product' => 'whatsapp'];

        foreach (['about', 'address', 'description', 'email', 'vertical'] as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = (string) ($data[$field] ?? '');
            }
        }

        if (array_key_exists('websites', $data)) {
            $payload['websites'] = array_values(array_slice(array_filter(array_map('trim', $data['websites'] ?? [])), 0, 2));
        }

        if ($photoPath) {
            $payload['profile_picture_handle'] = $this->uploadPhoto($number, $photoPath, $photoMime ?: 'image/jpeg');
        }

        $response = $this->authenticatedHttp($this->accessTokenFor($number))
            ->post($this->apiBaseUrl().'/'.$number->phone_number_id.'/whatsapp_business_profile', $payload);

        $this->ensureSuccessful($response, 'WhatsApp did not accept the profile');
    }

    /**
     * Upload a photo with Meta's Resumable Upload API and return its handle.
     */
    public function uploadPhoto(WhatsAppPhoneNumber $number, string $path, string $mime): string
    {
        $appId = config('services.whatsapp.app_id');

        if (! $appId) {
            throw new RuntimeException('WHATSAPP_APP_ID is required to upload a profile photo.');
        }

        if (! is_readable($path)) {
            throw new RuntimeException('The photo could not be read.');
        }

        $token = $this->accessTokenFor($number);
        $bytes = (string) file_get_contents($path);

        // 1. Start an upload session.
        $session = $this->apiHttp()->withToken($token)->post(
            $this->apiBaseUrl().'/'.$appId.'/uploads?'.http_build_query([
                'file_name' => basename($path),
                'file_length' => strlen($bytes),
                'file_type' => $mime,
            ])
        );
        $this->ensureSuccessful($session, 'Could not start the photo upload');

        $sessionId = $session->json('id');

        if (! $sessionId) {
            throw new RuntimeException('Meta did not return an upload session.');
        }

        // 2. Send the bytes; Meta returns a handle.
        $upload = $this->apiHttp()
            ->withHeaders(['Authorization' => 'OAuth '.$token, 'file_offset' => '0'])
            ->withBody($bytes, $mime)
            ->post($this->apiBaseUrl().'/'.$sessionId);
        $this->ensureSuccessful($upload, 'Could not upload the photo');

        $handle = $upload->json('h');

        if (! $handle) {
            throw new RuntimeException('Meta did not return a handle for the photo.');
        }

        return $handle;
    }
}
