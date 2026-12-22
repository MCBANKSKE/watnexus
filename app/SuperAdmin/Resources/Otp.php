<?php

namespace App\SuperAdmin\Resources;

use App\Models\OtpVerification;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Otp extends Resource
{
    public string $title = 'OTP verifications';

    public string $singular = 'OTP';

    public function query(): Builder
    {
        return OtpVerification::query()->withoutGlobalScopes()->with('company:id,name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('phone', 'like', '%'.preg_replace('/\D/', '', $s).'%')->orWhere('reference', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['pending' => 'Pending', 'verified' => 'Verified', 'expired' => 'Expired', 'failed' => 'Failed'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'company' => static::companyFilter(),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'created_at', 'label' => 'Sent', 'type' => 'datetime'],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'sub'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'attempts', 'label' => 'Attempts', 'type' => 'number'],
            ['key' => 'reference', 'label' => 'Reference', 'type' => 'mono', 'class' => 'hidden md:table-cell'],
        ];
    }

    public function row(Model $o): array
    {
        return ['created_at' => static::dt($o->created_at), 'phone' => '+'.ltrim((string) $o->phone, '+'), 'phone_sub' => $o->company?->name, 'status' => $o->status, 'attempts' => $o->attempts, 'reference' => $o->reference];
    }

    public function detail(Model $o): array
    {
        $message = $o->message()->withoutGlobalScopes()->first();

        return ['title' => '+'.ltrim((string) $o->phone, '+'), 'subtitle' => $o->company?->name, 'badge' => $o->status, 'sections' => [
            ['title' => 'OTP', 'columns' => 3, 'fields' => [
                ['Reference', $o->reference, 'mono'], ['Attempts', $o->attempts, 'number'], ['Sent', static::dt($o->created_at), 'datetime'],
                ['Expires', static::dt($o->expires_at), 'datetime'], ['Verified', static::dt($o->verified_at), 'datetime'],
                ['Delivery', $message?->status], ['Delivery error', $message?->error_message],
            ]],
        ]];
    }
}
