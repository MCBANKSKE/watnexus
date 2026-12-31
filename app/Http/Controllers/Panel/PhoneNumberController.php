<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Billing\BillingService;
use App\Services\WhatsApp\Calling\CallService;
use App\Services\WhatsApp\Coexistence\CoexistenceSyncService;
use App\Support\ChatLink;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

class PhoneNumberController extends Controller
{
    public function index(Request $request, BillingService $billing)
    {
        $company = $request->attributes->get('company');
        $included = $company ? $billing->includedNumberIds($company) : [];

        $keyNames = ApiKey::query()->whereNotNull('whatsapp_phone_number_id')->get(['name', 'whatsapp_phone_number_id'])
            ->groupBy('whatsapp_phone_number_id')->map(fn ($keys) => $keys->pluck('name'));

        $numbers = WhatsAppPhoneNumber::query()->with('whatsappAccount:id,name')->withCount('conversations')
            ->orderByDesc('is_default')->orderBy('phone_number')->get()
            ->map(fn (WhatsAppPhoneNumber $n) => [
                'id' => $n->id,
                'label' => $n->label,
                'phone_number' => $n->phone_number,
                'display_name' => $n->display_name,
                'phone_number_id' => $n->phone_number_id,
                'status' => $n->status,
                'plan' => $n->status === 'connected' ? (in_array($n->id, $included, true) ? 'included' : 'paused') : null,
                'quality_rating' => $n->quality_rating,
                'messaging_limit' => $n->messaging_limit,
                'account' => $n->whatsappAccount?->name,
                'chats' => (int) $n->conversations_count,
                'is_default' => (bool) $n->is_default,
                // API keys set to send from this number instead of the default.
                'api_keys' => $keyNames->get($n->id, collect())->values(),
                'calling_enabled' => (bool) ($n->metadata['calling_enabled'] ?? false),
                'coexistence' => CoexistenceSyncService::isCoexistence($n),
                'app_sync' => static::syncLabel($n),
                'sync_note' => CoexistenceSyncService::isCoexistence($n) ? static::importDescription($n) : null,
            ]);

        return Inertia::render('PhoneNumbers/Index', ['numbers' => $numbers]);
    }

    public function chatLink(Request $request, WhatsAppPhoneNumber $number)
    {
        $company = $request->attributes->get('company');
        $greeting = 'Hi'.($company ? ' '.$company->name : '').', I\'d like to know more.';
        $withText = ChatLink::url($number, $greeting);

        return response()->json(['data' => [
            'plain' => ChatLink::url($number),
            'with_text' => $withText,
            'greeting' => $greeting,
            'qr' => ChatLink::qrDataUri($withText),
            'file' => 'whatsapp-qr-'.preg_replace('/\D+/', '', (string) $number->phone_number).'.svg',
        ]]);
    }

    public function calling(Request $request, WhatsAppPhoneNumber $number, CallService $calls)
    {
        $on = $request->boolean('enabled');

        try {
            $calls->enable($number, $on);
        } catch (RuntimeException $e) {
            return back()->with('error', static::callingError($e->getMessage(), $number));
        }

        return back()->with('success', $on
            ? 'WhatsApp calls are on for '.$number->label.'. Customers now see a call button; calls ring in WatNexus.'
            : 'WhatsApp calls are off for '.$number->label.'.');
    }

    /** Turn Meta's calling errors into a cause and a next step the business can act on. */
    public static function callingError(string $message, WhatsAppPhoneNumber $number): string
    {
        // (#141000) "not a valid Cloud API number": Meta won't treat this number as a Cloud API number for calling.
        if (str_contains($message, '141000') || str_contains(strtolower($message), 'not a valid cloud api number')) {
            if (CoexistenceSyncService::isCoexistence($number)) {
                return 'WhatsApp calls can\'t be turned on for '.$number->label.' because it is connected through the WhatsApp Business app (QR code). '
                    .'Meta only allows calls on numbers that run fully on the Cloud API. Calls to this number keep ringing on the phone. '
                    .'To take calls in WatNexus, connect a number through "Connect with Facebook" without the Business app.';
            }

            return 'Meta says '.$number->label.' is not a Cloud API number it can enable calls on. '
                .'This happens with Meta test numbers, numbers not yet registered (finish the PIN/registration step under WhatsApp accounts), '
                .'and countries where WhatsApp calling isn\'t available yet. ('.$message.')';
        }

        return $message.'. WhatsApp calling may not be available for this number or country yet.';
    }

    public function makeDefault(WhatsAppPhoneNumber $number)
    {
        WhatsAppPhoneNumber::query()->whereKeyNot($number->id)->update(['is_default' => false]);
        $number->update(['is_default' => true]);

        return back()->with('success', $number->label.' is now the default sender');
    }

    public function syncOldChats(WhatsAppPhoneNumber $number, CoexistenceSyncService $sync)
    {
        $r = $sync->syncOldChats($number);

        return back()->with(['success' => 'success', 'warning' => 'warning', 'info' => 'info'][$r['status']] ?? 'error', $r['title'].'. '.$r['body']);
    }

    public function destroy(WhatsAppPhoneNumber $number)
    {
        $number->delete();

        return back()->with('success', 'Number removed from WatNexus. It stays registered with WhatsApp.');
    }

    protected static function syncLabel(WhatsAppPhoneNumber $n): ?string
    {
        if (! CoexistenceSyncService::isCoexistence($n)) {
            return null;
        }
        $history = CoexistenceSyncService::state($n)['history'] ?? [];

        return match ($history['status'] ?? null) {
            'completed' => 'Imported '.number_format((int) ($history['messages'] ?? 0)).' messages',
            'importing' => 'Importing… '.(int) ($history['progress'] ?? 0).'%',
            'requested' => 'Waiting for the phone',
            'declined' => 'History not shared',
            'failed' => 'Import failed',
            default => 'Not imported',
        };
    }

    protected static function importDescription(WhatsAppPhoneNumber $n): string
    {
        $ends = CoexistenceSyncService::windowEndsAt($n);
        $state = CoexistenceSyncService::state($n);
        $lines = ['WatNexus asks WhatsApp for the chats on this number\'s WhatsApp Business app (up to 6 months) and its contacts. The phone owner approves sharing in the app. Messages you send from the phone app also show up here automatically.'];
        if ($ends) {
            $lines[] = $ends->isFuture()
                ? 'You can sync until '.$ends->timezone(config('app.timezone'))->format('j M Y, H:i').'.'
                : 'WhatsApp only shares old chats within 24 hours of connecting, and that time has passed. To sync, disconnect the number in the WhatsApp Business app and connect it again with the QR option.';
        } else {
            $lines[] = 'Meta only allows this within 24 hours of connecting.';
        }
        if ($contacts = $state['contacts']['contacts'] ?? null) {
            $lines[] = number_format($contacts).' contacts imported so far.';
        }
        if ($error = $state['history']['error'] ?? null) {
            $lines[] = 'Last error: '.$error;
        }

        return implode(' ', $lines);
    }
}
