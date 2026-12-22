<?php

namespace App\SuperAdmin\Resources;

use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Message;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Messages extends Resource
{
    public string $title = 'Messages';

    public string $singular = 'Message';

    public function query(): Builder
    {
        return Message::query()->withoutGlobalScopes()->with(['company:id,name', 'contact' => fn ($c) => $c->withoutGlobalScopes()->select('id', 'phone', 'name')]);
    }

    public function search(Builder $q, string $s): void
    {
        $digits = preg_replace('/\D/', '', $s);
        $q->where(fn ($w) => $w->where('body', 'like', "%{$s}%")->orWhere('whatsapp_message_id', $s)->orWhere('error_message', 'like', "%{$s}%")
            ->when($digits !== '', fn ($w) => $w->orWhereHas('contact', fn ($c) => $c->withoutGlobalScopes()->where('phone', 'like', "%{$digits}%"))));
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['queued' => 'Queued', 'sending' => 'Sending', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Failed', 'received' => 'Received'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'direction' => ['label' => 'Direction', 'options' => ['outbound' => 'Outbound', 'inbound' => 'Inbound'], 'apply' => fn ($q, $v) => $q->where('direction', $v)],
            'type' => ['label' => 'Type', 'options' => ['text' => 'Text', 'template' => 'Template', 'image' => 'Image', 'video' => 'Video', 'audio' => 'Audio', 'document' => 'Document', 'interactive' => 'Interactive'], 'apply' => fn ($q, $v) => $q->where('type', $v)],
            'company' => static::companyFilter(),
            'period' => ['label' => 'When', 'options' => ['24h' => 'Last 24 hours', '7d' => 'Last 7 days'], 'apply' => fn ($q, $v) => $q->where('created_at', '>=', $v === '24h' ? now()->subDay() : now()->subDays(7))],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'created_at', 'label' => 'Time', 'type' => 'datetime'],
            ['key' => 'customer', 'label' => 'Customer', 'type' => 'sub'],
            ['key' => 'direction', 'label' => 'Dir.', 'class' => 'hidden md:table-cell'],
            ['key' => 'type', 'label' => 'Type', 'class' => 'hidden lg:table-cell'],
            ['key' => 'body', 'label' => 'Text', 'class' => 'hidden md:table-cell'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'error', 'label' => 'Error', 'class' => 'hidden xl:table-cell'],
        ];
    }

    public function row(Model $m): array
    {
        return ['created_at' => static::dt($m->created_at), 'customer' => $m->contact ? '+'.$m->contact->phone : '—', 'customer_sub' => $m->company?->name, 'direction' => $m->direction === 'inbound' ? '↓ in' : '↑ out', 'type' => $m->type, 'body' => str($m->body)->limit(50)->toString(), 'status' => $m->status, 'error' => str($m->error_message)->limit(60)->toString()];
    }

    public function detail(Model $m): array
    {
        return ['title' => ucfirst($m->direction).' '.$m->type.' message', 'subtitle' => $m->company?->name, 'badge' => $m->status, 'sections' => [
            ['title' => 'Message', 'columns' => 3, 'fields' => [
                ['Customer', $m->contact ? trim(($m->contact->name ?? '').' +'.$m->contact->phone) : null],
                ['Business number', $m->whatsappPhoneNumber()->withoutGlobalScopes()->value('phone_number')],
                ['Template', $m->messageTemplate()->withoutGlobalScopes()->value('name')],
                ['Meta message ID', $m->whatsapp_message_id, 'mono'], ['Error code', $m->error_code], ['Error', $m->error_message],
                ['Queued', static::dt($m->queued_at), 'datetime'], ['Sent', static::dt($m->sent_at), 'datetime'], ['Delivered', static::dt($m->delivered_at), 'datetime'], ['Read', static::dt($m->read_at), 'datetime'],
            ]],
            ['title' => 'Text', 'columns' => 1, 'fields' => [['Body', $m->body, 'pre']]],
            ['title' => 'Status history', 'table' => ['columns' => [['key' => 'status', 'label' => 'Status', 'type' => 'badge'], ['key' => 'at', 'label' => 'When', 'type' => 'datetime'], ['key' => 'error', 'label' => 'Error']],
                'rows' => $m->statuses()->orderBy('occurred_at')->get()->map(fn ($s) => ['id' => $s->id, 'status' => $s->status, 'at' => static::dt($s->occurred_at), 'error' => $s->error_message])]],
            ['title' => 'Metadata', 'json' => $m->metadata],
        ]];
    }

    public function actions(Model $m): array
    {
        return $m->isOutbound() && $m->status === 'failed' ? [['key' => 'retry', 'label' => 'Retry', 'confirm' => 'Queue this message for delivery again. Only retry after fixing the cause (template variables, phone number, payment method).']] : [];
    }

    public function act(Model $m, string $action, Request $request): mixed
    {
        $number = $m->whatsappPhoneNumber()->withoutGlobalScopes()->first();
        if (! $number || $number->status !== 'connected') {
            return back()->with('error', 'The sending number is not connected');
        }
        $m->update(['status' => 'queued', 'error_code' => null, 'error_message' => null, 'failed_at' => null, 'queued_at' => now()]);
        SendWhatsAppMessageJob::dispatch($m, $number);

        return 'Message queued again';
    }
}
