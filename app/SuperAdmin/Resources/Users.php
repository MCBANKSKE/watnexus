<?php

namespace App\SuperAdmin\Resources;

use App\Models\Company;
use App\Models\User;
use App\SuperAdmin\Concerns\Impersonates;
use App\SuperAdmin\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Spatie\Permission\Models\Role;

class Users extends Resource
{
    use Impersonates;

    public string $title = 'Users';

    public string $singular = 'User';

    public ?string $description = 'Every login on WatNexus.';

    public bool $creatable = true;

    public function query(): Builder
    {
        return User::query()->with('companies:id,name', 'roles:id,name');
    }

    public function search(Builder $q, string $s): void
    {
        $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
    }

    public function filters(): array
    {
        return [
            'role' => ['label' => 'Role', 'options' => Role::query()->pluck('name', 'name')->all(), 'apply' => fn ($q, $v) => $q->role($v)],
            'state' => ['label' => 'State', 'options' => ['unverified' => 'Email not verified', 'no_company' => 'No company (stuck in setup)'], 'apply' => fn ($q, $v) => $v === 'unverified' ? $q->whereNull('email_verified_at') : $q->whereDoesntHave('companies')],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'User', 'type' => 'sub'],
            ['key' => 'companies', 'label' => 'Companies', 'class' => 'hidden md:table-cell'],
            ['key' => 'roles', 'label' => 'Roles', 'class' => 'hidden lg:table-cell'],
            ['key' => 'verified', 'label' => 'Verified', 'type' => 'bool'],
            ['key' => 'created_at', 'label' => 'Joined', 'type' => 'ago'],
        ];
    }

    public function row(Model $u): array
    {
        return [
            'name' => $u->name, 'name_sub' => $u->email,
            'companies' => $u->companies->pluck('name')->implode(', ') ?: '—',
            'roles' => $u->roles->pluck('name')->implode(', ') ?: '—',
            'verified' => $u->email_verified_at !== null,
            'created_at' => static::dt($u->created_at),
        ];
    }

    public function detail(Model $u): array
    {
        return [
            'title' => $u->name,
            'subtitle' => $u->email,
            'sections' => [
                ['title' => 'Account', 'columns' => 3, 'fields' => [
                    ['Email verified', static::dt($u->email_verified_at), 'datetime'],
                    ['Joined', static::dt($u->created_at), 'datetime'],
                    ['Roles', $u->roles->pluck('name')->implode(', ') ?: '—'],
                    ['Signed up with', $u->provider ?: 'Email'],
                    ['Platform staff', $u->isSuperAdmin(), 'bool'],
                ]],
                ['title' => 'Companies', 'table' => ['link' => 'companies', 'columns' => [['key' => 'name', 'label' => 'Company'], ['key' => 'role', 'label' => 'Role', 'type' => 'badge'], ['key' => 'active', 'label' => 'Active', 'type' => 'bool']],
                    'rows' => $u->companies->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'role' => $c->pivot->role, 'active' => (bool) $c->pivot->is_active])]],
            ],
        ];
    }

    public function actions(Model $u): array
    {
        return array_values(array_filter([
            ! $u->isSuperAdmin() && $u->companies()->exists() ? ['key' => 'login', 'label' => 'Log in as', 'confirm' => 'You will see the dashboard exactly as this user does. A banner lets you return to the super admin panel.'] : null,
            $u->email_verified_at === null ? ['key' => 'verify', 'label' => 'Mark email verified'] : null,
            ['key' => 'reset', 'label' => 'Send password reset link', 'confirm' => "Email a password reset link to {$u->email}?"],
            $u->id !== auth()->id() ? ['key' => 'delete', 'label' => 'Delete login', 'danger' => true, 'confirm' => 'Deletes this login only. Company data is kept. To remove a company and its data, delete it from Companies.'] : null,
        ]));
    }

    public function act(Model $u, string $action, Request $request): mixed
    {
        return match ($action) {
            'login' => $this->impersonate($u),
            'verify' => tap('Email marked as verified', fn () => $u->forceFill(['email_verified_at' => now()])->save()),
            'reset' => __(Password::sendResetLink(['email' => $u->email])),
            'delete' => tap(redirect('/super-admin/users')->with('success', 'Login deleted'), function () use ($u) {
                $u->companies()->detach();
                $u->delete();
            }),
        };
    }

    public function fields(?Model $u): ?array
    {
        return [
            ['key' => 'name', 'label' => 'Name', 'required' => true, 'value' => $u?->name],
            ['key' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'value' => $u?->email],
            ['key' => 'password', 'label' => 'Password', 'type' => 'password', 'required' => ! $u, 'hint' => $u ? 'Leave empty to keep the current password.' : 'At least 8 characters.'],
            ['key' => 'email_verified', 'label' => 'Email verified', 'type' => 'toggle', 'value' => $u ? $u->email_verified_at !== null : true],
            ['key' => 'companies', 'label' => 'Companies', 'type' => 'multiselect', 'options' => static::opts(Company::query()->orderBy('name')->pluck('name', 'id')->all()), 'value' => $u?->companies->pluck('id')->all() ?? [], 'hint' => 'New companies are added with the Agent role.'],
            ['key' => 'roles', 'label' => 'Roles', 'type' => 'multiselect', 'options' => static::opts(Role::query()->pluck('name', 'name')->all()), 'value' => $u?->roles->pluck('name')->all() ?? [], 'hint' => 'super_admin = platform staff. admin = company dashboard access.'],
            ['key' => 'is_superadmin', 'label' => 'Company admin rights', 'type' => 'toggle', 'value' => (bool) $u?->is_superadmin, 'hint' => 'Lets the user manage their company in the dashboard.'],
        ];
    }

    public function save(?Model $u, Request $request): Model
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($u?->id)],
            'password' => [$u ? 'nullable' : 'required', PasswordRule::min(8)],
            'email_verified' => ['boolean'],
            'companies' => ['array'], 'companies.*' => ['integer'],
            'roles' => ['array'], 'roles.*' => ['string'],
            'is_superadmin' => ['boolean'],
        ]);

        $u ??= new User;
        $u->fill(['name' => $data['name'], 'email' => $data['email'], 'is_superadmin' => (bool) ($data['is_superadmin'] ?? false)] + (filled($data['password'] ?? null) ? ['password' => $data['password']] : []));
        $verified = (bool) ($data['email_verified'] ?? false);
        if ($verified !== ($u->email_verified_at !== null)) {
            $u->email_verified_at = $verified ? now() : null;
        }
        $u->save();

        $wanted = collect($data['companies'] ?? [])->map(fn ($id) => (int) $id);
        $current = $u->companies()->pluck('companies.id');
        $u->companies()->detach($current->diff($wanted)->all());
        foreach ($wanted->diff($current) as $id) {
            $u->companies()->attach($id, ['role' => 'member', 'is_active' => true]);
        }
        $u->syncRoles(Role::query()->whereIn('name', $data['roles'] ?? [])->pluck('name')->all());

        return $u;
    }
}
