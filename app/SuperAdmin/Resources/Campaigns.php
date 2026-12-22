<?php

namespace App\SuperAdmin\Resources;

use App\Models\Campaign;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Campaigns extends Resource
{
    public string $title = 'Campaigns';

    public string $singular = 'Campaign';

    public function query(): Builder
    {
        return Campaign::query()->withoutGlobalScopes()->with('company:id,name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where('name', 'like', "%{$s}%");
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['draft' => 'Draft', 'scheduled' => 'Scheduled', 'running' => 'Sending', 'completed' => 'Completed', 'failed' => 'Failed', 'cancelled' => 'Cancelled'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'company' => static::companyFilter(),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Campaign', 'type' => 'sub'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'total', 'label' => 'Recipients', 'type' => 'number'],
            ['key' => 'sent', 'label' => 'Sent', 'type' => 'number', 'class' => 'hidden md:table-cell'],
            ['key' => 'delivered', 'label' => 'Delivered', 'type' => 'number', 'class' => 'hidden md:table-cell'],
            ['key' => 'failed', 'label' => 'Failed', 'type' => 'number', 'class' => 'hidden lg:table-cell'],
            ['key' => 'created_at', 'label' => 'Created', 'type' => 'ago'],
        ];
    }

    public function row(Model $c): array
    {
        return ['name' => $c->name, 'name_sub' => $c->company?->name, 'status' => $c->status, 'total' => $c->total_recipients, 'sent' => $c->sent_count, 'delivered' => $c->delivered_count, 'failed' => $c->failed_count, 'created_at' => static::dt($c->created_at)];
    }

    public function detail(Model $c): array
    {
        return ['title' => $c->name, 'subtitle' => $c->company?->name, 'badge' => $c->status, 'sections' => [
            ['title' => 'Campaign', 'columns' => 3, 'fields' => [
                ['Template', $c->messageTemplate()->withoutGlobalScopes()->value('name')], ['Created by', $c->creator?->email], ['Scheduled', static::dt($c->scheduled_at), 'datetime'],
                ['Started', static::dt($c->started_at), 'datetime'], ['Completed', static::dt($c->completed_at), 'datetime'],
            ]],
            ['title' => 'Delivery', 'columns' => 6, 'fields' => [
                ['Recipients', $c->total_recipients, 'number'], ['Queued', $c->queued_count, 'number'], ['Sent', $c->sent_count, 'number'],
                ['Delivered', $c->delivered_count, 'number'], ['Read', $c->read_count, 'number'], ['Failed', $c->failed_count, 'number'],
            ]],
            ['title' => 'Variables', 'json' => $c->template_variables],
        ]];
    }

    public function actions(Model $c): array
    {
        return in_array($c->status, ['scheduled', 'draft'], true) ? [['key' => 'cancel', 'label' => 'Cancel', 'danger' => true, 'confirm' => 'The campaign will not be sent. Use this for abusive or mistaken campaigns.']] : [];
    }

    public function act(Model $c, string $action, Request $request): mixed
    {
        $c->update(['status' => 'cancelled', 'scheduled_at' => null]);

        return 'Campaign cancelled';
    }
}
