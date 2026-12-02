<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\Auth;

/**
 * Request-scoped holder for the company a request is acting on.
 *
 * Explicitly set by the API-key auth middleware. For browser sessions
 * (admin panel, onboarding pages) it falls back to the signed-in user's
 * active company. Consumed by the BelongsToCompany trait and the
 * CompanyScope so tenant filtering is consistent everywhere.
 */
class CompanyContext
{
    protected ?Company $company = null;

    /** @var array<int, int|null> user id => company id cache */
    protected array $userCompanyIds = [];

    protected bool $resolving = false;

    public function set(?Company $company): void
    {
        $this->company = $company;
    }

    public function get(): ?Company
    {
        if ($this->company) {
            return $this->company;
        }

        $id = $this->userCompanyId();

        return $id ? Company::find($id) : null;
    }

    public function id(): ?int
    {
        return $this->company?->getKey() ?? $this->userCompanyId();
    }

    public function has(): bool
    {
        return $this->id() !== null;
    }

    public function forget(): void
    {
        $this->company = null;
        $this->userCompanyIds = [];
    }

    /**
     * Active company of the signed-in (non platform super admin) web user.
     */
    protected function userCompanyId(): ?int
    {
        if ($this->resolving || ! app()->bound('auth')) {
            return null;
        }

        $this->resolving = true;

        try {
            $user = Auth::guard('web')->user();

            if (! $user || $user->isSuperAdmin()) {
                return null;
            }

            if (! array_key_exists($user->getKey(), $this->userCompanyIds)) {
                $this->userCompanyIds[$user->getKey()] = $user->companies()
                    ->wherePivot('is_active', true)
                    ->orderBy('companies.id')
                    ->value('companies.id');
            }

            return $this->userCompanyIds[$user->getKey()];
        } finally {
            $this->resolving = false;
        }
    }
}
