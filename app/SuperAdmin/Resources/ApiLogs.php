<?php

namespace App\SuperAdmin\Resources;

use App\Models\ApiRequestLog;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ApiLogs extends Resource
{
    public string $title = 'API request logs';

    public string $singular = 'API request';

    public function query(): Builder
    {
        return ApiRequestLog::query()->withoutGlobalScopes()->with('company:id,name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('endpoint', 'like', "%{$s}%")->orWhere('ip_address', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'errors' => ['label' => 'Result', 'options' => ['errors' => 'Errors only (4xx/5xx)'], 'apply' => fn ($q) => $q->where('status_code', '>=', 400)],
            'company' => static::companyFilter(),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'created_at', 'label' => 'Time', 'type' => 'datetime'],
            ['key' => 'company', 'label' => 'Company', 'class' => 'hidden md:table-cell'],
            ['key' => 'endpoint', 'label' => 'Request', 'type' => 'mono'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'ms', 'label' => 'ms', 'type' => 'number', 'class' => 'hidden lg:table-cell'],
            ['key' => 'ip', 'label' => 'IP', 'type' => 'mono', 'class' => 'hidden lg:table-cell'],
        ];
    }

    public function row(Model $l): array
    {
        return ['created_at' => static::dt($l->created_at), 'company' => $l->company?->name, 'endpoint' => $l->method.' '.$l->endpoint, 'status' => (string) $l->status_code, 'ms' => $l->response_time_ms, 'ip' => $l->ip_address];
    }

    public function detail(Model $l): array
    {
        return ['title' => $l->method.' '.$l->endpoint, 'subtitle' => $l->company?->name, 'badge' => (string) $l->status_code, 'sections' => [
            ['title' => 'Request', 'columns' => 3, 'fields' => [['API key', $l->apiKey()->withoutGlobalScopes()->value('name')], ['Time', static::dt($l->created_at), 'datetime'], ['Response time', $l->response_time_ms.' ms'], ['IP', $l->ip_address, 'mono'], ['Error', $l->error_message]]],
            ['title' => 'Request body', 'json' => $l->request_data],
            ['title' => 'Response body', 'json' => $l->response_data],
        ]];
    }
}
