<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Livewire\Concerns;

use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Support\CodeGenerator;

trait CreatesCustomFields
{
    protected function mutateFieldData(array $data, string $entityType): array
    {
        if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
            $data[config('custom-fields.database.column_names.tenant_foreign_key')] = TenantContextService::getCurrentTenantId();
        }

        if (FeatureManager::isEnabled(CustomFieldsFeature::FIELD_CODE_AUTO_GENERATE) && blank($data['code'] ?? null)) {
            $data['code'] = CodeGenerator::generateUniqueFieldCode($data['name'], $entityType);
        }

        return [
            ...$data,
            'entity_type' => $entityType,
        ];
    }

    protected function storeField(array $data): void
    {
        $options = collect($data['options'] ?? [])
            ->filter()
            ->values()
            ->map(function (array $option, int $index): array {
                $option['sort_order'] = $index;

                if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
                    $option[config('custom-fields.database.column_names.tenant_foreign_key')] = TenantContextService::getCurrentTenantId();
                }

                return $option;
            });

        unset($data['options']);

        DB::transaction(function () use ($data, $options): void {
            CustomFields::newCustomFieldModel()->create($data)->options()->createMany($options);
        });
    }
}
