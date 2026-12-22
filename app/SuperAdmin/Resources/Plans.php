<?php

namespace App\SuperAdmin\Resources;

use App\Models\Plan;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class Plans extends Resource
{
    public string $title = 'Plans';

    public string $singular = 'Plan';

    public ?string $description = 'What companies pay for WatNexus.';

    public bool $creatable = true;

    public bool $hasDetail = false;

    public const LIMITS = ['messages_limit' => 'Messages', 'otp_limit' => 'OTPs', 'campaigns_limit' => 'Campaigns', 'contacts_limit' => 'Contacts', 'api_requests_limit' => 'API requests', 'users_limit' => 'Team members', 'whatsapp_numbers_limit' => 'WhatsApp numbers'];

    public function query(): Builder
    {
        return Plan::query()->withCount(['subscriptions as active_count' => fn ($q) => $q->whereIn('status', ['trialing', 'active'])]);
    }

    public function sort(Builder $q): void
    {
        $q->orderBy('sort_order')->orderBy('price');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('display_name', 'like', "%{$s}%"));
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Plan', 'type' => 'sub'],
            ['key' => 'price', 'label' => 'Price'],
            ['key' => 'numbers', 'label' => 'Numbers', 'class' => 'hidden md:table-cell'],
            ['key' => 'users', 'label' => 'Team', 'class' => 'hidden md:table-cell'],
            ['key' => 'contacts', 'label' => 'Contacts', 'class' => 'hidden lg:table-cell'],
            ['key' => 'subscribers', 'label' => 'Subscribers', 'type' => 'number'],
            ['key' => 'active', 'label' => 'Active', 'type' => 'bool'],
            ['key' => 'default', 'label' => 'Default', 'type' => 'bool'],
        ];
    }

    public function row(Model $p): array
    {
        $lim = fn ($v) => $v === null ? '∞' : number_format($v);

        return [
            'name' => $p->display_name, 'name_sub' => $p->name,
            'price' => $p->currency.' '.number_format((float) $p->price).' / '.($p->billing_interval === 'yearly' ? 'year' : 'month'),
            'numbers' => $lim($p->whatsapp_numbers_limit), 'users' => $lim($p->users_limit), 'contacts' => $lim($p->contacts_limit),
            'subscribers' => $p->active_count, 'active' => (bool) $p->is_active, 'default' => (bool) $p->is_default,
        ];
    }

    public function fields(?Model $p): ?array
    {
        $fields = [
            ['key' => 'name', 'label' => 'Code', 'required' => true, 'hint' => 'e.g. starter', 'value' => $p?->name],
            ['key' => 'display_name', 'label' => 'Display name', 'required' => true, 'value' => $p?->display_name],
            ['key' => 'billing_interval', 'label' => 'Billing interval', 'type' => 'select', 'options' => static::opts(['monthly' => 'Monthly', 'yearly' => 'Yearly']), 'value' => $p?->billing_interval ?? 'monthly'],
            ['key' => 'price', 'label' => 'Price', 'type' => 'number', 'required' => true, 'value' => $p ? (float) $p->price : 0],
            ['key' => 'currency', 'label' => 'Currency', 'value' => $p?->currency ?? 'KES'],
            ['key' => 'sort_order', 'label' => 'Sort order', 'type' => 'number', 'value' => $p?->sort_order ?? 0],
            ['key' => 'description', 'label' => 'Description', 'type' => 'textarea', 'wide' => true, 'value' => $p?->description],
            ['key' => 'is_active', 'label' => 'Available for sign-up', 'type' => 'toggle', 'value' => $p ? (bool) $p->is_active : true],
            ['key' => 'is_default', 'label' => 'Default plan for new companies', 'type' => 'toggle', 'value' => (bool) $p?->is_default],
            ['section' => 'Limits per billing period — leave empty for unlimited'],
        ];
        foreach (self::LIMITS as $key => $label) {
            $fields[] = ['key' => $key, 'label' => $label, 'type' => 'number', 'placeholder' => 'Unlimited', 'value' => $p?->{$key}];
        }
        $fields[] = ['key' => 'features', 'label' => 'Features (comma separated)', 'wide' => true, 'hint' => 'Shown on pricing. "savings: Save KES 5,000" sets the savings line.', 'value' => collect($p?->features ?? [])->map(fn ($v, $k) => is_string($k) ? "{$k}: {$v}" : $v)->implode(', ')];

        return $fields;
    }

    public function save(?Model $p, Request $request): Model
    {
        $rules = [
            'name' => ['required', 'alpha_dash', 'max:100', Rule::unique('plans', 'name')->ignore($p?->id)],
            'display_name' => ['required', 'string', 'max:255'],
            'billing_interval' => ['required', Rule::in(['monthly', 'yearly'])],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'sort_order' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'], 'is_default' => ['boolean'],
            'features' => ['nullable', 'string', 'max:2000'],
        ];
        foreach (array_keys(self::LIMITS) as $key) {
            $rules[$key] = ['nullable', 'integer', 'min:0'];
        }
        $data = $request->validate($rules);
        $features = [];
        foreach (array_filter(array_map('trim', explode(',', (string) ($data['features'] ?? '')))) as $item) {
            str_contains($item, ':') ? $features[trim(strtok($item, ':'))] = trim(substr($item, strpos($item, ':') + 1)) : $features[] = $item;
        }
        $data['features'] = $features;
        $data['sort_order'] ??= 0;

        $p ??= new Plan;
        $p->fill($data)->save();
        if ($p->is_default) {
            Plan::query()->whereKeyNot($p->id)->update(['is_default' => false]);
        }

        return $p;
    }
}
