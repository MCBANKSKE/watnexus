<?php

namespace App\SuperAdmin\Resources;

use App\Models\MessageTemplate;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Templates extends Resource
{
    public string $title = 'Templates';

    public string $singular = 'Template';

    public function query(): Builder
    {
        return MessageTemplate::query()->withoutGlobalScopes()->with('company:id,name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('body', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['draft' => 'Draft', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paused' => 'Paused', 'disabled' => 'Disabled'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'category' => ['label' => 'Category', 'options' => ['marketing' => 'Marketing', 'utility' => 'Utility', 'authentication' => 'Authentication'], 'apply' => fn ($q, $v) => $q->where('category', $v)],
            'company' => static::companyFilter(),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Template', 'type' => 'sub'],
            ['key' => 'category', 'label' => 'Category', 'class' => 'hidden md:table-cell'],
            ['key' => 'language', 'label' => 'Language', 'class' => 'hidden lg:table-cell'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'body', 'label' => 'Text', 'class' => 'hidden xl:table-cell'],
            ['key' => 'updated_at', 'label' => 'Updated', 'type' => 'ago'],
        ];
    }

    public function row(Model $t): array
    {
        return ['name' => $t->name, 'name_sub' => $t->company?->name, 'category' => $t->category, 'language' => $t->language, 'status' => $t->status, 'body' => str($t->body)->limit(60)->toString(), 'updated_at' => static::dt($t->updated_at)];
    }

    public function detail(Model $t): array
    {
        return ['title' => $t->name, 'subtitle' => $t->company?->name, 'badge' => $t->status, 'sections' => [
            ['title' => 'Template', 'columns' => 3, 'fields' => [
                ['Category', $t->category], ['Language', $t->language], ['Meta ID', $t->whatsapp_template_id, 'mono'],
                ['Synced', static::dt($t->synced_at), 'datetime'], ['Rejection reason', $t->rejection_reason],
            ]],
            ['title' => 'Content', 'columns' => 1, 'fields' => [['Header', $t->header['text'] ?? null], ['Body', $t->body, 'pre'], ['Footer', $t->footer]]],
            ['title' => 'Components', 'json' => $t->components],
        ]];
    }
}
