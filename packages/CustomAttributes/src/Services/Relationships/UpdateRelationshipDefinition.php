<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\Relationships;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\LinkSide;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Events\RelationshipLinkClosed;
use Relaticle\CustomAttributes\Exceptions\RelationshipDefinitionDoesNotExistException;
use Relaticle\CustomAttributes\Models\CustomAttributeLink;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

/**
 * The ends of a relationship are locked once it exists (spec 2.3), so the only thing left to
 * change is its cardinality. Narrowing an end to a single record keeps that record's first
 * edge and closes the rest, which the caller has to confirm.
 */
final readonly class UpdateRelationshipDefinition
{
    /**
     * @throws ValidationException
     */
    public function execute(CustomAttributeRelationship $definition, RelationshipCardinality $cardinality, bool $keepFirst = false): CustomAttributeRelationship
    {
        return DB::transaction(function () use ($definition, $cardinality, $keepFirst): CustomAttributeRelationship {
            $locked = $this->lock($definition->getKey());

            if ($locked->cardinality === $cardinality) {
                return $locked;
            }

            $narrowed = $this->narrowedEnds($locked->cardinality, $cardinality);

            if ($narrowed !== [] && ! $keepFirst) {
                throw ValidationException::withMessages([
                    'cardinality' => __('custom-attributes::custom-attributes.relationships.errors.keep_first_required'),
                ]);
            }

            $events = $narrowed === [] ? [] : $this->closeSurplus($locked, $narrowed, now());

            $locked->update(['cardinality' => $cardinality]);

            DB::afterCommit(static function () use ($events): void {
                foreach ($events as $event) {
                    event($event);
                }
            });

            return $locked;
        });
    }

    /**
     * Writers serialize on the definition row, so the narrowing that decides which edges
     * survive takes the same lock rather than racing them.
     */
    private function lock(int|string $key): CustomAttributeRelationship
    {
        return CustomAttributes::newRelationshipModel()
            ->newQuery()
            ->withoutGlobalScope(TenantScope::class)
            ->whereKey($key)
            ->lockForUpdate()
            ->first() ?? throw RelationshipDefinitionDoesNotExistException::whenLinking($key);
    }

    /**
     * The ends that go from holding many edges to holding one.
     *
     * @return list<LinkSide>
     */
    private function narrowedEnds(RelationshipCardinality $from, RelationshipCardinality $to): array
    {
        $ends = [];

        foreach (LinkSide::cases() as $side) {
            if (! $from->isSingleOn($side) && $to->isSingleOn($side)) {
                $ends[] = $side;
            }
        }

        return $ends;
    }

    /**
     * The first edge a record holds on a narrowed end is the one it keeps, in the order the
     * lists were written. The rest are closed, never deleted, so the history keeps them.
     *
     * @param  list<LinkSide>  $ends
     * @return array<int, RelationshipLinkClosed>
     */
    private function closeSurplus(CustomAttributeRelationship $definition, array $ends, CarbonInterface $now): array
    {
        $taken = [];
        $events = [];

        $links = CustomAttributes::newLinkModel()
            ->newQuery()
            ->withoutGlobalScope(TenantScope::class)
            ->where('relationship_id', $definition->getKey())
            ->whereNull('active_until')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($links as $link) {
            $holders = $this->holders($definition, $link, $ends);

            if (array_intersect($holders, $taken) !== []) {
                $link->close($now);
                $events[] = new RelationshipLinkClosed($link, $definition, null, CustomAttributes::writeContext());

                continue;
            }

            $taken = [...$taken, ...$holders];
        }

        return $events;
    }

    /**
     * A directional edge holds its ends apart, so a self relation counts a record once per
     * end: the record something reports to is not the record reporting to it. Only a
     * symmetric edge, canonicalized by value, is counted by value (CardinalityGuard::targetAndHolder()).
     *
     * @param  list<LinkSide>  $ends
     * @return array<int, string>
     */
    private function holders(CustomAttributeRelationship $definition, CustomAttributeLink $link, array $ends): array
    {
        $holders = [];

        foreach ($ends as $end) {
            $holders[] = $definition->is_symmetric
                ? sprintf('%s:%s', $link->{$end->typeColumn()}, $link->{$end->idColumn()})
                : sprintf('%s:%s:%s', $end->value, $link->{$end->typeColumn()}, $link->{$end->idColumn()});
        }

        return $holders;
    }
}
