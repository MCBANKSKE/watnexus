<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Profile\BusinessProfileService;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/** The WhatsApp Business profile customers see: photo, about, description, category, address, email, websites. */
class BusinessProfileController extends Controller
{
    public static function isPermissionError(string $message): bool
    {
        return (bool) preg_match('/\(#(10|200|3)\)|does not have permission/i', $message);
    }

    public function edit(Request $request, BusinessProfileService $service)
    {
        $numbers = WhatsAppPhoneNumber::query()->where('status', 'connected')->orderByDesc('is_default')->get();
        $number = $numbers->firstWhere('id', $request->integer('number')) ?? $numbers->first();
        $profile = [];
        $error = null;

        if ($number) {
            try {
                $profile = $service->get($number);
            } catch (RuntimeException|HttpClientException $e) {
                report($e);
                $error = ['message' => $e instanceof HttpClientException ? 'WhatsApp could not be reached.' : $e->getMessage(), 'permission' => static::isPermissionError($e->getMessage())];
                $profile = $number->metadata['business_profile'] ?? [];
            }
        }

        return Inertia::render('BusinessProfile', [
            'numbers' => $numbers->map(fn ($n) => ['value' => $n->id, 'label' => $n->label.($n->is_default ? ' — default' : '')]),
            'number' => $number ? ['id' => $number->id, 'display_name' => $number->display_name, 'phone_number' => $number->phone_number] : null,
            'profile' => [
                'about' => $profile['about'] ?? '',
                'vertical' => $profile['vertical'] ?? null,
                'description' => $profile['description'] ?? '',
                'address' => $profile['address'] ?? '',
                'email' => $profile['email'] ?? '',
                'website_1' => $profile['websites'][0] ?? '',
                'website_2' => $profile['websites'][1] ?? '',
                'photo_url' => $profile['profile_picture_url'] ?? null,
            ],
            'error' => $error,
            'verticals' => collect(BusinessProfileService::VERTICALS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'limits' => BusinessProfileService::LIMITS,
        ]);
    }

    public function update(Request $request, BusinessProfileService $service)
    {
        $limits = BusinessProfileService::LIMITS;
        $data = $request->validate([
            'number' => ['required', 'integer'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png', 'max:5120'],
            'about' => ['nullable', 'string', 'max:'.$limits['about']],
            'vertical' => ['nullable', 'string'],
            'description' => ['nullable', 'string', 'max:'.$limits['description']],
            'address' => ['nullable', 'string', 'max:'.$limits['address']],
            'email' => ['nullable', 'email', 'max:'.$limits['email']],
            'website_1' => ['nullable', 'url', 'max:'.$limits['website']],
            'website_2' => ['nullable', 'url', 'max:'.$limits['website']],
        ]);
        $number = WhatsAppPhoneNumber::query()->where('status', 'connected')->findOrFail($data['number']);
        $photo = $request->file('photo');

        try {
            $service->update($number, [
                'about' => $data['about'] ?? null,
                'vertical' => $data['vertical'] ?? null,
                'description' => $data['description'] ?? null,
                'address' => $data['address'] ?? null,
                'email' => $data['email'] ?? null,
                'websites' => [$data['website_1'] ?? null, $data['website_2'] ?? null],
            ], $photo?->getRealPath(), $photo?->getMimeType());
        } catch (RuntimeException|HttpClientException $e) {
            report($e);

            return back()->with('error', 'Profile not updated: '.match (true) {
                $e instanceof HttpClientException => 'WhatsApp could not be reached. Try again in a moment.',
                static::isPermissionError($e->getMessage()) => 'WhatsApp refused: this connection is not allowed to manage the business profile. Reconnect WhatsApp and grant "Manage WhatsApp Business accounts" (full control).',
                default => $e->getMessage(),
            });
        }

        return back()->with('success', 'Business profile updated. Customers see the changes in WhatsApp within a few minutes.');
    }
}
