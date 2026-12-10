<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Livewire\Attributes\Renderless;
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

    private const int VISIBLE = 1;

    /** @var array<int|string, bool>|null */
    private ?array $existingIds = null;

    /** @var array<int|string, Model>|null */
    private ?array $visibleRecords = null;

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
     * The chips the cell draws. A cell shows one record and a count of the rest, and the rest
     * are fetched only when the count is opened.
     *
     * @return array<int, array{id: string, name: string, avatarUrl: ?string, avatarShape: string, icon: ?string, url: ?string, provenance: ?string}>
     */
    public function getRecords(Model $record): array
    {
        if (! $this->entity instanceof EntityConfigurationData || ! $record instanceof HasCustomAttributes) {
            return [];
        }

        $visibleIds = array_slice($this->existingIds($this->linkedIds($record)), 0, self::VISIBLE);

        if ($visibleIds === []) {
            return [];
        }

        $chips = resolve(RecordChips::class);

        return $chips->chips(
            $this->entity,
            array_values(array_filter(array_map(fn (int|string $id): ?Model => $this->visibleRecords()[$id] ?? null, $visibleIds))),
            $visibleIds,
            $this->provenance($chips, $record),
        );
    }

    public function getHiddenCount(Model $record): int
    {
        if (! $record instanceof HasCustomAttributes) {
            return 0;
        }

        return max(0, count($this->existingIds($this->linkedIds($record))) - self::VISIBLE);
    }

    public function getEntityIcon(): ?string
    {
        return $this->entity?->getIcon();
    }

    /**
     * @return array<int, array{id: string, name: string, avatarUrl: ?string, avatarShape: string, icon: ?string, url: ?string, provenance: ?string}>
     */
    #[ExposedLivewireMethod]
    #[Renderless]
    public function getAllRecordsForJs(): array
    {
        $record = $this->getRecord();

        if (! $record instanceof HasCustomAttributes) {
            return [];
        }

        $chips = resolve(RecordChips::class);

        return $chips->build($this->entity, $this->linkedIds($record), $this->provenance($chips, $record));
    }

    /**
     * @return array<int, int|string>
     */
    private function linkedIds(HasCustomAttributes $record): array
    {
        if (! $this->customAttribute instanceof CustomAttribute) {
            return [];
        }

        return collect(Arr::wrap($record->getCustomAttributeValue($this->customAttribute)))
            ->filter(fn (mixed $id): bool => is_int($id) || (is_string($id) && $id !== ''))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The linked ids whose record still exists, in link order. The first call reads the keys
     * of every record the page links to in one query.
     *
     * @param  array<int, int|string>  $recordIds
     * @return array<int, int|string>
     */
    private function existingIds(array $recordIds): array
    {
        $lookup = $recordIds;

        if ($this->existingIds === null) {
            $this->existingIds = [];
            $lookup = [...$recordIds, ...collect($this->pageRecords())->flatMap(fn (HasCustomAttributes $row): array => $this->linkedIds($row))->all()];
        }

        $unchecked = array_values(array_diff(array_unique($lookup), array_keys($this->existingIds)));

        if ($unchecked !== [] && $this->entity instanceof EntityConfigurationData) {
            $this->existingIds += array_fill_keys($unchecked, false);

            foreach ($this->entity->newQuery()->whereKey($unchecked)->pluck($this->entity->createModelInstance()->getKeyName()) as $key) {
                $this->existingIds[$key] = true;
            }
        }

        return array_values(array_filter($recordIds, fn (int|string $id): bool => $this->existingIds[$id] ?? false));
    }

    /**
     * The records the page's cells draw, loaded once with their avatars.
     *
     * @return array<int|string, Model>
     */
    private function visibleRecords(): array
    {
        if ($this->visibleRecords !== null || ! $this->entity instanceof EntityConfigurationData) {
            return $this->visibleRecords ?? [];
        }

        $ids = collect([$this->getRecord(), ...$this->pageRecords()])
            ->filter(fn (mixed $row): bool => $row instanceof HasCustomAttributes)
            ->flatMap(fn (HasCustomAttributes $row): array => array_slice($this->existingIds($this->linkedIds($row)), 0, self::VISIBLE))
            ->unique()
            ->values()
            ->all();

        return $this->visibleRecords = resolve(RecordChips::class)
            ->withAvatarRelations($this->entity, $this->entity->newQuery()->whereKey($ids)->get())
            ->keyBy(fn (Model $model): int|string => $model->getKey())
            ->all();
    }

    /**
     * @return array<int, HasCustomAttributes>
     */
    private function pageRecords(): array
    {
        $records = $this->getLivewire()->getTableRecords();

        return collect($records instanceof Collection ? $records->all() : $records->items())
            ->filter(fn (mixed $record): bool => $record instanceof HasCustomAttributes)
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
