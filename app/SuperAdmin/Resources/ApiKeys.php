<?php

namespace App\SuperAdmin\Resources;

use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Services\ApiKey\ApiKeyService;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ApiKeys extends Resource
{
    public string $title = 'API keys';

    public string $singular = 'API key';

    public function query(): Builder
    {
        return ApiKey::query()->withoutGlobalScopes()->with('company:id,name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('key_prefix', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'active' => ['label' => 'Active', 'options' => ['1' => 'Active', '0' => 'Revoked'], 'apply' => fn ($q, $v) => $q->where('is_active', (bool) $v)],
            'company' => static::companyFilter(),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Key', 'type' => 'sub'],
            ['key' => 'prefix', 'label' => 'Prefix', 'type' => 'mono'],
            ['key' => 'permissions', 'label' => 'Permissions', 'class' => 'hidden lg:table-cell'],
            ['key' => 'active', 'label' => 'Active', 'type' => 'bool'],
            ['key' => 'last_used_at', 'label' => 'Last used', 'type' => 'ago'],
        ];
    }

    public function row(Model $k): array
    {
        return ['name' => $k->name, 'name_sub' => $k->company?->name, 'prefix' => $k->key_prefix, 'permissions' => implode(', ', $k->permissions ?? []), 'active' => (bool) $k->is_active, 'last_used_at' => static::dt($k->last_used_at)];
    }

    public function detail(Model $k): array
    {
        return ['title' => $k->name, 'subtitle' => $k->company?->name, 'badge' => $k->is_active ? 'active' : 'revoked', 'sections' => [
            ['title' => 'Key', 'columns' => 3, 'fields' => [
                ['Key prefix', $k->key_prefix, 'mono'], ['Permissions', implode(', ', $k->permissions ?? [])], ['Allowed IPs', implode(', ', $k->allowed_ips ?? []) ?: 'Any'],
                ['Created by', $k->creator?->email], ['Last used', static::dt($k->last_used_at), 'datetime'], ['Expires', static::dt($k->expires_at), 'datetime'],
                ['Requests (24h)', ApiRequestLog::query()->withoutGlobalScopes()->where('api_key_id', $k->id)->where('created_at', '>=', now()->subDay())->count(), 'number'],
            ]],
        ]];
    }

    public function actions(Model $k): array
    {
        return [$k->is_active ? ['key' => 'toggle', 'label' => 'Revoke', 'danger' => true, 'confirm' => 'Apps using this key stop working immediately.'] : ['key' => 'toggle', 'label' => 'Restore']];
    }

    public function act(Model $k, string $action, Request $request): mixed
    {
        $k->is_active ? app(ApiKeyService::class)->revoke($k) : app(ApiKeyService::class)->restore($k);

        return $k->fresh()->is_active ? 'Key restored' : 'Key revoked';
    }
}
