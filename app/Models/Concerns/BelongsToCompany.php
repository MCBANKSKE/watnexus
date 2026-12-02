<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Adds company ownership to a tenant model.
 *
 * - Applies the CompanyScope so a company only ever sees its own rows.
 * - Auto-fills company_id on create from the CompanyContext when not set.
 * - Provides a `forCompany()` query scope for explicit filtering.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function ($model) {
            if (! empty($model->company_id)) {
                return;
            }

            $companyId = app(CompanyContext::class)->id();

            if ($companyId !== null) {
                $model->company_id = $companyId;
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeForCompany(Builder $query, int|Company $company): Builder
    {
        $companyId = $company instanceof Company ? $company->getKey() : $company;

        return $query
            ->withoutGlobalScope(CompanyScope::class)
            ->where($query->getModel()->getTable().'.company_id', $companyId);
    }
}
