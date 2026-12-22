<?php

namespace App\SuperAdmin\Resources;

use App\Jobs\ProcessWebhookEventJob;
use App\Models\WebhookEvent;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class WebhookEvents extends Resource
{
    public string $title = 'Webhook events';

    public string $singular = 'Webhook event';

    public ?string $description = 'Everything Meta sent to WatNexus. Failed events can be processed again.';

    public function query(): Builder
    {
        return WebhookEvent::query()->withoutGlobalScopes()->with('company:id,name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('event_id', 'like', "%{$s}%")->orWhere('error_message', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['received' => 'Received', 'processed' => 'Processed', 'failed' => 'Failed'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'type' => ['label' => 'Type', 'options' => WebhookEvent::query()->withoutGlobalScopes()->distinct()->pluck('event_type', 'event_type')->filter()->all(), 'apply' => fn ($q, $v) => $q->where('event_type', $v)],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'created_at', 'label' => 'Received', 'type' => 'datetime'],
            ['key' => 'type', 'label' => 'Type', 'type' => 'sub'],
            ['key' => 'summary', 'label' => 'Contains', 'class' => 'hidden md:table-cell'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'attempts', 'label' => 'Tries', 'type' => 'number', 'class' => 'hidden lg:table-cell'],
            ['key' => 'error', 'label' => 'Error', 'class' => 'hidden lg:table-cell'],
        ];
    }

    public function row(Model $e): array
    {
        $p = $e->payload ?? [];

        return [
            'created_at' => static::dt($e->created_at), 'type' => $e->event_type, 'type_sub' => $e->company?->name,
            'summary' => collect([
                isset($p['statuses']) ? count($p['statuses']).' status' : null,
                isset($p['messages']) ? count($p['messages']).' message' : null,
                isset($p['calls']) ? count($p['calls']).' call' : null,
                isset($p['message_template_id']) ? 'template '.($p['event'] ?? '') : null,
            ])->filter()->implode(', ') ?: '—',
            'status' => $e->status, 'attempts' => $e->attempts, 'error' => str($e->error_message)->limit(60)->toString(),
        ];
    }

    public function detail(Model $e): array
    {
        return ['title' => $e->event_type.' event', 'subtitle' => $e->company?->name, 'badge' => $e->status, 'sections' => [
            ['title' => 'Event', 'columns' => 3, 'fields' => [['Event ID', $e->event_id, 'mono'], ['Attempts', $e->attempts, 'number'], ['Received', static::dt($e->created_at), 'datetime'], ['Processed', static::dt($e->processed_at), 'datetime'], ['Error', $e->error_message]]],
            ['title' => 'Payload', 'json' => $e->payload],
        ]];
    }

    public function actions(Model $e): array
    {
        return $e->status !== 'processed' ? [['key' => 'reprocess', 'label' => 'Reprocess']] : [];
    }

    public function act(Model $e, string $action, Request $request): mixed
    {
        $this->reprocess($e);

        return 'Event queued for processing';
    }

    public function bulkActions(): array
    {
        return [['key' => 'reprocess', 'label' => 'Reprocess selected']];
    }

    public function bulk(string $action, array $ids, Request $request): string
    {
        $events = WebhookEvent::query()->withoutGlobalScopes()->whereKey($ids)->where('status', '!=', 'processed')->get();
        $events->each(fn ($e) => $this->reprocess($e));

        return $events->count().' event(s) queued for processing';
    }

    protected function reprocess(WebhookEvent $e): void
    {
        $e->update(['status' => 'received', 'error_message' => null, 'failed_at' => null]);
        ProcessWebhookEventJob::dispatch($e);
    }
}
