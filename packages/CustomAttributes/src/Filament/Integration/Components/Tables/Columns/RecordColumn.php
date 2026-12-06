<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Relaticle\CustomAttributes\Data\AvatarConfiguration;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

final class RecordColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;

    public function make(CustomField $customField): RecordColumnView
    {
        $column = RecordColumnView::make($customField->getFieldName())
            ->customField($customField)
            ->width('200px')
            ->disabledClick()
            ->extraCellAttributes([
                'style' => 'min-width: 200px; max-width: 200px; overflow: hidden;',
            ]);

        $this->configureLabel($column, $customField);

        return $column;
    }
}

/**
 * Custom Filament column that renders records using a blade view.
 */
final class RecordColumnView extends Column
{
    protected string $view = 'custom-fields::tables.columns.record-column';

    private ?CustomField $customField = null;

    private bool $multiple = false;

    private mixed $entity = null;

    private ?AvatarConfiguration $avatarConfig = null;

    private ?string $titleAttribute = null;

    /** @var array<int|string, Model|null>|null */
    private ?array $relatedRecords = null;

    public function customField(CustomField $customField): static
    {
        $this->customField = $customField;

        if ($customField->lookup_type !== null) {
            $this->entity = Entities::getEntity($customField->lookup_type);
            $this->multiple = $customField->settings->allow_multiple ?? false;

            if ($this->entity !== null) {
                $this->avatarConfig = $this->entity->getAvatarConfiguration();
                $this->titleAttribute = $this->entity->getPrimaryAttribute();
            }
        }

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function getRecords(Model $record): array
    {
        if (! $record instanceof HasCustomFields || ! $this->customField instanceof CustomField) {
            return [];
        }

        $value = $record->getCustomFieldValue($this->customField);

        if ($value === null || (is_array($value) && $value === [])) {
            return [];
        }

        if ($this->entity === null) {
            return [];
        }

        $recordIds = $this->scalarIds(Arr::wrap($value));
        $relatedRecords = $this->relatedRecords($recordIds);

        return collect($recordIds)
            ->unique()
            ->map(fn (int|string $id): ?Model => $relatedRecords[$id] ?? null)
            ->filter()
            ->map(fn (Model $relatedRecord): array => $this->formatRecord($relatedRecord))
            ->values()
            ->all();
    }

    /**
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

        if ($missing !== []) {
            $this->relatedRecords += array_fill_keys($missing, null);

            foreach ($this->withAvatarRelations($this->entity->newQuery()->whereIn('id', $missing)->get()) as $relatedRecord) {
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

        if ($probe === null) {
            return $records;
        }

        // Only the avatar accessor knows the relations it reads, and media's forced loadMissing skips autoloading.
        $this->getAvatarUrl($probe);

        return $records->loadMissing(array_keys($probe->getRelations()));
    }

    /**
     * @return array<int, int|string>
     */
    private function pageRecordIds(): array
    {
        $records = $this->getLivewire()->getTableRecords();

        return $this->scalarIds(collect($records instanceof Collection ? $records->all() : $records->items())
            ->filter(fn (mixed $record): bool => $record instanceof HasCustomFields)
            ->flatMap(fn (HasCustomFields $record): array => Arr::wrap($record->getCustomFieldValue($this->customField)))
            ->all());
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<int, int|string>
     */
    private function scalarIds(array $values): array
    {
        return array_values(array_filter($values, fn (mixed $id): bool => is_int($id) || (is_string($id) && $id !== '')));
    }

    private function formatRecord(Model $record): array
    {
        $name = $record->getAttribute($this->titleAttribute) ?? '';
        $avatarUrl = $this->getAvatarUrl($record);
        $shapeClass = $this->avatarConfig?->getCssClass() ?? 'rounded-full';
        $url = $this->getRecordUrl($record);

        return [
            'name' => $name,
            'avatarUrl' => $avatarUrl,
            'avatarShape' => $shapeClass,
            'icon' => blank($avatarUrl) && $this->avatarConfig?->hasAttribute() ? $this->entity?->getIcon() : null,
            'url' => $url,
        ];
    }

    private function getAvatarUrl(Model $record): ?string
    {
        if (! $this->avatarConfig instanceof AvatarConfiguration || ! $this->avatarConfig->hasAttribute()) {
            return null;
        }

        return $record->getAttribute($this->avatarConfig->attribute);
    }

    private function getRecordUrl(Model $record): ?string
    {
        if ($this->entity === null) {
            return null;
        }

        $recordPage = $this->entity->getRecordPage();

        if ($recordPage === null) {
            return null;
        }

        $resourceClass = $this->entity->getResourceClass();

        if ($resourceClass === null || ! class_exists($resourceClass)) {
            return null;
        }

        if (! method_exists($resourceClass, 'getUrl')) {
            return null;
        }

        if (! array_key_exists($recordPage, $resourceClass::getPages())) {
            throw new InvalidArgumentException(sprintf(
                "Entity '%s' has recordPage '%s' but %s does not define a '%s' page. Available pages: %s.",
                $this->entity->getLabelSingular(),
                $recordPage,
                class_basename($resourceClass),
                $recordPage,
                implode(', ', array_keys($resourceClass::getPages())),
            ));
        }

        return $resourceClass::getUrl($recordPage, ['record' => $record]);
    }
}
