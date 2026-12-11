<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\ValueResolver;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeLink;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;

/**
 * Scans a set of loaded host records for their custom-attribute lookup references
 * and primes the LookupCache with one query per target entity type.
 *
 * Called by scopeWithCustomAttributeValues's afterQuery hook so tables and
 * infolists get batched lookup resolution for free.
 */
final readonly class LookupPreloader
{
    public function __construct(
        private LookupCache $cache,
        private LookupAttributeResolver $attributes,
    ) {}

    /**
     * @param  EloquentCollection<int, Model>  $records
     */
    public function preload(EloquentCollection $records): void
    {
        if ($records->isEmpty()) {
            return;
        }

        $idsByLookupType = [];

        foreach ($records as $record) {
            if (! $record instanceof HasCustomAttributes) {
                continue;
            }

            foreach ($this->linkedEnds($record) as $linkedType => $linkedIds) {
                foreach ($linkedIds as $linkedId) {
                    $idsByLookupType[$linkedType][] = $linkedId;
                }
            }

            if (! $record->relationLoaded('customAttributeValues')) {
                continue;
            }

            /** @var iterable<CustomAttributeValue> $values */
            $values = $record->getRelation('customAttributeValues');

            foreach ($values as $value) {
                $field = $value->customAttribute;

                if (! $field instanceof CustomAttribute) {
                    continue;
                }

                $lookupType = $field->targetEntityType();

                if ($lookupType === null) {
                    continue;
                }

                foreach ($this->scalarIdsFromValue($value->getValue()) as $id) {
                    $idsByLookupType[$lookupType][] = $id;
                }
            }
        }

        $this->cacheTitles($idsByLookupType);
    }

    /**
     * @param  array<string, list<int|string>>  $idsByLookupType
     */
    private function cacheTitles(array $idsByLookupType): void
    {
        foreach ($idsByLookupType as $lookupType => $ids) {
            $missing = $this->cache->missing($lookupType, $ids);

            if ($missing === []) {
                continue;
            }

            [$lookupInstance, $recordTitleAttribute] = $this->attributes->resolve($lookupType);

            $titles = $lookupInstance->newQuery()
                ->whereIn('id', $missing)
                ->pluck($recordTitleAttribute, 'id')
                ->map(static fn (mixed $title): string => (string) $title)
                ->all();

            $this->cache->remember($lookupType, $titles);
        }
    }

    /**
     * Record fields keep no value row, so their titles come off the loaded edges instead.
     *
     * @return array<string, array<int, int|string>>
     */
    private function linkedEnds(Model $record): array
    {
        $ends = [];

        foreach (['outgoingLinks' => 'to', 'incomingLinks' => 'from'] as $relation => $end) {
            if (! $record->relationLoaded($relation)) {
                continue;
            }

            /** @var iterable<CustomAttributeLink> $links */
            $links = $record->getRelation($relation);

            foreach ($links as $link) {
                $ends[$link->{$end.'_entity_type'}][] = $link->{$end.'_entity_id'};
            }
        }

        return $ends;
    }

    /**
     * @return array<int, int|string>
     */
    private function scalarIdsFromValue(mixed $value): array
    {
        if (in_array($value, [null, '', []], true)) {
            return [];
        }

        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        $candidates = is_array($value) ? $value : [$value];

        return array_values(array_filter(
            $candidates,
            static fn (mixed $id): bool => is_int($id) || (is_string($id) && $id !== ''),
        ));
    }
}
