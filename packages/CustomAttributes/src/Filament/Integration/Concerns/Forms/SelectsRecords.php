<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms;

use Closure;
use Filament\Forms\Components\Concerns\HasNestedRecursiveValidationRules;
use Filament\Forms\Components\Concerns\HasPlaceholder;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Filament\Support\Concerns\HasExtraAlpineAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Attributes\Renderless;
use Relaticle\CustomAttributes\Data\AvatarConfiguration;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Data\RecordLinkPayload;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Support\RecordChips;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\QueryBuilders\EntitySearchQuery;

/**
 * The searchable record select both link inputs share: its settings, its state shape, and the
 * lookup queries. Each input stays final and calls setUpRecordSelect() from its own setUp().
 *
 * @internal
 *
 * @phpstan-require-extends Field
 */
trait SelectsRecords
{
    use HasExtraAlpineAttributes;
    use HasNestedRecursiveValidationRules;
    use HasPlaceholder;

    protected bool|Closure $allowMultiple = false;

    protected int|Closure $maxValues = 1;

    protected string|Closure|null $lookupType = null;

    protected string|Closure|null $addLabel = null;

    protected string|Closure|null $emptyStateLabel = null;

    protected int|Closure $maxVisiblePills = 3;

    protected ?CustomAttribute $customAttribute = null;

    private function setUpRecordSelect(): void
    {
        $this->default([]);

        $this->afterStateHydrated(static function (Field $component, mixed $state): void {
            if (is_array($state)) {
                return;
            }

            if ($state === null) {
                $component->state([]);

                return;
            }

            // Convert single value to array
            $component->state([$state]);
        });

        $this->dehydrateStateUsing(static function (Field $component, mixed $state): array {
            if (! is_array($state)) {
                return $state !== null ? [$state] : [];
            }

            // The map form carries the confirmation the writer needs before it takes a record
            // from its holder, so it travels whole; only its ids are cleaned.
            if (array_key_exists('ids', $state)) {
                $ids = self::filledIds($state['ids']);

                return [
                    'ids' => $ids,
                    'confirmed' => RecordLinkPayload::confirmedIds($state, $ids),
                ];
            }

            return self::filledIds($state);
        });
    }

    /**
     * @return array<int, mixed>
     */
    private static function filledIds(mixed $ids): array
    {
        return is_array($ids)
            ? array_values(array_filter($ids, filled(...)))
            : [];
    }

    /**
     * The field the picker writes, so it can ask the same guard the writer asks before it
     * offers to move a record away from whoever holds it.
     */
    public function customAttribute(?CustomAttribute $customAttribute): static
    {
        $this->customAttribute = $customAttribute;

        return $this;
    }

    public function getCustomAttributeDefinition(): ?CustomAttribute
    {
        return $this->customAttribute;
    }

    public function allowMultiple(bool|Closure $allow = true): static
    {
        $this->allowMultiple = $allow;

        return $this;
    }

    public function getAllowMultiple(): bool
    {
        return $this->evaluate($this->allowMultiple);
    }

    public function maxValues(int|Closure $max): static
    {
        $this->maxValues = $max;

        return $this;
    }

    public function getMaxValues(): int
    {
        return $this->evaluate($this->maxValues);
    }

    public function lookupType(string|Closure|null $type): static
    {
        $this->lookupType = $type;

        return $this;
    }

    public function getLookupType(): ?string
    {
        return $this->evaluate($this->lookupType);
    }

    public function addLabel(string|Closure|null $label): static
    {
        $this->addLabel = $label;

        return $this;
    }

    public function getAddLabel(): string
    {
        return $this->evaluate($this->addLabel) ?? __('custom-attributes::custom-attributes.common.add');
    }

    public function emptyStateLabel(string|Closure|null $label): static
    {
        $this->emptyStateLabel = $label;

        return $this;
    }

    public function getEmptyStateLabel(): string
    {
        return $this->evaluate($this->emptyStateLabel) ?? $this->getPlaceholder() ?? __('custom-attributes::custom-attributes.record.empty_state_label');
    }

    public function maxVisiblePills(int|Closure $max): static
    {
        $this->maxVisiblePills = $max;

        return $this;
    }

    public function getMaxVisiblePills(): int
    {
        return $this->evaluate($this->maxVisiblePills);
    }

    /**
     * Characters required before the field issues a filtered lookup query.
     *
     * The view reads the same value, so raising it cannot leave the client
     * asking for a filtered search the server answers with an unfiltered page.
     */
    public function getMinSearchLength(): int
    {
        return (int) config('custom-attributes.selects.record.min_search_length', 2);
    }

    /**
     * Get entity configuration for the lookup type.
     */
    public function getEntityConfiguration(): ?EntityConfigurationData
    {
        $lookupType = $this->getLookupType();

        if ($lookupType === null) {
            return null;
        }

        return Entities::getEntity($lookupType);
    }

    /**
     * The entity's icon, drawn where a record that could carry an image has none.
     */
    public function getFallbackIcon(): ?string
    {
        $entity = $this->getEntityConfiguration();

        if (! $entity?->getAvatarConfiguration()?->hasAttribute()) {
            return null;
        }

        return $entity->getIcon();
    }

    /**
     * Prepare entity query with common attributes.
     *
     * @return array{entity: EntityConfigurationData, model: Model, query: Builder<Model>, keyName: string, titleAttribute: string, avatarConfig: ?AvatarConfiguration}|null
     */
    private function prepareEntityQuery(): ?array
    {
        $entity = $this->getEntityConfiguration();

        if (! $entity instanceof EntityConfigurationData) {
            return null;
        }

        $model = $entity->createModelInstance();

        return [
            'entity' => $entity,
            'model' => $model,
            'query' => $model->newQuery(),
            'keyName' => $model->getKeyName(),
            'titleAttribute' => $entity->getPrimaryAttribute(),
            'avatarConfig' => $entity->getAvatarConfiguration(),
        ];
    }

    /**
     * Apply a deterministic order to a lookup query.
     *
     * Without one, LIMIT returns arbitrary rows and the initial page can change
     * between renders. The default is the model key: it is backed by the primary
     * key index, so ordering costs no more than the unordered query it replaces.
     * Measured on a 50k-row table, ordering by an unindexed column instead costs
     * roughly 176x the time and 205x the buffers, because every render sorts the
     * whole tenant.
     *
     * A configured column is trusted and the model key is appended to it, so rows
     * sharing a value still come back in a fixed sequence. Column existence is
     * resolved without a schema query: a runtime Schema::hasColumn() call would be
     * a per-request round trip. The one exception is the documented 'updated_at',
     * which falls back to the key on a model that opts out of timestamps.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function applyLookupOrder(Builder $query, Model $model): Builder
    {
        $column = config('custom-attributes.selects.record.order_column');
        $direction = $this->lookupDirection();
        $key = $model->getQualifiedKeyName();

        if (! is_string($column) || $column === '') {
            return $query->orderBy($key, $direction);
        }

        if ($column === 'updated_at' && ! $model->usesTimestamps()) {
            return $query->orderBy($key, $direction);
        }

        return $query
            ->orderBy($query->qualifyColumn($column), $direction)
            ->orderBy($key, $direction);
    }

    /**
     * @return 'asc'|'desc'
     */
    private function lookupDirection(): string
    {
        $direction = config('custom-attributes.selects.record.order_direction', 'desc');

        return match (is_string($direction) ? strtolower($direction) : $direction) {
            'asc' => 'asc',
            'desc' => 'desc',
            default => throw new InvalidArgumentException('The custom-attributes.selects.record.order_direction config must be "asc" or "desc".'),
        };
    }

    private function lookupLimit(): int
    {
        return (int) config('custom-attributes.selects.record.limit', 50);
    }

    /**
     * Search for records matching the query.
     *
     * @return array<string, array{id: string, label: string, avatar: ?string, avatarShape: string, provenance: ?string}>
     */
    public function searchRecords(string $search): array
    {
        $prepared = $this->prepareEntityQuery();

        if ($prepared === null) {
            return [];
        }

        ['entity' => $entity, 'model' => $model, 'query' => $query, 'keyName' => $keyName, 'titleAttribute' => $titleAttribute, 'avatarConfig' => $avatarConfig] = $prepared;
        $searchAttributes = $entity->getSearchAttributes();

        if ($searchAttributes === []) {
            $searchAttributes = [$titleAttribute];
        }

        $query = resolve(EntitySearchQuery::class)->apply($query, $search, $searchAttributes, $entity->getResourceClass());

        $records = $this->applyLookupOrder($query, $model)
            ->limit($this->lookupLimit())
            ->get();

        return $this->formatRecordsForJs($records, $keyName, $titleAttribute, $avatarConfig);
    }

    /**
     * Get records by their IDs.
     *
     * @param  array<int, int|string>  $ids
     * @return array<string, array{id: string, label: string, avatar: ?string, avatarShape: string, provenance: ?string}>
     */
    public function getRecordsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $prepared = $this->prepareEntityQuery();

        if ($prepared === null) {
            return [];
        }

        ['query' => $query, 'keyName' => $keyName, 'titleAttribute' => $titleAttribute, 'avatarConfig' => $avatarConfig] = $prepared;

        $position = array_flip(array_map(strval(...), array_values($ids)));

        $records = $query->whereIn($keyName, $ids)->get()
            ->sortBy(fn (Model $record): int => $position[(string) $record->getKey()] ?? PHP_INT_MAX);

        return $this->formatRecordsForJs($records, $keyName, $titleAttribute, $avatarConfig, $this->provenance());
    }

    /**
     * Where each selected record's link came from, keyed by record id.
     *
     * @return array<string, string>
     */
    abstract private function provenance(): array;

    /**
     * Get initial options (first 50 records).
     *
     * @return array<string, array{id: string, label: string, avatar: ?string, avatarShape: string, provenance: ?string}>
     */
    public function getInitialOptions(): array
    {
        $prepared = $this->prepareEntityQuery();

        if ($prepared === null) {
            return [];
        }

        ['model' => $model, 'query' => $query, 'keyName' => $keyName, 'titleAttribute' => $titleAttribute, 'avatarConfig' => $avatarConfig] = $prepared;

        $records = $this->applyLookupOrder($query, $model)
            ->limit($this->lookupLimit())
            ->get();

        return $this->formatRecordsForJs($records, $keyName, $titleAttribute, $avatarConfig);
    }

    /**
     * Format records for JavaScript consumption.
     *
     * @param  EloquentCollection<int, Model>  $records
     * @param  array<string, string>  $provenance
     * @return array<string, array{id: string, label: string, avatar: ?string, avatarShape: string, provenance: ?string}>
     */
    private function formatRecordsForJs(
        EloquentCollection $records,
        string $keyName,
        string $titleAttribute,
        ?AvatarConfiguration $avatarConfig,
        array $provenance = []
    ): array {
        $result = [];
        $entity = $this->getEntityConfiguration();

        if ($entity instanceof EntityConfigurationData) {
            $records = resolve(RecordChips::class)->withAvatarRelations($entity, $records);
        }

        foreach ($records as $record) {
            $id = (string) $record->getAttribute($keyName);
            $result[$id] = [
                'id' => $id,
                'label' => $record->getAttribute($titleAttribute) ?? '',
                'avatar' => $this->getAvatarUrl($record, $avatarConfig),
                'avatarShape' => $avatarConfig?->getCssClass() ?? 'rounded-full',
                'provenance' => $provenance[$id] ?? null,
            ];
        }

        return $result;
    }

    private function getAvatarUrl(Model $record, ?AvatarConfiguration $avatarConfig): ?string
    {
        if (! $avatarConfig instanceof AvatarConfiguration || ! $avatarConfig->hasAttribute()) {
            return null;
        }

        return $record->getAttribute($avatarConfig->attribute);
    }

    /**
     * Search records via Livewire call, from Alpine when the user types in the search box.
     *
     * @return array<int, array{id: string, label: string, avatar: ?string, avatarShape: string, provenance: ?string}>
     */
    #[ExposedLivewireMethod]
    #[Renderless]
    public function getSearchResultsForJs(string $search): array
    {
        // Below the minimum, show the unfiltered first page rather than nothing.
        // Returning [] renders as "no results", which reads as broken for a
        // one-character search, and is wrong for single-character CJK names.
        if (mb_strlen($search) < $this->getMinSearchLength()) {
            return array_values($this->getInitialOptions());
        }

        return array_values($this->searchRecords($search));
    }
}
