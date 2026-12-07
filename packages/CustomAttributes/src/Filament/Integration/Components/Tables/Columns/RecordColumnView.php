<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Data\AvatarConfiguration;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Support\RecordChips;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

/**
 * Custom Filament column that renders records using a blade view.
 */
final class RecordColumnView extends Column
{
    protected string $view = 'custom-attributes::tables.columns.record-column';

    private ?CustomAttribute $customAttribute = null;

    private bool $multiple = false;

    private ?EntityConfigurationData $entity = null;

    /** @var array<int|string, Model|null>|null */
    private ?array $relatedRecords = null;

    public function customAttribute(CustomAttribute $customAttribute): static
    {
        $this->customAttribute = $customAttribute;
        $entityType = $customAttribute->targetEntityType();

        if ($entityType !== null) {
            $this->entity = Entities::getEntity($entityType);
            $this->multiple = $customAttribute->allowsMultipleRecords();
        }

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    /**
     * Chips are what a paired relationship draws. A record column keeps the row of linked
     * names it has always drawn.
     */
    public function getChipsView(): ?string
    {
        return $this->customAttribute?->supportsPairing() === true
            ? 'custom-attributes::records.chips'
            : null;
    }

    /**
     * @return array<int, array{id: string, name: string, avatarUrl: ?string, avatarShape: string, icon: ?string, url: ?string, provenance: ?string}>
     */
    public function getRecords(Model $record): array
    {
        if (! $record instanceof HasCustomAttributes || ! $this->customAttribute instanceof CustomAttribute) {
            return [];
        }

        $value = $record->getCustomAttributeValue($this->customAttribute);
        $recordIds = match (true) {
            $value === null => [],
            is_array($value) => $value,
            default => [$value],
        };

        if (! $this->entity instanceof EntityConfigurationData || $recordIds === []) {
            return [];
        }

        $related = $this->relatedRecords($recordIds);
        $chips = resolve(RecordChips::class);

        return $chips->chips(
            $this->entity,
            array_values(array_filter(array_map(fn (int|string $id): ?Model => $related[$id] ?? null, array_unique($recordIds)))),
            $recordIds,
            $this->provenance($chips, $record),
        );
    }

    /**
     * The first row loads the linked records of the whole page, so the rest cost no query.
     *
     * @param  array<int, int|string>  $recordIds
     * @return array<int|string, Model|null>
     */
    private function relatedRecords(array $recordIds): array
    {
        if ($this->relatedRecords === null) {
            $this->relatedRecords = [];
            $recordIds = [...$recordIds, ...$this->pageRecordIds()];
        }

        $missing = array_values(array_diff(array_unique($recordIds), array_keys($this->relatedRecords)));

        if ($missing !== [] && $this->entity instanceof EntityConfigurationData) {
            $this->relatedRecords += array_fill_keys($missing, null);

            foreach ($this->withAvatarRelations($this->entity->newQuery()->whereKey($missing)->get()) as $relatedRecord) {
                $this->relatedRecords[$relatedRecord->getKey()] = $relatedRecord;
            }
        }

        return $this->relatedRecords;
    }

    /**
     * @param  EloquentCollection<int, Model>  $records
     * @return EloquentCollection<int, Model>
     */
    private function withAvatarRelations(EloquentCollection $records): EloquentCollection
    {
        $probe = $records->withRelationshipAutoloading()->first();
        $avatar = $this->entity?->getAvatarConfiguration();

        if (! $probe instanceof Model || ! $avatar instanceof AvatarConfiguration || ! $avatar->hasAttribute()) {
            return $records;
        }

        // Only the avatar accessor knows the relations it reads, and media's forced loadMissing skips autoloading.
        $probe->getAttribute($avatar->attribute);

        return $records->loadMissing(array_keys($probe->getRelations()));
    }

    /**
     * @return array<int, int|string>
     */
    private function pageRecordIds(): array
    {
        $records = $this->getLivewire()->getTableRecords();

        return collect($records instanceof Collection ? $records->all() : $records->items())
            ->filter(fn (mixed $record): bool => $record instanceof HasCustomAttributes)
            ->flatMap(fn (HasCustomAttributes $record): array => Arr::wrap($record->getCustomAttributeValue($this->customAttribute)))
            ->filter(fn (mixed $id): bool => is_int($id) || (is_string($id) && $id !== ''))
            ->values()
            ->all();
    }

    /**
     * A table page reads provenance from the edges it already loaded. Loading the actor here
     * would be a query per row, so the host eager loads outgoingLinks.createdBy and
     * incomingLinks.createdBy, or the chip says nothing about where the link came from.
     *
     * Both link relations have to be loaded, not either: the reader falls back to SQL as soon
     * as one relation it needs for the direction is missing, which is the per-row query this
     * guard exists to prevent.
     *
     * @return array<string, string>
     */
    private function provenance(RecordChips $chips, HasCustomAttributes $subject): array
    {
        if (! $subject instanceof Model || ! $this->customAttribute instanceof CustomAttribute) {
            return [];
        }

        if (! $subject->relationLoaded('outgoingLinks') || ! $subject->relationLoaded('incomingLinks')) {
            return [];
        }

        return $chips->provenance($subject, $this->customAttribute);
    }
}
