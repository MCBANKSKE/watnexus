<?php

namespace App\SuperAdmin\Resources;

use App\Models\Message;
use App\Models\WhatsAppPhoneNumber;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PhoneNumbers extends Resource
{
    public string $title = 'Phone numbers';

    public string $singular = 'Phone number';

    public function query(): Builder
    {
        return WhatsAppPhoneNumber::query()->withoutGlobalScopes()->with('company:id,name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('phone_number', 'like', "%{$s}%")->orWhere('display_name', 'like', "%{$s}%")->orWhere('phone_number_id', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['connected' => 'Connected', 'pending' => 'Pending', 'disconnected' => 'Disconnected'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'quality' => ['label' => 'Quality', 'options' => ['GREEN' => 'Green', 'YELLOW' => 'Yellow', 'RED' => 'Red'], 'apply' => fn ($q, $v) => $q->whereRaw('UPPER(quality_rating) = ?', [$v])],
            'company' => static::companyFilter(),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'number', 'label' => 'Number', 'type' => 'sub'],
            ['key' => 'display_name', 'label' => 'Name', 'class' => 'hidden md:table-cell'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'quality', 'label' => 'Quality', 'class' => 'hidden md:table-cell'],
            ['key' => 'tier', 'label' => 'Tier', 'class' => 'hidden lg:table-cell'],
            ['key' => 'calls', 'label' => 'Calls', 'type' => 'bool', 'class' => 'hidden lg:table-cell'],
            ['key' => 'created_at', 'label' => 'Added', 'type' => 'ago'],
        ];
    }

    public function row(Model $n): array
    {
        return ['number' => $n->phone_number, 'number_sub' => $n->company?->name, 'display_name' => $n->display_name, 'status' => $n->status, 'quality' => $n->quality_rating, 'tier' => $n->messaging_limit, 'calls' => (bool) ($n->metadata['calling_enabled'] ?? false), 'created_at' => static::dt($n->created_at)];
    }

    public function detail(Model $n): array
    {
        return ['title' => $n->phone_number, 'subtitle' => $n->company?->name, 'badge' => $n->status, 'sections' => [
            ['title' => 'Number', 'columns' => 3, 'fields' => [
                ['Display name', $n->display_name], ['Quality rating', $n->quality_rating], ['Messaging tier', $n->messaging_limit],
                ['Code verification', $n->code_verification_status], ['Name status', $n->name_status], ['Meta phone number ID', $n->phone_number_id, 'mono'],
                ['Registered', static::dt($n->registered_at), 'datetime'], ['Default sender', (bool) $n->is_default, 'bool'], ['WhatsApp calls', (bool) ($n->metadata['calling_enabled'] ?? false), 'bool'],
                ['Messages (30 days)', Message::withoutGlobalScopes()->where('whatsapp_phone_number_id', $n->id)->where('created_at', '>=', now()->subDays(30))->count(), 'number'],
            ]],
            ['title' => 'Metadata', 'json' => $n->metadata],
        ]];
    }
}
