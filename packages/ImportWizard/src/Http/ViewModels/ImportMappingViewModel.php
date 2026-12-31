<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\ViewModels;

use App\Support\IconPath;
use Illuminate\Contracts\Support\Arrayable;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\EntityLink;
use Relaticle\ImportWizard\Data\ImportField;
use Relaticle\ImportWizard\Data\MatchableField;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ColumnSamplesQuery;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ColumnMapper;

/**
 * The columns of a file, what they hold, and the attributes they can fill.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class ImportMappingViewModel implements Arrayable
{
    public function __construct(private Import $import, private ImportStore $store, private ColumnSamplesQuery $samples, private ColumnMapper $mapper) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $samples = $this->samples->get($this->store, $this->import->headers);

        return [
            // A header can be a number, and an object with such keys would lose its order on the way.
            'columns' => array_map(static fn (string $header): array => ['name' => $header, 'samples' => $samples[$header]], $this->import->headers),
            'targets' => $this->targets(),
            'mapping' => array_values($this->mapping($samples)),
            'matchers' => $this->mapper->recordMatchers($this->import)->pluck('field')->all(),
            'warning' => $this->mapper->noMatcherWarning($this->import),
        ];
    }

    /**
     * @param  array<array-key, list<string>>  $samples
     * @return array<array-key, array<string, mixed>>
     */
    private function mapping(array $samples): array
    {
        $saved = $this->import->columnMappings()->map(static fn (ColumnData $column): array => $column->toArray())->all();

        return $saved === [] ? $this->mapper->guess($this->import, [], $samples) : $saved;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function targets(): array
    {
        $importer = $this->import->getImporter();

        $fields = collect($importer->allFields()->all())->map(static fn (ImportField $field): array => [
            'key' => $field->key,
            'label' => $field->label,
            'icon' => IconPath::for($field->icon ?? 'lucide-layout-grid'),
            'isRequired' => $field->required,
            'matchers' => null,
            'order' => $field->sortOrder ?? -1,
        ]);

        $links = collect($importer->entityLinks())->map(static fn (EntityLink $link, string $key): array => [
            'key' => $key,
            'label' => $link->label,
            'icon' => IconPath::for($link->icon()),
            'isRequired' => false,
            'matchers' => array_values(array_map(static fn (MatchableField $matcher): array => [
                'key' => $matcher->field,
                'label' => $matcher->label,
                'description' => $matcher->description(),
                'isCreate' => $matcher->isCreate(),
            ], $link->matchableFields)),
            'order' => $link->sortOrder ?? -1,
        ]);

        return array_values($fields->concat($links)->sortBy('order')->map(static fn (array $target): array => array_diff_key($target, ['order' => true]))->all());
    }
}
