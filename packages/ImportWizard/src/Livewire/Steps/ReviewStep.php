<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Livewire\Steps;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Relaticle\ImportWizard\Actions\ChangeColumnFormat;
use Relaticle\ImportWizard\Actions\ChangeImportValue;
use Relaticle\ImportWizard\Actions\FinishImportReview;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Actions\RetryImportValidation;
use Relaticle\ImportWizard\Data\ChangedValue;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ValidationState;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\NumberFormat;
use Relaticle\ImportWizard\Enums\ReviewFilter;
use Relaticle\ImportWizard\Enums\SortDirection;
use Relaticle\ImportWizard\Enums\SortField;
use Relaticle\ImportWizard\Enums\ValueChange;
use Relaticle\ImportWizard\Livewire\Concerns\WithImportStore;
use Relaticle\ImportWizard\Queries\ReviewValuesQuery;
use Relaticle\ImportWizard\Store\ImportRow;
use Relaticle\ImportWizard\Support\ColumnValidation;
use Relaticle\ImportWizard\Support\Validation\ValidationError;

final class ReviewStep extends Component
{
    use WithImportStore;
    use WithPagination;

    public string $search = '';

    public ReviewFilter $filter = ReviewFilter::All;

    public SortField $sortField = SortField::Count;

    public SortDirection $sortDirection = SortDirection::Desc;

    /** @var Collection<int, ColumnData> */
    public Collection $columns;

    public ColumnData $selectedColumn;

    /** @var array<string, string> Column source => batch ID */
    #[Locked]
    public array $batchIds = [];

    /** @var array<string, bool> */
    #[Locked]
    public array $failedColumns = [];

    #[Locked]
    public int $rowRevision = 0;

    #[Computed]
    public function importerTimezone(): string
    {
        return $this->import()->user?->effectiveTimezone() ?? (string) config('app.timezone');
    }

    private function validation(): ValidationState
    {
        return new ValidationState($this->batchIds, $this->failedColumns);
    }

    private function applyValidation(ValidationState $state): void
    {
        $hasNewBatch = array_diff($state->batchIds, $this->batchIds) !== [];

        $this->batchIds = $state->batchIds;
        $this->failedColumns = $state->failed;

        if ($hasNewBatch) {
            $this->dispatch('validation-started');
        }
    }

    public function mount(): void
    {
        $this->columns = $this->import()->columnMappings();
        $this->selectedColumn = $this->columns->first();

        $this->applyValidation(resolve(OpenImportReview::class)->execute($this->actingUser(), $this->import()));
    }

    public function hydrate(): void
    {
        $this->columns = $this->import()->columnMappings();
        $this->selectedColumn = $this->import()->getColumnMapping($this->selectedColumn->source);
    }

    public function render(): View
    {
        return view('import-wizard-new::livewire.steps.review-step');
    }

    /** @return LengthAwarePaginator<int, ImportRow> */
    #[Computed]
    public function selectedColumnRows(): LengthAwarePaginator
    {
        return resolve(ReviewValuesQuery::class)->paginate(
            $this->store(),
            $this->selectedColumn->source,
            $this->filter,
            $this->search,
            $this->sortField,
            $this->sortDirection,
            $this->getPage(),
        );
    }

    /** @return array<string, int> */
    #[Computed]
    public function filterCounts(): array
    {
        return ImportRow::countUniqueValuesByFilter(
            $this->store()->query(),
            $this->selectedColumn->source
        );
    }

    public function selectColumn(string $columnSource): void
    {
        $this->selectedColumn = $this->columns->firstWhere('source', $columnSource);
        $this->setFilter(ReviewFilter::All->value);
    }

    /** @return array<int, array{label: string, value: string}> */
    #[Computed]
    public function choiceOptions(): array
    {
        if (! $this->selectedColumn->isMultiChoicePredefined()) {
            return [];
        }

        return $this->selectedColumn->importField->options ?? [];
    }

    public function setFilter(string $filter): void
    {
        $this->filter = ReviewFilter::from($filter);
        $this->resetPage();
    }

    public function setSortField(string $field): void
    {
        $this->sortField = SortField::from($field);
        $this->resetPage();
    }

    public function setSortDirection(string $direction): void
    {
        $this->sortDirection = SortDirection::from($direction);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->filter = ReviewFilter::All;
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setColumnFormat(string $type, string $value): void
    {
        $format = match ($type) {
            'date' => DateFormat::from($value),
            'number' => NumberFormat::from($value),
            default => throw new InvalidArgumentException("Unknown format type: {$type}"),
        };

        $this->applyValidation(resolve(ChangeColumnFormat::class)->execute($this->actingUser(), $this->import(), $this->selectedColumn, $this->validation(), $format));
        $this->hydrate();
    }

    /** @return array<string, string>|null */
    public function updateMappedValue(string $rawValue, string $newValue): ?array
    {
        $changed = $this->changeValue(ValueChange::Correct, $rawValue, $newValue);

        if (! $changed instanceof ChangedValue) {
            return null;
        }

        return filled($newValue) && $this->selectedColumn->isMultiChoiceArbitrary()
            ? ValidationError::fromStorageFormat($changed->error)?->getItemErrors() ?? []
            : [];
    }

    public function undoCorrection(string $rawValue): void
    {
        $this->changeValue(ValueChange::Undo, $rawValue);
    }

    public function skipValue(string $rawValue): void
    {
        $this->changeValue(ValueChange::Skip, $rawValue);
    }

    public function unskipValue(string $rawValue): void
    {
        $this->changeValue(ValueChange::Restore, $rawValue);
    }

    private function changeValue(ValueChange $change, string $rawValue, string $newValue = ''): ?ChangedValue
    {
        $changed = $this->writeStore(fn (): ChangedValue => resolve(ChangeImportValue::class)->execute(
            $this->actingUser(),
            $this->import(),
            $this->selectedColumn,
            $this->validation(),
            $change,
            $rawValue,
            $newValue,
        ));

        if (! $changed instanceof ChangedValue) {
            $this->rowRevision++;

            return null;
        }

        $this->applyValidation($changed->state);

        unset($this->columnErrorStatuses);

        return $changed;
    }

    public function checkProgress(): void
    {
        $validation = resolve(ColumnValidation::class);
        $before = $this->validation();
        $after = $validation->refreshed($before);

        foreach (array_keys(array_diff_key($before->batchIds, $after->batchIds)) as $columnSource) {
            $this->dispatch('validation-complete', column: $columnSource);
        }

        if ($after->batchIds !== $before->batchIds || $after->failed !== $before->failed) {
            unset($this->columnErrorStatuses);
            $this->applyValidation($validation->remember($this->import(), $after));
        }

        if (! $after->isRunning()) {
            $this->dispatch('polling-complete');
        }
    }

    public function retryFailedValidation(): void
    {
        $this->applyValidation(resolve(RetryImportValidation::class)->execute($this->actingUser(), $this->import(), $this->validation()));
    }

    #[Computed]
    public function isSelectedColumnValidating(): bool
    {
        return $this->validation()->isColumnValidating($this->selectedColumn->source);
    }

    #[Computed]
    public function isValidating(): bool
    {
        return $this->validation()->isValidating();
    }

    /** @return array<string, bool> */
    #[Computed(persist: true, seconds: 60)]
    public function columnErrorStatuses(): array
    {
        $columnSources = $this->columns->pluck('source')->all();

        return ImportRow::getColumnErrorStatuses($this->store()->query(), $columnSources);
    }

    public function continueToPreview(): void
    {
        if (resolve(FinishImportReview::class)->execute($this->actingUser(), $this->import(), $this->validation())) {
            $this->dispatch('completed');
        }
    }
}
