<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\ViewModels;

use App\Support\IconPath;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\MatchableField;
use Relaticle\ImportWizard\Data\PreviewSelection;
use Relaticle\ImportWizard\Data\RelationshipMatch;
use Relaticle\ImportWizard\Http\Support\ImportPages;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ImportedLinksQuery;
use Relaticle\ImportWizard\Store\ImportRow;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ColumnMapper;
use Relaticle\ImportWizard\Support\ColumnValidation;

/**
 * What the import will write: the rows with their new or found record, and the records they link to.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class ImportPreviewViewModel implements Arrayable
{
    private const int PER_PAGE = 25;

    public function __construct(
        private Import $import,
        private ImportStore $store,
        private PreviewSelection $selection,
        private ImportedLinksQuery $links,
        private ColumnMapper $mapper,
        private ColumnValidation $validation,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $columns = $this->import->columnMappings();
        $create = $this->store->query()->toCreate()->count();
        $isStarted = $this->import->status->isStarted();

        return [
            'run' => $isStarted ? new ImportRunViewModel($this->import)->toArray() : null,
            'matching' => $this->matching(),
            ...$this->problems($isStarted, $create),
            'tabs' => $this->tabs($columns),
            'columns' => array_values($columns->map(static fn (ColumnData $column): array => [
                'source' => $column->source,
                'label' => $column->getLabel(),
                'icon' => IconPath::for($column->getIcon()),
            ])->all()),
            ...$this->selection->link === null ? $this->rows($columns, $create) : $this->linkedRecords($this->selection->link),
        ];
    }

    /** Whether the import can start: the records of the rows are still looked up, or the lookup broke. */
    private function matching(): string
    {
        return match (true) {
            $this->validation->runningMatches($this->import) !== null => 'running',
            $this->store->query()->whereNull('match_action')->exists() => 'failed',
            default => 'done',
        };
    }

    /**
     * @return array{warnings: list<string>, question: string}
     */
    private function problems(bool $isStarted, int $create): array
    {
        $errors = $isStarted ? 0 : $this->store->query()->withOpenErrors()->count();
        $count = ['count' => Number::format($errors)];
        $warnings = [];

        if ($errors > 0) {
            $warnings[] = trans_choice('import-wizard-new::preview.unresolved_values_warning', $errors, $count);
        }

        if (! $isStarted && $create > 0 && ! $this->mapper->matcher($this->import) instanceof MatchableField) {
            $warnings[] = __('import-wizard-new::preview.no_match_field_warning');
        }

        return [
            'warnings' => $warnings,
            'question' => $errors > 0
                ? trans_choice('import-wizard-new::preview.start_import_warning_description', $errors, $count)
                : __('import-wizard-new::actions.start_import.description'),
        ];
    }

    /**
     * @param  Collection<int, ColumnData>  $columns
     * @return list<array{link: ?string, label: string, icon: string, count: string}>
     */
    private function tabs(Collection $columns): array
    {
        $type = $this->import->entity_type;

        return [
            ['link' => null, 'label' => $type->label(), 'icon' => IconPath::for($type->icon()), 'count' => (string) Number::format($this->import->total_rows)],
            ...array_map(static fn (array $tab): array => [
                'link' => $tab['key'],
                'label' => $tab['label'],
                'icon' => IconPath::for($tab['icon']),
                'count' => (string) Number::format($tab['count']),
            ], $this->links->tabs($this->store, $columns)),
        ];
    }

    /**
     * @param  Collection<int, ColumnData>  $columns
     * @return array<string, mixed>
     */
    private function rows(Collection $columns, int $create): array
    {
        $page = $this->store->query()->orderBy('row_number')->paginate(self::PER_PAGE, page: $this->selection->page);

        return [
            'totals' => ['create' => Number::format($create), 'other' => Number::format($this->store->query()->toUpdate()->count())],
            'rows' => array_map(fn (ImportRow $row): array => [
                'number' => $row->row_number,
                'action' => $row->match_action,
                'cells' => array_values($columns->map(fn (ColumnData $column): ?array => $column->isEntityLinkMapping() ? $this->linkCell($row, $column) : $this->cell($row->getFinalValue($column->source)))->all()),
            ], array_values($page->items())),
            'records' => null,
            'pages' => ImportPages::of($page),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function linkedRecords(string $link): array
    {
        $page = $this->links->paginate($this->store, $link, $this->selection->page);
        $stats = $this->links->stats($this->store, $link);

        return [
            'totals' => ['create' => Number::format($stats['create']), 'other' => Number::format($stats['link'])],
            'rows' => null,
            'records' => array_map(static fn (array $record): array => [
                'action' => $record['action'],
                'name' => $record['name'],
                'text' => Str::limit($record['name'], 30),
                'count' => $record['count'],
            ], array_values($page->items())),
            'pages' => ImportPages::of($page),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function linkCell(ImportRow $row, ColumnData $column): ?array
    {
        $value = $row->corrections?->get($column->source) ?? $row->raw_data->get($column->source);

        if (blank($value)) {
            return null;
        }

        $match = $row->relationships?->first(static fn (RelationshipMatch $match): bool => $match->relationship === $column->entityLink);

        if ($match instanceof RelationshipMatch) {
            return [...$this->cell($value, 28) ?? [], 'mark' => $match->isExisting() ? 'link' : 'create'];
        }

        return $row->hasValidationError($column->source) && ! $row->isValueSkipped($column->source)
            ? ['text' => __('import-wizard-new::preview.unmatched'), 'title' => $row->validationError($column->source) ?? '', 'mark' => 'problem']
            : null;
    }

    /**
     * @return array{text: string, title: string, mark: ?string}|null
     */
    private function cell(mixed $value, int $limit = 30): ?array
    {
        return blank($value) ? null : ['text' => Str::limit((string) $value, $limit), 'title' => (string) $value, 'mark' => null];
    }
}
