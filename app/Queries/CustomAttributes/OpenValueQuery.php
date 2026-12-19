<?php

declare(strict_types=1);

namespace App\Queries\CustomAttributes;

use App\Models\ActivityLog\Activity;
use App\Models\ActivityLog\Scopes\WorkspaceScope;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;

final readonly class OpenValueQuery
{
    public function open(People|Company $record, CustomAttribute $attribute): bool
    {
        $value = $record->getCustomAttributeValue($attribute);
        if (is_iterable($value) ? collect($value)->contains(filled(...)) : filled($value)) {
            return false;
        }

        // No row means nothing was ever written. Creating a record writes blank rows too,
        // so only the change log tells a member's clear apart.
        if (! $attribute->requiresRelationship() && ! $this->hasValueRow($record, $attribute)) {
            return true;
        }

        return ! $this->clearedByMember($record, $attribute->code);
    }

    public function openRelation(People|Company $record, string $relation): bool
    {
        return blank($record->getAttribute("{$relation}_id")) && ! $this->clearedByMember($record, $relation);
    }

    private function hasValueRow(People|Company $record, CustomAttribute $attribute): bool
    {
        $record->loadMissing('customAttributeValues');

        return $record->customAttributeValues
            ->contains(fn (CustomAttributeValue $value): bool => $value->custom_attribute_id === $attribute->getKey());
    }

    private function clearedByMember(People|Company $record, string $code): bool
    {
        $last = Activity::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $record->workspace_id)
            ->forSubject($record)
            ->changingAttribute($code)
            ->latest('id')
            ->first();

        return $last instanceof Activity
            && blank(data_get($last->attributeChange($code), 'new.value'))
            && $last->source?->namesActor() !== true;
    }
}
