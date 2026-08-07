<?php

namespace App\Domain\Shared\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    /**
     * Restrict queries to the authenticated tenant when a user session exists.
     * System jobs / console must use withoutGlobalScope(TenantScope::class).
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! auth()->check()) {
            return;
        }

        $builder->where($model->qualifyColumn('user_id'), auth()->id());
    }
}
