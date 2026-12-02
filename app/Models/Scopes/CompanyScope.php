<?php

namespace App\Models\Scopes;

use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restrict tenant models to the company the current request acts for
 * (API key's company, or the signed-in user's active company).
 *
 * Platform super admins, queue workers and webhooks have no company
 * context, so they are not filtered.
 */
class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $companyId = app(CompanyContext::class)->id();

        if ($companyId !== null) {
            $builder->where($model->getTable().'.company_id', $companyId);
        }
    }
}
