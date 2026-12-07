<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Observers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldRelationship;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Services\Relationships\DeleteRelationshipDefinition;
use RuntimeException;

final class CustomFieldObserver
{
    /**
     * Prevent modification of protected attributes on system-defined fields. A type change is
     * allowed only within one storage representation, such as select to status.
     */
    public function updating(CustomField $customField): void
    {
        if (! $customField->getOriginal('system_defined')) {
            return;
        }

        throw_if(
            $customField->isDirty(['name', 'code']) || ($customField->isDirty('type') && ! $this->isStorageCompatibleTypeChange($customField)),
            RuntimeException::class,
            'Cannot modify name, code, or type of system-defined fields.',
        );
    }

    /**
     * The slots are read while the field row still exists: the foreign keys set them to null
     * by the time the delete lands.
     */
    public function deleting(CustomField $customField): void
    {
        $this->unpairRelationshipSlots($customField);
    }

    public function deleted(CustomField $customField): void
    {
        $customField->options()->delete();

        $customField->values()->delete();
    }

    private function isStorageCompatibleTypeChange(CustomField $customField): bool
    {
        $originalDataType = CustomFieldsType::getFieldType($customField->getOriginal('type'))?->dataType;
        $newDataType = CustomFieldsType::getFieldType($customField->type)?->dataType;

        return $originalDataType !== null && $originalDataType === $newDataType;
    }

    /**
     * Losing one slot leaves the definition and its edges to the partner field. The field is
     * already identified, so the lookup ignores the bound tenant.
     */
    private function unpairRelationshipSlots(CustomField $customField): void
    {
        DB::transaction(function () use ($customField): void {
            $definitions = CustomFields::newRelationshipModel()
                ->newQuery()
                ->withoutGlobalScope(TenantScope::class)
                ->where(fn (Builder $query): Builder => $query
                    ->where('from_field_id', $customField->getKey())
                    ->orWhere('to_field_id', $customField->getKey()))
                ->get();

            foreach ($definitions as $definition) {
                $this->unpair($definition, $customField);
            }
        });
    }

    private function unpair(CustomFieldRelationship $definition, CustomField $customField): void
    {
        $key = (string) $customField->getKey();

        $fromFieldId = (string) $definition->from_field_id === $key ? null : $definition->from_field_id;
        $toFieldId = (string) $definition->to_field_id === $key ? null : $definition->to_field_id;

        $definition->forceFill([
            'from_field_id' => $fromFieldId,
            'to_field_id' => $toFieldId,
        ])->save();

        if ($fromFieldId === null && $toFieldId === null) {
            resolve(DeleteRelationshipDefinition::class)->execute($definition);
        }
    }
}
