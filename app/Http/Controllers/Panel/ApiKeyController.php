<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\WhatsAppPhoneNumber;
use App\Services\ApiKey\ApiKeyService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ApiKeyController extends Controller
{
    public function __construct(protected ApiKeyService $keys) {}

    public function index(Request $request)
    {
        $company = $request->attributes->get('company');

        return Inertia::render('ApiKeys', [
            'keys' => ApiKey::query()->with(['creator:id,name', 'senderNumber:id,phone_number,display_name,status'])->latest()->get()->map(fn (ApiKey $k) => [
                'id' => $k->id,
                'sender_id' => $k->whatsapp_phone_number_id,
                'sender' => $k->senderNumber ? $k->senderNumber->phone_number.($k->senderNumber->status === 'connected' ? '' : ' (not connected, the default sender is used)') : null,
                'name' => $k->name,
                'prefix' => $k->key_prefix,
                'permissions' => collect($k->permissions ?? [])->map(fn ($p) => $p === '*' ? 'Full access' : (ApiKeyService::PERMISSION_LABELS[$p] ?? $p))->values(),
                'active' => (bool) $k->is_active,
                'last_used_at' => $k->last_used_at?->toIso8601String(),
                'expires_at' => $k->expires_at?->toIso8601String(),
                'creator' => $k->creator?->name,
            ]),
            'senderOptions' => $this->senderOptions(),
            'permissionOptions' => collect(ApiKeyService::PERMISSION_LABELS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'webhook' => ['url' => $company->settings['webhook']['url'] ?? '', 'secret' => $company->settings['webhook']['secret'] ?? Str::random(40)],
            'newKey' => session('new_api_key'),
            'docsUrl' => route('docs.index'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'full_access' => ['boolean'],
            'permissions' => ['required_unless:full_access,true', 'array'],
            'permissions.*' => [Rule::in(array_keys(ApiKeyService::PERMISSION_LABELS))],
            'allowed_ips' => ['nullable', 'string', 'max:2000'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'sender_id' => ['nullable', 'integer'],
        ]);
        $senderId = $this->ownNumberId($data['sender_id'] ?? null);
        $ips = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) ($data['allowed_ips'] ?? '')))));

        $result = $this->keys->generate(
            $request->attributes->get('company'),
            $request->user(),
            $data['name'],
            ($data['full_access'] ?? false) ? ['*'] : array_values($data['permissions'] ?? []),
            $data['expires_in_days'] ?? null,
            $ips,
        );
        $result['api_key']->update(['whatsapp_phone_number_id' => $senderId]);

        return back()->with('new_api_key', $result['plain_text_key']);
    }

    /**
     * Choose which number this key sends from when a request names none.
     */
    public function sender(Request $request, ApiKey $key)
    {
        $data = $request->validate(['sender_id' => ['nullable', 'integer']]);
        $key->update(['whatsapp_phone_number_id' => $this->ownNumberId($data['sender_id'] ?? null)]);

        return back()->with('success', $key->whatsapp_phone_number_id
            ? '“'.$key->name.'” now sends from '.$key->fresh()->senderNumber?->phone_number
            : '“'.$key->name.'” now sends from your default sender');
    }

    /** A connected number of this company, or null for "the default sender". */
    protected function ownNumberId(?int $id): ?int
    {
        if (! $id) {
            return null;
        }

        $number = WhatsAppPhoneNumber::query()->whereKey($id)->where('status', 'connected')->first();
        if (! $number) {
            throw ValidationException::withMessages(['sender_id' => 'Choose one of your connected numbers.']);
        }

        return $number->id;
    }

    /** @return Collection<int, array{value: int, label: string}> */
    protected function senderOptions()
    {
        return WhatsAppPhoneNumber::query()->with('whatsappAccount:id,name')->where('status', 'connected')
            ->orderByDesc('is_default')->orderBy('id')->get()
            ->map(fn (WhatsAppPhoneNumber $n) => [
                'value' => $n->id,
                'label' => trim($n->phone_number.' '.($n->display_name ? '· '.$n->display_name : '')).($n->is_default ? ' (default sender)' : ''),
                'account' => $n->whatsappAccount?->name,
            ]);
    }

    public function rotate(ApiKey $key)
    {
        return back()->with('new_api_key', $this->keys->rotate($key)['plain_text_key']);
    }

    public function toggle(ApiKey $key)
    {
        $key->is_active ? $this->keys->revoke($key) : $this->keys->restore($key);

        return back()->with('success', $key->fresh()->is_active ? 'Key restored' : 'Key revoked — it stops working immediately');
    }

    public function destroy(ApiKey $key)
    {
        $key->delete();

        return back()->with('success', 'Key deleted');
    }

    public function webhook(Request $request)
    {
        $data = $request->validate(['url' => ['nullable', 'url', 'max:2000'], 'secret' => ['required_with:url', 'nullable', 'string', 'max:255']]);
        $company = $request->attributes->get('company');
        $settings = $company->settings ?? [];
        $settings['webhook'] = array_filter(['url' => $data['url'] ?? null, 'secret' => $data['secret'] ?? null]);
        $company->update(['settings' => $settings]);

        return back()->with('success', 'Webhook settings saved');
    }
}
