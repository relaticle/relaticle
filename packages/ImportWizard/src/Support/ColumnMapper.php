<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Support;

use Illuminate\Support\Collection;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ImportField;
use Relaticle\ImportWizard\Data\ImportFieldCollection;
use Relaticle\ImportWizard\Data\MatchableField;
use Relaticle\ImportWizard\Models\Import;

/**
 * Which column of the file fills which attribute. A mapping is keyed by its column.
 *
 * @phpstan-type Mappings array<array-key, array<string, mixed>>
 */
final readonly class ColumnMapper
{
    private const int GUESS_SAMPLES = 10;

    private const float GUESS_CONFIDENCE = 0.8;

    /**
     * Maps the columns that are not mapped yet: by their header, then as a link to a record, then by what they hold.
     *
     * @param  Mappings  $columns
     * @param  array<array-key, list<string>>  $samples
     * @return Mappings
     */
    public function guess(Import $import, array $columns, array $samples): array
    {
        $columns = $this->byHeader($import, $columns);
        $columns = $this->byLink($import, $columns, $samples, byNameOnly: true);
        $columns = $this->byLink($import, $columns, $samples, byNameOnly: false);

        return $this->byValues($import, $columns, $samples);
    }

    /**
     * @param  Mappings  $columns
     */
    public function missingRequired(Import $import, array $columns): ImportFieldCollection
    {
        $mapped = $this->mappedFields($columns);

        return $import->getImporter()->allFields()->filter(
            static fn (ImportField $field): bool => $field->required && ! in_array($field->key, $mapped, true),
        );
    }

    /**
     * @param  Mappings  $columns
     * @return list<string>
     */
    public function mappedFields(array $columns): array
    {
        /** @var list<string> */
        return collect($columns)
            ->filter(static fn (array $column): bool => ($column['entityLink'] ?? null) === null)
            ->pluck('target')
            ->values()
            ->all();
    }

    /**
     * The attributes that find an existing record, the strongest first.
     *
     * @return Collection<int, MatchableField>
     */
    public function recordMatchers(Import $import): Collection
    {
        return collect($import->getImporter()->matchableFields())
            ->reject(static fn (MatchableField $field): bool => $field->isCreate())
            ->sortByDesc(static fn (MatchableField $field): int => $field->priority)
            ->values();
    }

    /** The mapped attribute that finds the record of a row, or null when every row makes a new one. */
    public function matcher(Import $import): ?MatchableField
    {
        return $import->getImporter()->getMatchFieldForMappedColumns(
            $this->mappedFields(array_map(static fn (ColumnData $column): array => $column->toArray(), $import->columnMappings()->all())),
        );
    }

    /** Says that every row makes a new record, because no mapped column finds an existing one. */
    public function noMatcherWarning(Import $import): string
    {
        return __('import-wizard-new::actions.continue.warning', [
            'entity' => $import->entity_type->label(),
            'fields' => $this->recordMatchers($import)
                ->map(static fn (MatchableField $field): string => $field->label)
                ->implode(__('import-wizard-new::actions.continue.or')),
        ]);
    }

    /**
     * @param  Mappings  $columns
     * @return Mappings
     */
    private function byHeader(Import $import, array $columns): array
    {
        $fields = $import->getImporter()->allFields();

        foreach ($import->headers as $header) {
            $field = isset($columns[$header]) ? null : $fields->guessFor($header);

            if ($field instanceof ImportField && ! in_array($field->key, $this->mappedFields($columns), true)) {
                $columns[$header] = ColumnData::toField($header, $field->key)->toArray();
            }
        }

        return $columns;
    }

    /**
     * @param  Mappings  $columns
     * @param  array<array-key, list<string>>  $samples
     * @return Mappings
     */
    private function byLink(Import $import, array $columns, array $samples, bool $byNameOnly): array
    {
        foreach ($import->getImporter()->entityLinks() as $linkKey => $link) {
            if (in_array($linkKey, array_column($columns, 'entityLink'), true)) {
                continue;
            }

            foreach ($import->headers as $header) {
                if (isset($columns[$header]) || ! $link->matchesHeader($header, $byNameOnly)) {
                    continue;
                }

                $matcher = $link->preferredMatcherFor($header, $this->samplesOf($header, $samples));

                if ($matcher instanceof MatchableField) {
                    $columns[$header] = ColumnData::toEntityLink($header, $matcher->field, $linkKey)->toArray();

                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * @param  Mappings  $columns
     * @param  array<array-key, list<string>>  $samples
     * @return Mappings
     */
    private function byValues(Import $import, array $columns, array $samples): array
    {
        $fields = $import->getImporter()->allFields();
        $inferencer = new DataTypeInferencer(entityName: $import->entity_type->value, workspaceId: $import->workspace_id);

        foreach ($import->headers as $header) {
            if (isset($columns[$header])) {
                continue;
            }

            $guess = $inferencer->infer($this->samplesOf($header, $samples));

            if ($guess->confidence < self::GUESS_CONFIDENCE) {
                continue;
            }

            $mapped = $this->mappedFields($columns);
            $field = array_find(
                $guess->suggestedFields,
                static fn (string $key): bool => $fields->hasKey($key) && ! in_array($key, $mapped, true),
            );

            if ($field !== null) {
                $columns[$header] = ColumnData::toField($header, $field)->toArray();
            }
        }

        return $columns;
    }

    /**
     * @param  array<array-key, list<string>>  $samples
     * @return list<string>
     */
    private function samplesOf(string $header, array $samples): array
    {
        return array_slice($samples[$header] ?? [], 0, self::GUESS_SAMPLES);
    }
}
