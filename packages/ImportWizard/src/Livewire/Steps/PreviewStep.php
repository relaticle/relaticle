<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Livewire\Steps;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Livewire\Concerns\WithImportStore;
use Relaticle\ImportWizard\Livewire\ImportWizard;
use Relaticle\ImportWizard\Store\ImportRow;

final class PreviewStep extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;
    use WithImportStore;
    use WithPagination;

    #[Locked]
    public ?string $batchId = null;

    #[Locked]
    public ?string $matchResolutionBatchId = null;

    public bool $isCompleted = false;

    public string $activeTab = 'all';

    public function mount(string $storeId, ImportEntityType $entityType): void
    {
        $this->mountWithImportStore($storeId, $entityType);
        $this->syncCompletionState();
        $this->syncMatchResolutionState();
    }

    public function setActiveTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->resetPage();
    }

    #[Computed]
    public function createCount(): int
    {
        return $this->store()->query()->toCreate()->count();
    }

    #[Computed]
    public function updateCount(): int
    {
        return $this->store()->query()->toUpdate()->count();
    }

    #[Computed]
    public function skipCount(): int
    {
        return $this->store()->query()->toSkip()->count();
    }

    #[Computed]
    public function errorCount(): int
    {
        return $this->store()->query()
            ->whereNotNull('validation')
            ->where('validation', '!=', '{}')
            ->whereRaw(
                "EXISTS (
                    SELECT 1
                    FROM json_each(import_rows.validation) AS je
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM json_each(COALESCE(import_rows.skipped, '{}')) AS se
                        WHERE se.key = je.key
                    )
                )"
            )
            ->count();
    }

    #[Computed]
    public function hasUnresolvedMatches(): bool
    {
        return $this->store()->query()->whereNull('match_action')->exists();
    }

    #[Computed]
    public function isImporting(): bool
    {
        if ($this->isCompleted) {
            return false;
        }

        return $this->batchId !== null
            || $this->import()->status === ImportStatus::Importing;
    }

    #[Computed]
    public function continueUrl(): ?string
    {
        if ($this->import()->status !== ImportStatus::Completed) {
            return null;
        }

        return ImportWizard::continueUrl($this->import());
    }

    #[Computed]
    public function progressPercent(): int
    {
        if ($this->isCompleted) {
            return 100;
        }

        $processed = $this->processedCount();
        $total = $this->import()->total_rows;

        if ($processed === 0 || $total === 0) {
            return 0;
        }

        return (int) min(round(($processed / $total) * 100), 99);
    }

    #[Computed]
    public function processedCount(): int
    {
        return array_sum($this->results());
    }

    #[Computed]
    public function matchField(): ?string
    {
        $mappedFieldKeys = $this->columns()
            ->filter(fn (ColumnData $col): bool => $col->isFieldMapping())
            ->pluck('target')
            ->all();

        return $this->import()->getImporter()
            ->getMatchFieldForMappedColumns($mappedFieldKeys)
            ?->label;
    }

    #[Computed]
    public function totalRowCount(): int
    {
        return $this->import()->total_rows;
    }

    /** @return Collection<int, ColumnData> */
    #[Computed]
    public function columns(): Collection
    {
        return $this->import()->columnMappings();
    }

    /** @return LengthAwarePaginator<int, ImportRow> */
    #[Computed]
    public function previewRows(): LengthAwarePaginator
    {
        $query = $this->store()->query()->orderBy('row_number');

        if ($this->activeTab !== 'all') {
            $query->whereRaw(
                "EXISTS (SELECT 1 FROM json_each(relationships) WHERE json_extract(value, '$.relationship') = ?)",
                [$this->activeTab]
            );
        }

        return $query->paginate(25);
    }

    /**
     * @return array<int, array{key: string, label: string, icon: string, count: int}>
     */
    #[Computed]
    public function relationshipTabs(): array
    {
        $connection = $this->store()->connection();

        return $this->columns()
            ->filter(fn (ColumnData $col): bool => $col->isEntityLinkMapping())
            ->unique(fn (ColumnData $col): string => $col->entityLink)
            ->map(function (ColumnData $col) use ($connection): array {
                $uniqueCount = $connection->selectOne(
                    "SELECT COUNT(*) as total FROM ({$this->uniqueRelationshipSubquery()}) sub",
                    [$col->entityLink],
                );

                return [
                    'key' => $col->entityLink,
                    'label' => $col->getLabel(),
                    'icon' => $col->getIcon(),
                    'count' => (int) $uniqueCount->total,
                ];
            })
            ->values()
            ->all();
    }

    /** @phpstan-ignore missingType.generics */
    #[Computed]
    public function relationshipSummary(): Paginator
    {
        if ($this->activeTab === 'all') {
            return new Paginator([], 0, 25);
        }

        $perPage = 25;
        $page = $this->getPage();
        $offset = ($page - 1) * $perPage;
        $connection = $this->store()->connection();
        $groupBy = $this->relationshipGroupByClause();

        $rows = $connection->select("
            SELECT
                json_extract(je.value, '$.action') as action,
                COALESCE(json_extract(je.value, '$.name'), 'Record #' || json_extract(je.value, '$.id')) as name,
                json_extract(je.value, '$.id') as id,
                COUNT(*) as count
            FROM import_rows, json_each(import_rows.relationships) AS je
            WHERE json_extract(je.value, '$.relationship') = ?
            GROUP BY action, {$groupBy}
            ORDER BY count DESC
            LIMIT ? OFFSET ?
        ", [$this->activeTab, $perPage, $offset]);

        $total = $connection->selectOne(
            "SELECT COUNT(*) as total FROM ({$this->uniqueRelationshipSubquery()}) sub",
            [$this->activeTab],
        );

        /** @var list<array{action: string, name: string, id: string|null, count: int}> $items */
        $items = array_map(fn (\stdClass $row): array => [
            'action' => $row->action === 'update' ? 'link' : 'create',
            'name' => $row->name,
            'id' => $row->id,
            'count' => (int) $row->count,
        ], $rows);

        return new Paginator(
            $items,
            $total->total,
            $perPage,
            $page,
        );
    }

    /** @return array{link: int, create: int} */
    #[Computed]
    public function relationshipStats(): array
    {
        if ($this->activeTab === 'all') {
            return ['link' => 0, 'create' => 0];
        }

        $rows = $this->store()->connection()->select("
            SELECT action, COUNT(*) as count FROM (
                SELECT json_extract(je.value, '$.action') as action
                FROM import_rows, json_each(import_rows.relationships) AS je
                WHERE json_extract(je.value, '$.relationship') = ?
                GROUP BY action, {$this->relationshipGroupByClause()}
            )
            GROUP BY action
        ", [$this->activeTab]);

        $stats = ['link' => 0, 'create' => 0];

        foreach ($rows as $row) {
            if ($row->action === 'update') {
                $stats['link'] = (int) $row->count;
            } else {
                $stats['create'] = (int) $row->count;
            }
        }

        return $stats;
    }

    /** @return array{created: int, updated: int, skipped: int, failed: int} */
    #[Computed]
    public function results(): array
    {
        $import = $this->import();

        return [
            'created' => $import->created_rows,
            'updated' => $import->updated_rows,
            'skipped' => $import->skipped_rows,
            'failed' => $import->failed_rows,
        ];
    }

    public function startImportAction(): Action
    {
        $resolvingMatches = $this->matchResolutionBatchId !== null;
        $matchesIncomplete = ! $resolvingMatches && $this->hasUnresolvedMatches();
        $label = match (true) {
            $resolvingMatches => __('Resolving matches...'),
            $matchesIncomplete => __('Match resolution failed'),
            default => __('Start Import'),
        };
        $icon = match (true) {
            $resolvingMatches => 'lucide-refresh-cw',
            $matchesIncomplete => 'lucide-triangle-exclamation-point',
            default => 'lucide-play',
        };

        $errorCount = $this->errorCount();
        $modalDescription = $errorCount > 0
            ? trans_choice('import-wizard-new::preview.start_import_warning_description', $errorCount, ['count' => Number::format($errorCount)])
            : __('import-wizard-new::actions.start_import.description');

        return Action::make('startImport')
            ->label($label)
            ->color('primary')
            ->icon($icon)
            ->disabled(fn (): bool => $resolvingMatches || $matchesIncomplete)
            ->requiresConfirmation()
            ->modalHeading(__('import-wizard-new::actions.start_import.heading'))
            ->modalDescription($modalDescription)
            ->modalSubmitActionLabel(__('import-wizard-new::actions.start_import.submit'))
            ->action(fn () => $this->startImport());
    }

    public function downloadFailedRowsAction(): Action
    {
        return Action::make('downloadFailedRows')
            ->label(__('import-wizard-new::actions.download_failed_rows'))
            ->color('danger')
            ->icon('lucide-download')
            ->visible(fn (): bool => $this->isCompleted && $this->import()->failed_rows > 0)
            ->url(fn (): string => URL::temporarySignedRoute('import-history.failed-rows.download', now()->addHour(), ['import' => $this->import()]), shouldOpenInNewTab: true);
    }

    public function checkMatchResolution(): void
    {
        $this->syncMatchResolutionState();

        if ($this->matchResolutionBatchId === null) {
            $this->dispatch('match-resolution-complete');
        }
    }

    public function startImport(): void
    {
        if ($this->matchResolutionBatchId !== null || $this->hasUnresolvedMatches() || $this->batchId !== null || $this->isCompleted) {
            return;
        }

        if (! $this->import()->transitionToImporting()) {
            return;
        }

        $batch = Bus::batch([
            new ExecuteImportJob(
                importId: $this->import()->id,
                workspaceId: $this->import()->workspace_id,
            ),
        ])->onQueue('imports')->dispatch();

        $this->batchId = $batch->id;
        $this->dispatch('import-polling-start');
        $this->dispatch('import-started')->to(ImportWizard::class);
    }

    public function checkImportProgress(): void
    {
        $this->refreshImport();
        $this->syncCompletionState();

        unset($this->results, $this->progressPercent, $this->processedCount, $this->isImporting);

        if ($this->isCompleted) {
            $this->dispatch('import-polling-complete');
        }
    }

    public function render(): View
    {
        return view('import-wizard-new::livewire.steps.preview-step');
    }

    private function syncCompletionState(): void
    {
        $this->isCompleted = in_array($this->import()->status, [
            ImportStatus::Completed,
            ImportStatus::Failed,
        ], true);
    }

    private function syncMatchResolutionState(): void
    {
        if ($this->matchResolutionBatchId !== null) {
            $batch = Bus::findBatch($this->matchResolutionBatchId);

            if ($batch === null || $batch->finished()) {
                $this->matchResolutionBatchId = null;
            }

            return;
        }

        $batchId = Cache::get("import-{$this->storeId}-match-resolution-batch");

        if ($batchId === null) {
            return;
        }

        $batch = Bus::findBatch($batchId);

        $this->matchResolutionBatchId = ($batch !== null && ! $batch->finished())
            ? $batchId
            : null;
    }

    private function relationshipGroupByClause(): string
    {
        return "CASE
            WHEN json_extract(je.value, '$.action') = 'update' THEN json_extract(je.value, '$.id')
            ELSE json_extract(je.value, '$.name')
        END";
    }

    private function uniqueRelationshipSubquery(): string
    {
        return "SELECT 1
            FROM import_rows, json_each(import_rows.relationships) AS je
            WHERE json_extract(je.value, '$.relationship') = ?
            GROUP BY json_extract(je.value, '$.action'), {$this->relationshipGroupByClause()}";
    }
}
