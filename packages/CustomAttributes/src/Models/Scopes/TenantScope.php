<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class TenantScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY)) {
            return;
        }

        $tenantId = TenantContextService::getCurrentTenantId();

        if ($tenantId !== null) {
            $builder->where(config('custom-attributes.database.column_names.tenant_foreign_key'), $tenantId);

            return;
        }

        if (TenantContextService::readsAcrossTenants()) {
            return;
        }

        $builder->whereRaw('1 = 0');
    }
}
