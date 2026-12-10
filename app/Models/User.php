<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /**
     * Determine whether the user can access a Filament panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'super-admin' => $this->isSuperAdmin(),
            // Users still onboarding are let through so CheckCompanySetup
            // can redirect them to /company-setup instead of a 403.
            'admin' => ! $this->isSuperAdmin() && (
                $this->is_superadmin
                || $this->hasRole('pending_company_setup')
                || $this->companies()->wherePivot('is_active', true)->exists()
            ),
            default => false,
        };
    }

    /** @use HasFactory<UserFactory> */
    use CanResetPassword, HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_superadmin',
        'provider',
        'google_id',
        'avatar',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',

        ];
    }

    /**
     * Check if this user is a system super admin (platform-level, no company dependency).
     */
    public function isSystemSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * Check if this user is a company admin (can manage staff roles/permissions within their company).
     */
    public function isCompanyAdmin(): bool
    {
        return (bool) $this->is_superadmin;
    }

    /** @var array<int, ?string> company id => role, cached per request */
    protected array $companyRoles = [];

    /**
     * Role in the active company: 'admin' or 'member' (shown as Agent).
     */
    public function companyRole(): ?string
    {
        $company = app(\App\Support\CompanyContext::class)->get() ?? $this->activeCompany();

        if (! $company) {
            return null;
        }

        return $this->companyRoles[$company->getKey()] ??= $this->roleIn($company);
    }

    /**
     * Whether the user may manage the company: team, billing, WhatsApp setup,
     * API keys, templates and campaigns. Agents only work the inbox.
     * Account owners (is_superadmin) always count as admins.
     */
    public function canManageCompany(): bool
    {
        return $this->companyRole() === 'admin' || ($this->is_superadmin && $this->companyRole() !== null);
    }

    /**
     * Was in a company but an admin turned their access off.
     */
    public function hasDisabledMembership(): bool
    {
        return ! $this->isSuperAdmin()
            && $this->companies()->exists()
            && ! $this->companies()->wherePivot('is_active', true)->exists();
    }

    /**
     * Determine if the user has unrestricted platform-level access.
     * Backwards-compatible alias for isSystemSuperAdmin().
     */
    public function isSuperAdmin(): bool
    {
        return $this->isSystemSuperAdmin();
    }

    /**
     * Get the companies this user belongs to.
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)
            ->withPivot([
                'role',
                'is_active',
            ])
            ->withTimestamps();
    }

    /**
     * The company this user is currently working in (first active membership).
     */
    public function activeCompany(): ?Company
    {
        return $this->companies()
            ->wherePivot('is_active', true)
            ->orderBy('companies.id')
            ->first();
    }

    /**
     * Whether the user still needs to create (or be attached to) a company.
     */
    public function needsCompanySetup(): bool
    {
        return ! $this->isSuperAdmin()
            && ! $this->companies()->exists();
    }

    /**
     * Get the user's role within a given company.
     */
    public function roleIn(Company $company): ?string
    {
        return $this->companies()
            ->where('companies.id', $company->getKey())
            ->value('company_user.role');
    }

    /**
     * Determine whether the user is active in a given company.
     */
    public function isActiveIn(Company $company): bool
    {
        return (bool) $this->companies()
            ->where('companies.id', $company->getKey())
            ->value('company_user.is_active');
    }

    /**
     * Determine whether the user belongs to the given company.
     */
    public function belongsToCompany(Company $company): bool
    {
        return $this->companies()
            ->where('companies.id', $company->getKey())
            ->exists();
    }

    /**
     * Attach the user to a company with an optional role.
     */
    public function attachToCompany(Company $company, ?string $role = null): void
    {
        $this->companies()->attach($company, [
            'role' => $role ?? 'member',
            'is_active' => true,
        ]);
    }

    /**
     * Update the user's role within a company.
     */
    public function updateCompanyRole(Company $company, string $role): bool
    {
        return $this->companies()
            ->where('companies.id', $company->getKey())
            ->updateExistingPivot($company->getKey(), [
                'role' => $role,
            ]);
    }

    /**
     * Get the API keys created by this user.
     */
    public function createdApiKeys()
    {
        return $this->hasMany(ApiKey::class, 'created_by');
    }

    /**
     * Get the campaigns created by this user.
     */
    public function campaigns()
    {
        return $this->hasMany(Campaign::class, 'created_by');
    }

    /**
     * Get the contact lists created by this user.
     */
    public function contactLists()
    {
        return $this->hasMany(ContactList::class, 'created_by');
    }
}
