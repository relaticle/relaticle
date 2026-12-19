<?php

declare(strict_types=1);

namespace App\Queries\CustomAttributes;

use App\Models\ActivityLog\Activity;
use App\Models\ActivityLog\Scopes\WorkspaceScope;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Relaticle\CustomAttributes\Enums\WriteSource;

final readonly class OpenValueQuery
{
    public function open(People|Company $record, CustomAttribute $attribute): bool
    {
        if ($this->filled($record->getCustomAttributeValue($attribute))) {
            return false;
        }

        // A record link keeps no value row, so the change log is the only place its clear is kept.
        if ($attribute->requiresRelationship()) {
            return ! $this->clearedByMember($record, $attribute->code);
        }

        return $this->valueRow($record, $attribute)?->cleared_at === null;
    }

    public function openRelation(People|Company $record, string $relation): bool
    {
        return blank($record->getAttribute("{$relation}_id")) && ! $this->clearedByMember($record, $relation);
    }

    // A column such as a record's name keeps no source, so only its value is compared.
    public function holds(People|Company $record, CustomAttribute|string $target, mixed $value, ?WriteSource $source = null): bool
    {
        if (is_string($target)) {
            return filled($value) && $this->listed($record->getAttribute($target)) === $this->listed($value);
        }

        $current = $record->getCustomAttributeValue($target);

        return $this->filled($current) && $this->listed($current) === $this->listed($value)
            && (! $source instanceof WriteSource || $this->valueRow($record, $target)?->source === $source);
    }

    /** @return list<string> */
    private function listed(mixed $value): array
    {
        $items = array_map(
            static fn (mixed $item): string => $item instanceof CarbonInterface ? $item->toDateString() : trim((string) $item),
            array_values(Arr::wrap(is_iterable($value) ? collect($value)->all() : $value)),
        );
        sort($items);

        return $items;
    }

    private function filled(mixed $value): bool
    {
        return is_iterable($value) ? collect($value)->contains(filled(...)) : filled($value);
    }

    private function valueRow(People|Company $record, CustomAttribute $attribute): ?CustomAttributeValue
    {
        $record->loadMissing('customAttributeValues');
        $row = $record->customAttributeValues
            ->first(fn (CustomAttributeValue $value): bool => $value->custom_attribute_id === $attribute->getKey());

        return $row instanceof CustomAttributeValue ? $row : null;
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
