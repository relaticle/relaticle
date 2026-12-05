<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Migrations;

use Exception;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Contracts\CustomsFieldsMigrators;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Data\CustomFieldData;
use Relaticle\CustomAttributes\Data\CustomFieldSectionData;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\Exceptions\CustomFieldAlreadyExistsException;
use Relaticle\CustomAttributes\Exceptions\CustomFieldDoesNotExistException;
use Relaticle\CustomAttributes\Exceptions\FieldTypeNotOptionableException;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\CustomField;
use Throwable;

final class CustomFieldsMigrator implements CustomsFieldsMigrators
{
    private int|string|null $tenantId = null;

    private CustomFieldData $customFieldData;

    private ?CustomField $customField = null;

    public function setTenantId(int|string|null $tenantId = null): void
    {
        $this->tenantId = $tenantId;
    }

    public function find(string $model, string $code): CustomFieldsMigrator
    {
        $this->customField = CustomFields::newCustomFieldModel()
            ->query()
            ->forMorphEntity((Entities::getEntity($model)?->getAlias()) ?? $model)
            ->where('code', $code)
            ->firstOrFail();

        $this->customFieldData = CustomFieldData::from($this->customField);

        return $this;
    }

    /**
     * @param  class-string  $model
     */
    public function new(
        string $model,
        CustomFieldData $fieldData
    ): CustomFieldsMigrator {
        $entityType = (Entities::getEntity($model)?->getAlias()) ?? $model;
        $fieldData->entityType = $entityType;

        // Only set section entityType when sections are enabled
        if ($fieldData->section instanceof CustomFieldSectionData && FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_SECTIONS)) {
            $fieldData->section->entityType = $entityType;
        }

        $this->customFieldData = $fieldData;

        return $this;
    }

    /**
     * @throws FieldTypeNotOptionableException
     */
    public function options(array $options): CustomFieldsMigrator
    {
        throw_unless($this->isCustomFieldTypeOptionable(), FieldTypeNotOptionableException::class);

        $this->customFieldData->options = $options;

        return $this;
    }

    /**
     * @throws FieldTypeNotOptionableException
     */
    public function lookupType(string $model): CustomFieldsMigrator
    {
        throw_unless($this->isCustomFieldTypeOptionable(), FieldTypeNotOptionableException::class);

        $this->customFieldData->lookupType = (Entities::getEntity($model)?->getAlias()) ?? $model;

        return $this;
    }

    /**
     * @throws CustomFieldAlreadyExistsException
     * @throws Exception|Throwable
     */
    public function create(): CustomField
    {
        if (
            $this->isCustomFieldExists(
                $this->customFieldData->entityType,
                $this->customFieldData->code,
                $this->tenantId
            )
        ) {
            throw CustomFieldAlreadyExistsException::whenAdding(
                $this->customFieldData->code
            );
        }

        try {
            DB::beginTransaction();

            $data = $this->customFieldData
                ->except('section', 'options')
                ->toArray();

            if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
                $data[config('custom-fields.database.column_names.tenant_foreign_key')] =
                    $this->tenantId;
            }

            // Only create/update section when sections are enabled
            if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_SECTIONS) && $this->customFieldData->section instanceof CustomFieldSectionData) {
                $sectionData = $this->customFieldData->section->toArray();
                $sectionAttributes = [
                    'entity_type' => $this->customFieldData->entityType,
                    'code' => $this->customFieldData->section->code,
                ];

                if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
                    $sectionData[config('custom-fields.database.column_names.tenant_foreign_key')] = $this->tenantId;
                    $sectionAttributes[config('custom-fields.database.column_names.tenant_foreign_key')] = $this->tenantId;
                }

                $section = CustomFields::newSectionModel()->updateOrCreate(
                    $sectionAttributes,
                    $sectionData
                );

                $data['custom_field_section_id'] = $section->getKey();
            }

            $customField = CustomFields::newCustomFieldModel()
                ->query()
                ->create($data);

            if (
                $this->isCustomFieldTypeOptionable() &&
                ($this->customFieldData->options !== null &&
                    $this->customFieldData->options !== [])
            ) {
                $this->createOptions(
                    $customField,
                    $this->customFieldData->options
                );
            }

            DB::commit();

            return $customField;
        } catch (Exception $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    /**
     * @throws CustomFieldDoesNotExistException|Throwable
     */
    public function update(array $data): void
    {
        if (! $this->customField->exists) {
            throw CustomFieldDoesNotExistException::whenUpdating(
                $this->customFieldData->code
            );
        }

        try {
            DB::beginTransaction();

            // Create a new CustomFieldData instance with the updated data
            $existingData = $this->customFieldData->toArray();
            $mergedData = array_merge($existingData, $data);
            $this->customFieldData = CustomFieldData::from($mergedData);

            $updateData = $this->customFieldData->toArray();

            if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
                $updateData[config('custom-fields.database.column_names.tenant_foreign_key')] = $this->tenantId;
            }

            $this->customField->update($updateData);

            if (
                $this->isCustomFieldTypeOptionable() &&
                ($this->customFieldData->options !== null &&
                    $this->customFieldData->options !== [])
            ) {
                $this->customField->options()->delete();
                $this->createOptions(
                    $this->customField,
                    $this->customFieldData->options
                );
            }

            DB::commit();
        } catch (Exception $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    /**
     * @throws CustomFieldDoesNotExistException
     */
    public function delete(): void
    {
        if (! $this->customField instanceof CustomField) {
            throw CustomFieldDoesNotExistException::whenDeleting(
                $this->customFieldData->code
            );
        }

        $this->customField->delete();
    }

    /**
     * @throws CustomFieldDoesNotExistException
     */
    public function activate(): void
    {
        if (! $this->customField instanceof CustomField) {
            throw CustomFieldDoesNotExistException::whenActivating(
                $this->customFieldData->code
            );
        }

        if ($this->customField->isActive()) {
            return;
        }

        $this->customField->activate();
    }

    /**
     * @throws CustomFieldDoesNotExistException
     */
    public function deactivate(): void
    {
        if (! $this->customField instanceof CustomField) {
            throw CustomFieldDoesNotExistException::whenDeactivating(
                $this->customFieldData->code
            );
        }

        if (! $this->customField->isActive()) {
            return;
        }

        $this->customField->deactivate();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function createOptions(
        CustomField $customField,
        array $options
    ): void {
        $customField->options()->createMany(
            collect($options)
                ->map(function (mixed $value, mixed $key): array {
                    $data = [
                        'name' => $value,
                        'sort_order' => $key,
                    ];

                    if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
                        $data[config(
                            'custom-fields.database.column_names.tenant_foreign_key'
                        )] = $this->tenantId;
                    }

                    return $data;
                })
                ->all()
        );
    }

    private function isCustomFieldExists(
        string $model,
        string $code,
        int|string|null $tenantId = null
    ): bool {
        return CustomFields::newCustomFieldModel()
            ->query()
            ->forMorphEntity($model)
            ->where('code', $code)
            ->when(
                FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY) && $tenantId,
                fn (mixed $query) => $query->where(
                    config('custom-fields.database.column_names.tenant_foreign_key'),
                    $tenantId
                )
            )
            ->exists();
    }

    private function isCustomFieldTypeOptionable(): bool
    {
        return CustomFieldsType::getFieldType($this->customFieldData->type)->dataType->isChoiceField();
    }
}
