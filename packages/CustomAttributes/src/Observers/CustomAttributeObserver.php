<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Observers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Services\Relationships\DeleteRelationshipDefinition;
use RuntimeException;

final class CustomAttributeObserver
{
    /**
     * Prevent modification of protected attributes on system-defined fields. A type change is
     * allowed only within one storage representation, such as select to status.
     */
    public function updating(CustomAttribute $customAttribute): void
    {
        if (! $customAttribute->getOriginal('system_defined')) {
            return;
        }

        throw_if(
            $customAttribute->isDirty(['name', 'code']) || ($customAttribute->isDirty('type') && ! $this->isStorageCompatibleTypeChange($customAttribute)),
            RuntimeException::class,
            'Cannot modify name, code, or type of system-defined fields.',
        );
    }

    /**
     * The slots are read while the field row still exists: the foreign keys set them to null
     * by the time the delete lands.
     */
    public function deleting(CustomAttribute $customAttribute): void
    {
        $this->unpairRelationshipSlots($customAttribute);
    }

    public function deleted(CustomAttribute $customAttribute): void
    {
        $customAttribute->options()->delete();

        $customAttribute->values()->delete();
    }

    private function isStorageCompatibleTypeChange(CustomAttribute $customAttribute): bool
    {
        $originalDataType = CustomAttributesType::getFieldType($customAttribute->getOriginal('type'))?->dataType;
        $newDataType = CustomAttributesType::getFieldType($customAttribute->type)?->dataType;

        return $originalDataType !== null && $originalDataType === $newDataType;
    }

    /**
     * Losing one slot leaves the definition and its edges to the partner field. The field is
     * already identified, so the lookup ignores the bound tenant.
     */
    private function unpairRelationshipSlots(CustomAttribute $customAttribute): void
    {
        DB::transaction(function () use ($customAttribute): void {
            $definitions = CustomAttributes::newRelationshipModel()
                ->newQuery()
                ->withoutGlobalScope(TenantScope::class)
                ->where(fn (Builder $query): Builder => $query
                    ->where('from_field_id', $customAttribute->getKey())
                    ->orWhere('to_field_id', $customAttribute->getKey()))
                ->get();

            foreach ($definitions as $definition) {
                $this->unpair($definition, $customAttribute);
            }
        });
    }

    private function unpair(CustomAttributeRelationship $definition, CustomAttribute $customAttribute): void
    {
        $key = (string) $customAttribute->getKey();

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
