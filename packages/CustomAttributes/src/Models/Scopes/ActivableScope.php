<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

final class ActivableScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     *
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (method_exists($model, 'getQualifiedActiveColumn')) {
            $builder->where($model->getQualifiedActiveColumn(), true);
        }
    }
}
