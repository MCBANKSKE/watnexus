<?php

namespace App\SuperAdmin\Resources;

use App\Models\Company;
use App\Models\Payment;
use App\Models\Plan;
use App\Services\Billing\BillingService;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Payments extends Resource
{
    public string $title = 'Payments';

    public string $singular = 'Payment';

    public ?string $description = 'M-Pesa payments from companies. Unmatched Paybill payments can be assigned by hand.';

    public function query(): Builder
    {
        return Payment::query()->withoutGlobalScopes()->with('company:id,name', 'plan:id,display_name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('receipt_number', 'like', "%{$s}%")->orWhere('account_number', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['paid' => 'Paid', 'pending' => 'Pending', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'unmatched' => 'Unmatched'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'method' => ['label' => 'Method', 'options' => ['stk' => 'Prompt', 'paybill' => 'Paybill', 'manual' => 'Manual'], 'apply' => fn ($q, $v) => $q->where('method', $v)],
            'company' => static::companyFilter(),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'created_at', 'label' => 'Time', 'type' => 'datetime'],
            ['key' => 'company', 'label' => 'Company'],
            ['key' => 'amount', 'label' => 'Amount'],
            ['key' => 'method', 'label' => 'Method', 'class' => 'hidden md:table-cell'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'receipt', 'label' => 'Receipt', 'type' => 'mono', 'class' => 'hidden lg:table-cell'],
            ['key' => 'plan', 'label' => 'Plan', 'class' => 'hidden lg:table-cell'],
            ['key' => 'note', 'label' => 'Note', 'class' => 'hidden xl:table-cell'],
        ];
    }

    public function row(Model $p): array
    {
        return [
            'created_at' => static::dt($p->created_at),
            'company' => $p->company?->name ?? '—',
            'amount' => 'KES '.number_format((float) $p->amount),
            'method' => ['stk' => 'Prompt', 'paybill' => 'Paybill', 'manual' => 'Manual'][$p->method] ?? $p->method,
            'status' => $p->status,
            'receipt' => $p->receipt_number,
            'plan' => $p->plan?->display_name,
            'note' => $p->result_description,
        ];
    }

    public function detail(Model $p): array
    {
        return ['title' => 'KES '.number_format((float) $p->amount).' · '.($p->receipt_number ?: 'no receipt'), 'subtitle' => $p->company?->name ?? 'Not matched to a company', 'badge' => $p->status, 'sections' => [
            ['title' => 'Payment', 'columns' => 3, 'fields' => [
                ['Method', ['stk' => 'Phone prompt', 'paybill' => 'Paybill', 'manual' => 'Manual'][$p->method] ?? $p->method], ['Phone', $p->phone], ['Account number', $p->account_number, 'mono'],
                ['Plan', $p->plan?->display_name], ['Created', static::dt($p->created_at), 'datetime'], ['Note', $p->result_description],
            ]],
        ]];
    }

    public function actions(Model $p): array
    {
        return $p->status === 'unmatched' ? [['key' => 'assign', 'label' => 'Assign to company', 'fields' => [
            ['key' => 'company_id', 'label' => 'Company', 'type' => 'select', 'required' => true, 'options' => static::opts(Company::query()->orderBy('name')->pluck('name', 'id')->all())],
            ['key' => 'plan_id', 'label' => 'Plan to buy', 'type' => 'select', 'options' => static::opts(Plan::purchasable()->pluck('display_name', 'id')->all()), 'hint' => 'Leave empty to renew their current plan (or keep the money as credit).'],
        ]]] : [];
    }

    public function act(Model $p, string $action, Request $request): mixed
    {
        $data = $request->validate(['company_id' => ['required', 'integer'], 'plan_id' => ['nullable', 'integer']]);
        $company = Company::query()->findOrFail($data['company_id']);
        $p->update(['company_id' => $company->id, 'status' => 'pending']);
        app(BillingService::class)->credit($company, $p, isset($data['plan_id']) ? Plan::query()->find($data['plan_id']) : null);

        return 'KES '.number_format((float) $p->amount)." credited to {$company->name}";
    }
}
