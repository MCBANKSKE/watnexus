<?php

namespace App\SuperAdmin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * One Super Admin screen: a searchable, filterable list with optional
 * detail page, create/edit form and row actions. Rendered by the generic
 * SuperAdmin/Index, Show and Form pages.
 *
 * Column types: text, sub (value + "sub" line), badge, number, money, datetime, ago, mono, bool, json.
 */
abstract class Resource
{
    public string $slug;

    public string $title;

    public string $singular;

    public ?string $description = null;

    public bool $creatable = false;

    public bool $hasDetail = true;

    abstract public function query(): Builder;

    /** @return array<int, array{key: string, label: string, type?: string, class?: string}> */
    abstract public function columns(): array;

    abstract public function row(Model $m): array;

    public function search(Builder $q, string $s): void {}

    /** @return array<string, array{label: string, options: array<string,string>, apply: \Closure}> */
    public function filters(): array
    {
        return [];
    }

    public function sort(Builder $q): void
    {
        $q->latest($q->getModel()->getTable().'.created_at');
    }

    public function find(string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    /** Sections: ['title', 'fields' => [[label, value, type?]]] | ['title', 'json' => mixed] | ['title', 'table' => ['columns', 'rows', 'link'?]] */
    public function detail(Model $m): array
    {
        return ['title' => (string) $m->getKey(), 'sections' => []];
    }

    /** @return array<int, array{key: string, label: string, confirm?: string, danger?: bool, fields?: array}> */
    public function actions(Model $m): array
    {
        return [];
    }

    /** Run a row action; return a flash message (string) or a response. */
    public function act(Model $m, string $action, Request $request): mixed
    {
        abort(404);
    }

    /** @return array<int, array{key: string, label: string, confirm?: string}> */
    public function bulkActions(): array
    {
        return [];
    }

    public function bulk(string $action, array $ids, Request $request): string
    {
        abort(404);
    }

    /** Form fields for create/edit, or null when the resource is read-only. */
    public function fields(?Model $m): ?array
    {
        return null;
    }

    public function save(?Model $m, Request $request): Model
    {
        abort(404);
    }

    // ------------------------------------------------------------------

    protected static function opts(array $map): array
    {
        return collect($map)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values()->all();
    }

    protected static function companyFilter(): array
    {
        return ['label' => 'Company', 'options' => \App\Models\Company::query()->orderBy('name')->pluck('name', 'id')->all(), 'apply' => fn ($q, $v) => $q->where($q->getModel()->getTable().'.company_id', $v)];
    }

    protected static function dt($value): ?string
    {
        return $value ? \Illuminate\Support\Carbon::parse($value)->toIso8601String() : null;
    }
}
