<?php

namespace App\SuperAdmin\Resources;

use App\Models\Company;
use App\Models\Country;
use App\Services\Account\AccountDeletionService;
use App\Services\Billing\BillingService;
use App\SuperAdmin\Concerns\Impersonates;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Companies extends Resource
{
    use Impersonates;

    public string $title = 'Companies';

    public string $singular = 'Company';

    public ?string $description = 'Every business on WatNexus.';

    public bool $creatable = true;

    public function query(): Builder
    {
        return Company::query()->withTrashed()->withCount([
            'users', 'contacts',
            'whatsappPhoneNumbers as numbers_count' => fn ($q) => $q->where('status', 'connected'),
            'messages as messages_30d_count' => fn ($q) => $q->where('created_at', '>=', now()->subDays(30)),
        ]);
    }

    public function find(string $id): Model
    {
        return Company::query()->withTrashed()->findOrFail($id);
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('slug', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Status', 'options' => ['active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended'], 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'archived' => ['label' => 'Archived', 'options' => ['only' => 'Archived only', 'without' => 'Hide archived'], 'apply' => fn ($q, $v) => $v === 'only' ? $q->onlyTrashed() : $q->withoutTrashed()],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Company', 'type' => 'sub'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'users', 'label' => 'Users', 'type' => 'number', 'class' => 'hidden md:table-cell'],
            ['key' => 'numbers', 'label' => 'Numbers', 'type' => 'number', 'class' => 'hidden md:table-cell'],
            ['key' => 'contacts', 'label' => 'Contacts', 'type' => 'number', 'class' => 'hidden lg:table-cell'],
            ['key' => 'messages', 'label' => 'Msgs 30d', 'type' => 'number', 'class' => 'hidden lg:table-cell'],
            ['key' => 'created_at', 'label' => 'Joined', 'type' => 'ago'],
        ];
    }

    public function row(Model $c): array
    {
        return [
            'name' => $c->name, 'name_sub' => $c->email.($c->trashed() ? ' · archived' : ''),
            'status' => $c->status,
            'users' => $c->users_count, 'numbers' => $c->numbers_count, 'contacts' => $c->contacts_count, 'messages' => $c->messages_30d_count,
            'created_at' => static::dt($c->created_at),
        ];
    }

    public function detail(Model $c): array
    {
        $state = app(BillingService::class)->state($c);
        $owner = $c->users()->wherePivot('role', 'admin')->first();

        return [
            'title' => $c->name,
            'subtitle' => $c->email,
            'badge' => $c->trashed() ? 'archived' : $c->status,
            'sections' => [
                ['title' => 'Overview', 'columns' => 4, 'fields' => [
                    ['Owner', $owner?->email ?? '—'],
                    ['Joined', static::dt($c->created_at), 'datetime'],
                    ['Plan', ($state['plan']?->display_name ?? 'None').' · '.$state['status']],
                    ['Paid until', static::dt($state['ends_at']), 'datetime'],
                    ['Connected numbers', $c->whatsappPhoneNumbers()->where('status', 'connected')->count(), 'number'],
                    ['Contacts', $c->contacts()->count(), 'number'],
                    ['Messages (30 days)', $c->messages()->where('created_at', '>=', now()->subDays(30))->count(), 'number'],
                    ['Failed (30 days)', $c->messages()->where('status', 'failed')->where('created_at', '>=', now()->subDays(30))->count(), 'number'],
                    ['Approved templates', $c->messageTemplates()->where('status', 'approved')->count(), 'number'],
                    ['Campaigns', $c->campaigns()->count(), 'number'],
                    ['Active API keys', $c->apiKeys()->where('is_active', true)->count(), 'number'],
                    ['Credit', 'KES '.number_format((float) $c->billing_balance)],
                ]],
                ['title' => 'Details', 'columns' => 3, 'fields' => [
                    ['Phone', $c->phone], ['Website', $c->website], ['Country', $c->country?->name],
                    ['Timezone', $c->timezone], ['Registration number', $c->registration_number], ['Tax number', $c->tax_number],
                    ['Address', $c->address], ['Company webhook', $c->settings['webhook']['url'] ?? 'Not set'],
                    ['Suspension reason', $c->metadata['suspension_reason'] ?? null],
                ]],
                ['title' => 'Users', 'table' => ['link' => 'users', 'columns' => [['key' => 'name', 'label' => 'Name', 'type' => 'sub'], ['key' => 'role', 'label' => 'Role', 'type' => 'badge'], ['key' => 'active', 'label' => 'Active', 'type' => 'bool']],
                    'rows' => $c->users()->get()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'name_sub' => $u->email, 'role' => $u->pivot->role, 'active' => (bool) $u->pivot->is_active])]],
                ['title' => 'Phone numbers', 'table' => ['link' => 'phone-numbers', 'columns' => [['key' => 'phone_number', 'label' => 'Number'], ['key' => 'display_name', 'label' => 'Name'], ['key' => 'status', 'label' => 'Status', 'type' => 'badge'], ['key' => 'quality', 'label' => 'Quality']],
                    'rows' => $c->whatsappPhoneNumbers()->get()->map(fn ($n) => ['id' => $n->id, 'phone_number' => $n->phone_number, 'display_name' => $n->display_name, 'status' => $n->status, 'quality' => $n->quality_rating])]],
                ['title' => 'Recent campaigns', 'table' => ['link' => 'campaigns', 'columns' => [['key' => 'name', 'label' => 'Name'], ['key' => 'status', 'label' => 'Status', 'type' => 'badge'], ['key' => 'total', 'label' => 'Recipients', 'type' => 'number'], ['key' => 'created_at', 'label' => 'Created', 'type' => 'ago']],
                    'rows' => $c->campaigns()->latest()->limit(10)->get()->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'status' => $x->status, 'total' => $x->total_recipients, 'created_at' => static::dt($x->created_at)])]],
                ['title' => 'API keys', 'table' => ['link' => 'api-keys', 'columns' => [['key' => 'name', 'label' => 'Name'], ['key' => 'prefix', 'label' => 'Key', 'type' => 'mono'], ['key' => 'active', 'label' => 'Active', 'type' => 'bool'], ['key' => 'last_used_at', 'label' => 'Last used', 'type' => 'ago']],
                    'rows' => $c->apiKeys()->get()->map(fn ($k) => ['id' => $k->id, 'name' => $k->name, 'prefix' => $k->key_prefix, 'active' => (bool) $k->is_active, 'last_used_at' => static::dt($k->last_used_at)])]],
            ],
        ];
    }

    public function actions(Model $c): array
    {
        return array_values(array_filter([
            $c->users()->exists() ? ['key' => 'login', 'label' => 'Log in as owner', 'confirm' => 'You will see the dashboard exactly as the company owner does. A banner lets you return to the super admin panel.'] : null,
            $c->status !== 'active' ? ['key' => 'activate', 'label' => 'Activate', 'confirm' => "Activate {$c->name}?"] : null,
            $c->status !== 'suspended' ? ['key' => 'suspend', 'label' => 'Suspend', 'danger' => true, 'confirm' => 'The company loses access to the dashboard and API, and campaigns cannot be sent. No data is deleted.', 'fields' => [['key' => 'reason', 'label' => 'Reason (internal)', 'type' => 'textarea']]] : null,
            ['key' => 'delete', 'label' => 'Delete permanently', 'danger' => true, 'confirm' => 'Removes WhatsApp connections, numbers, contacts, templates, campaigns, messages, API keys and logs. User logins are kept but lose access. This cannot be undone.', 'fields' => [['key' => 'confirm_name', 'label' => 'Type the company name to confirm', 'required' => true]]],
        ]));
    }

    public function act(Model $c, string $action, Request $request): mixed
    {
        return match ($action) {
            'login' => $this->impersonate($c->users()->wherePivot('role', 'admin')->first() ?? $c->users()->first()),
            'activate' => tap("{$c->name} is active", fn () => $c->update(['status' => 'active'])),
            'suspend' => tap("{$c->name} suspended", function () use ($c, $request) {
                $c->update(['status' => 'suspended', 'metadata' => array_merge($c->metadata ?? [], ['suspended_at' => now()->toIso8601String(), 'suspended_by' => auth()->id(), 'suspension_reason' => $request->input('reason')])]);
                Log::notice('Company suspended', ['company' => $c->id, 'by' => auth()->id()]);
            }),
            'delete' => $this->delete($c, $request),
        };
    }

    protected function delete(Company $c, Request $request)
    {
        if (trim((string) $request->input('confirm_name')) !== $c->name) {
            throw ValidationException::withMessages(['confirm_name' => 'The name does not match.']);
        }
        $name = $c->name;
        app(AccountDeletionService::class)->deleteCompany($c);
        Log::warning('Company deleted by super admin', ['company' => $name, 'by' => auth()->id()]);

        return redirect('/super-admin/companies')->with('success', "{$name} deleted");
    }

    public function fields(?Model $c): ?array
    {
        return [
            ['key' => 'name', 'label' => 'Name', 'required' => true, 'value' => $c?->name],
            ['key' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'value' => $c?->email],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $c?->phone],
            ['key' => 'website', 'label' => 'Website', 'type' => 'url', 'value' => $c?->website],
            ['key' => 'registration_number', 'label' => 'Registration number', 'value' => $c?->registration_number],
            ['key' => 'tax_number', 'label' => 'Tax number', 'value' => $c?->tax_number],
            ['key' => 'country_id', 'label' => 'Country', 'type' => 'select', 'options' => static::opts(Country::query()->orderBy('name')->pluck('name', 'id')->all()), 'value' => $c?->country_id],
            ['key' => 'timezone', 'label' => 'Timezone', 'type' => 'select', 'options' => static::opts(array_combine(timezone_identifiers_list(), timezone_identifiers_list())), 'value' => $c?->timezone ?? 'Africa/Nairobi'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => static::opts(['active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended']), 'value' => $c?->status ?? 'active'],
            ['key' => 'address', 'label' => 'Address', 'type' => 'textarea', 'value' => $c?->address, 'wide' => true],
        ];
    }

    public function save(?Model $c, Request $request): Model
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'url', 'max:255'], 'registration_number' => ['nullable', 'string', 'max:255'], 'tax_number' => ['nullable', 'string', 'max:255'],
            'country_id' => ['nullable', 'integer'], 'timezone' => ['nullable', 'timezone'], 'status' => ['required', Rule::in(['active', 'pending', 'suspended'])], 'address' => ['nullable', 'string', 'max:1000'],
        ]);

        $c ??= new Company;
        $c->fill($data)->save();

        return $c;
    }
}
