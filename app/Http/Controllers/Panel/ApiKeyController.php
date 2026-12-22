<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Services\ApiKey\ApiKeyService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ApiKeyController extends Controller
{
    public function __construct(protected ApiKeyService $keys) {}

    public function index(Request $request)
    {
        $company = $request->attributes->get('company');

        return Inertia::render('ApiKeys', [
            'keys' => ApiKey::query()->with('creator:id,name')->latest()->get()->map(fn (ApiKey $k) => [
                'id' => $k->id,
                'name' => $k->name,
                'prefix' => $k->key_prefix,
                'permissions' => collect($k->permissions ?? [])->map(fn ($p) => $p === '*' ? 'Full access' : (ApiKeyService::PERMISSION_LABELS[$p] ?? $p))->values(),
                'active' => (bool) $k->is_active,
                'last_used_at' => $k->last_used_at?->toIso8601String(),
                'expires_at' => $k->expires_at?->toIso8601String(),
                'creator' => $k->creator?->name,
            ]),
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
        ]);
        $ips = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) ($data['allowed_ips'] ?? '')))));

        $result = $this->keys->generate(
            $request->attributes->get('company'),
            $request->user(),
            $data['name'],
            ($data['full_access'] ?? false) ? ['*'] : array_values($data['permissions'] ?? []),
            $data['expires_in_days'] ?? null,
            $ips,
        );

        return back()->with('new_api_key', $result['plain_text_key']);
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
