<?php

namespace App\SuperAdmin\Resources;

use App\Jobs\SyncTemplatesJob;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\Authentication\ConnectWhatsAppService;
use App\Services\WhatsApp\Authentication\EmbeddedSignupService;
use App\Services\WhatsApp\Authentication\SyncWhatsAppPhoneNumbersService;
use App\Services\WhatsApp\Authentication\TestWhatsAppConnectionService;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Throwable;

class WhatsAppAccounts extends Resource
{
    public string $title = 'WhatsApp accounts';

    public string $singular = 'WhatsApp account';

    public function query(): Builder
    {
        return WhatsAppAccount::query()->withoutGlobalScopes()->with('company:id,name')->withCount('phoneNumbers');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('business_account_id', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['connected' => 'Connected', 'pending' => 'Pending', 'disconnected' => 'Disconnected', 'suspended' => 'Suspended'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'method' => ['label' => 'Connected via', 'options' => ['embedded_signup' => 'Embedded Signup', 'coexistence' => 'QR (coexistence)', 'manual' => 'Manual'], 'apply' => fn ($q, $v) => $q->where('connection_method', $v)],
            'company' => static::companyFilter(),
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Account', 'type' => 'sub'],
            ['key' => 'waba', 'label' => 'WABA ID', 'type' => 'mono', 'class' => 'hidden md:table-cell'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'method', 'label' => 'Via', 'class' => 'hidden lg:table-cell'],
            ['key' => 'numbers', 'label' => 'Numbers', 'type' => 'number'],
            ['key' => 'created_at', 'label' => 'Connected', 'type' => 'ago'],
        ];
    }

    public function row(Model $a): array
    {
        return ['name' => $a->name, 'name_sub' => $a->company?->name, 'waba' => $a->business_account_id, 'status' => $a->status, 'method' => $a->connection_method, 'numbers' => $a->phone_numbers_count, 'created_at' => static::dt($a->created_at)];
    }

    public function detail(Model $a): array
    {
        return ['title' => $a->name, 'subtitle' => $a->company?->name, 'badge' => $a->status, 'sections' => [
            ['title' => 'Account', 'columns' => 3, 'fields' => [
                ['WABA ID', $a->business_account_id, 'mono'], ['Connected via', $a->connection_method], ['Token expires', static::dt($a->token_expires_at), 'datetime'],
                ['Phone numbers', $a->phone_numbers_count, 'number'], ['Connected', static::dt($a->created_at), 'datetime'], ['Updated', static::dt($a->updated_at), 'datetime'],
            ]],
            ['title' => 'Phone numbers', 'table' => ['link' => 'phone-numbers', 'columns' => [['key' => 'phone_number', 'label' => 'Number'], ['key' => 'display_name', 'label' => 'Name'], ['key' => 'status', 'label' => 'Status', 'type' => 'badge']],
                'rows' => $a->phoneNumbers()->withoutGlobalScopes()->get()->map(fn ($n) => ['id' => $n->id, 'phone_number' => $n->phone_number, 'display_name' => $n->display_name, 'status' => $n->status])]],
            ['title' => 'Metadata', 'json' => $a->metadata],
        ]];
    }

    public function actions(Model $a): array
    {
        return array_values(array_filter([
            ['key' => 'test', 'label' => 'Test connection'],
            ['key' => 'sync_numbers', 'label' => 'Sync phone numbers'],
            ['key' => 'sync_templates', 'label' => 'Sync templates'],
            ['key' => 'resubscribe', 'label' => 'Re-subscribe webhooks'],
            $a->isConnected() ? ['key' => 'disconnect', 'label' => 'Disconnect', 'danger' => true, 'confirm' => 'Messages stop sending and arriving for this company until they connect again.'] : null,
        ]));
    }

    public function act(Model $a, string $action, Request $request): mixed
    {
        try {
            return match ($action) {
                'test' => app(TestWhatsAppConnectionService::class)->handle($a) ? 'Meta accepted the token' : back()->with('error', 'Meta rejected the token'),
                'sync_numbers' => count(app(SyncWhatsAppPhoneNumbersService::class)->handle($a)).' number(s) synced',
                'sync_templates' => tap('Template sync queued', fn () => SyncTemplatesJob::dispatch($a)),
                'resubscribe' => tap('Webhooks subscribed', fn () => app(EmbeddedSignupService::class)->subscribeApp($a)),
                'disconnect' => tap('Account disconnected', fn () => app(ConnectWhatsAppService::class)->disconnect($a)),
            };
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
