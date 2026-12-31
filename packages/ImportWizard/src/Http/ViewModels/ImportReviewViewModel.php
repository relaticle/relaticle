<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\ViewModels;

use App\Support\IconPath;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ReviewSelection;
use Relaticle\ImportWizard\Data\ValidationState;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\NumberFormat;
use Relaticle\ImportWizard\Http\Support\ImportPages;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ReviewValuesQuery;
use Relaticle\ImportWizard\Store\ImportRow;
use Relaticle\ImportWizard\Store\ImportStore;

/**
 * The review as one answer: the state of the checks, the mapped columns, and the values of the open one. Every change of a
 * value answers with it, so the page never holds half of a change.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class ImportReviewViewModel implements Arrayable
{
    public function __construct(
        private Import $import,
        private ImportStore $store,
        private ValidationState $state,
        private ReviewSelection $selection,
        private ReviewValuesQuery $values,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $isChecked = ! $this->state->isColumnValidating($this->selection->column->source);

        return [
            'isRunning' => $this->state->isRunning(),
            'canContinue' => $this->state->allowsPreview(),
            'failure' => match (true) {
                $this->state->isLocked() => __('import-wizard-new::store.busy'),
                $this->state->failed !== [] => __('Validation failed. Retry before continuing.'),
                default => null,
            },
            'columns' => $this->columns(),
            'selected' => $this->selected(),
            // The values of a column that is still checked would show no error, so they wait for the check.
            'counts' => $isChecked ? ImportRow::countUniqueValuesByFilter($this->store->query(), $this->selection->column->source) : null,
            'rows' => $isChecked ? $this->rows() : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function columns(): array
    {
        $columns = $this->import->columnMappings();
        $problems = ImportRow::getColumnErrorStatuses($this->store->query(), $columns->pluck('source')->all());

        return array_values($columns->map(static fn (ColumnData $column): array => [
            'source' => $column->source,
            'label' => $column->getLabel(),
            'matcher' => $column->getMatcher()?->label,
            'icon' => IconPath::for($column->getIcon()),
            'hasProblem' => $problems[$column->source] ?? false,
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function selected(): array
    {
        $column = $this->selection->column;
        $type = $column->getType();
        $target = Str::lower($column->target);

        return [
            'source' => $column->source,
            'kind' => ReviewValueViewModel::kind($column),
            'hasTime' => $type->isTimestamp(),
            'format' => match (true) {
                $type->isDateOrDateTime() => [
                    'label' => $type->isTimestamp() ? __('Timestamp format:') : __('Date format:'),
                    'value' => $column->dateFormat ?? DateFormat::ISO,
                    'options' => array_values(DateFormat::toOptions($type->isTimestamp())),
                    'note' => $type->isTimestamp() ? __('import-wizard-new::preview.timestamp_timezone', ['timezone' => $this->import->user?->effectiveTimezone() ?? (string) config('app.timezone')]) : null,
                ],
                $type->isFloat() => [
                    'label' => __('Decimal separator:'),
                    'value' => $column->numberFormat ?? NumberFormat::POINT,
                    'options' => array_values(NumberFormat::toOptions()),
                    'note' => null,
                ],
                default => null,
            },
            'options' => $column->isMultiChoicePredefined() ? array_values($column->importField->options ?? []) : [],
            'input' => match (true) {
                str_contains($target, 'email') => 'email',
                str_contains($target, 'phone') => 'tel',
                str_contains($target, 'url'), str_contains($target, 'website') => 'url',
                default => 'text',
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rows(): array
    {
        $page = $this->page($this->selection->page);

        // A corrected value can leave the filter, and take the last page with it.
        if ($page->isEmpty() && $page->currentPage() > 1) {
            $page = $this->page($page->lastPage());
        }

        return [
            'data' => array_map(fn (ImportRow $row): array => new ReviewValueViewModel($this->selection->column, $row)->toArray(), array_values($page->items())),
            'unique' => trans_choice(':count unique value|:count unique values', $page->total(), ['count' => Number::format($page->total())]),
            ...ImportPages::of($page),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, ImportRow>
     */
    private function page(int $number): LengthAwarePaginator
    {
        return $this->values->paginate(
            $this->store,
            $this->selection->column->source,
            $this->selection->filter,
            $this->selection->search,
            $this->selection->sort,
            $this->selection->direction,
            $number,
        );
    }
}
