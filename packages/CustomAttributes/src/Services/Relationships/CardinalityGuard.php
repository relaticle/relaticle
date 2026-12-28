<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\Relationships;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Data\LinkEnd;
use Relaticle\CustomAttributes\Enums\LinkSide;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeLink;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;

/**
 * The friendly half of cardinality enforcement: what a payload would break, in
 * the same words on every path, before the ledger is touched.
 *
 * @internal
 */
final readonly class CardinalityGuard
{
    /**
     * Whether taking a record could take it away from another holder. A relationship whose far
     * end holds many never can, so a picker skips the round trip that asks.
     */
    public function canTakeFromHolder(CustomAttribute $customAttribute): bool
    {
        $definition = $customAttribute->relationshipDefinition();

        return $definition instanceof CustomAttributeRelationship
            && $this->endHoldsOne($definition, $definition->writeEnd($customAttribute)->side->opposite());
    }

    /**
     * What the writer would refuse for one candidate, so a picker can confirm the move
     * inline instead of failing on save.
     */
    public function holderConflict(CustomAttribute $customAttribute, int|string|null $recordId, string $targetId): ?string
    {
        $definition = $customAttribute->relationshipDefinition();

        return $definition instanceof CustomAttributeRelationship
            ? $this->violations($definition, $definition->writeEnd($customAttribute), $recordId, [$targetId])[0] ?? null
            : null;
    }

    /**
     * @param  LinkEnd  $end  The end the writing record sits on.
     * @param  array<int, int|string>  $targetIds
     * @param  array<int, string>  $confirmed  Ids the caller agreed to take from their holder.
     * @return array<int, string>
     */
    public function violations(
        CustomAttributeRelationship $definition,
        LinkEnd $end,
        int|string|null $recordId,
        array $targetIds,
        array $confirmed = [],
    ): array {
        $targets = $this->normalize($targetIds);
        $messages = [];
        $far = $definition->end($end->side->opposite());

        if ($this->endHoldsOne($definition, $end->side) && count($targets) > 1) {
            $messages[] = __('custom-attributes::custom-attributes.relationships.errors.single_value');
        }

        if ($targets === []) {
            return $messages;
        }

        if (! $this->endHoldsOne($definition, $far->side)) {
            return $messages;
        }

        // The confirmation belongs to the record it was given for, so every other holder
        // in the same payload is still reported.
        $holders = array_filter(
            $this->holders($definition, $end, $recordId, $targets),
            static fn (int|string $targetId): bool => ! in_array((string) $targetId, $confirmed, true),
            ARRAY_FILTER_USE_KEY,
        );

        $recordLabels = $this->labels($far->entityType, array_keys($holders));
        $holderLabels = $this->labels($end->entityType, array_values($holders));

        foreach ($holders as $targetId => $holderId) {
            $messages[] = __('custom-attributes::custom-attributes.relationships.errors.already_linked', [
                'record' => $recordLabels[(string) $targetId] ?? (string) $targetId,
                'holder' => $holderLabels[(string) $holderId] ?? (string) $holderId,
            ]);
        }

        return $messages;
    }

    /**
     * The record already on the far end of an edge is the one a write would displace, so a
     * record keeping its own link reports nothing.
     *
     * @param  array<int, string>  $targets
     * @return array<int|string, int|string>
     */
    private function holders(CustomAttributeRelationship $definition, LinkEnd $end, int|string|null $recordId, array $targets): array
    {
        $links = $this->activeLinks($definition)
            ->where(function (Builder $nested) use ($definition, $end, $targets): void {
                foreach ($this->targetEnds($definition, $end) as $targetEnd) {
                    $nested->orWhere(fn (Builder $side): Builder => $side
                        ->where($targetEnd->typeColumn(), $targetEnd->entityType)
                        ->whereIn($targetEnd->idColumn(), $targets));
                }
            })
            ->get();

        $holders = [];

        foreach ($links as $link) {
            [$targetId, $holderId] = $this->targetAndHolder($link, $definition, $end, $targets);

            if ($targetId === null) {
                continue;
            }

            if ((string) $holderId === (string) $recordId) {
                continue;
            }

            $holders[$targetId] ??= $holderId;
        }

        return $holders;
    }

    /**
     * A directional edge is read by end: two entity types share one id space often enough
     * that finding the target by value would name the wrong pair. Only a symmetric edge,
     * canonicalized by value, has to be read that way.
     *
     * @param  array<int, string>  $targets
     * @return array{0: ?string, 1: int|string}
     */
    private function targetAndHolder(CustomAttributeLink $link, CustomAttributeRelationship $definition, LinkEnd $end, array $targets): array
    {
        if (! $definition->is_symmetric) {
            $targetId = (string) $link->{$end->side->opposite()->idColumn()};

            return [
                in_array($targetId, $targets, true) ? $targetId : null,
                $link->{$end->idColumn()},
            ];
        }

        $fromId = (string) $link->from_entity_id;
        $toId = (string) $link->to_entity_id;

        if (in_array($toId, $targets, true)) {
            return [$toId, $link->from_entity_id];
        }

        if (in_array($fromId, $targets, true)) {
            return [$fromId, $link->to_entity_id];
        }

        return [null, $toId];
    }

    /**
     * A symmetric definition stores its ends least first, so a target can sit on either.
     *
     * @return list<LinkEnd>
     */
    private function targetEnds(CustomAttributeRelationship $definition, LinkEnd $end): array
    {
        if ($definition->is_symmetric) {
            return [$definition->end(LinkSide::From), $definition->end(LinkSide::To)];
        }

        return [$definition->end($end->side->opposite())];
    }

    /**
     * @return Builder<CustomAttributeLink>
     */
    private function activeLinks(CustomAttributeRelationship $definition): Builder
    {
        return CustomAttributes::newLinkModel()
            ->newQuery()
            ->where('relationship_id', $definition->getKey())
            ->whereNull('active_until');
    }

    /**
     * @param  array<int, int|string>  $keys
     * @return array<string, string>
     */
    private function labels(string $entityType, array $keys): array
    {
        $entity = Entities::getEntity($entityType);

        if (! $entity instanceof EntityConfigurationData || $keys === []) {
            return [];
        }

        $attribute = $entity->getPrimaryAttribute();

        // A trashed record still holds its edges, so it is named like any other.
        return $entity->newQuery()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereKey(array_unique($keys))
            ->get()
            ->mapWithKeys(static fn (Model $record): array => [(string) $record->getKey() => $record->getAttribute($attribute)])
            ->filter(static fn (mixed $title): bool => is_scalar($title) && (string) $title !== '')
            ->map(static fn (mixed $title): string => (string) $title)
            ->all();
    }

    /**
     * Whether a record on the given end holds a single record on the other. The picker asks
     * before it offers to move a record, so the offer and the refusal read the same rule.
     */
    public function endHoldsOne(CustomAttributeRelationship $definition, LinkSide $side): bool
    {
        return $definition->cardinality->isSingleOn($side);
    }

    /**
     * @param  array<int, int|string>  $targetIds
     * @return array<int, string>
     */
    private function normalize(array $targetIds): array
    {
        return array_values(array_unique(array_map(
            static fn (int|string $id): string => (string) $id,
            $targetIds,
        )));
    }
}
