<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

final class SortOrderScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        // The attributes a workspace starts with hold no sort order, so the ID keeps them in the order they were made.
        $builder->orderBy('sort_order')->orderBy($model->getQualifiedKeyName());
    }
}
