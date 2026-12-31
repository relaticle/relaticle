<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Models;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\ImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Importers\BaseImporter;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $user_id
 * @property ImportEntityType $entity_type
 * @property string $file_name
 * @property ImportStatus $status
 * @property list<string> $headers
 * @property list<array<string, mixed>> $column_mappings
 * @property CarbonImmutable|null $completed_at
 * @property int $total_rows
 * @property int $created_rows
 * @property int $updated_rows
 * @property int $skipped_rows
 * @property int $failed_rows
 */
#[Fillable([
    'workspace_id',
    'user_id',
    'entity_type',
    'file_name',
    'status',
    'total_rows',
    'headers',
    'column_mappings',
    'created_rows',
    'updated_rows',
    'skipped_rows',
    'failed_rows',
    'completed_at',
])]
#[UseFactory(ImportFactory::class)]
final class Import extends Model
{
    // Longer than the job's timeout plus retries, so a merely slow run is never offered as stalled.
    private const int STALLED_AFTER_MINUTES = 30;

    /** @use HasFactory<ImportFactory> */
    use HasFactory;

    use HasUlids;

    private ?BaseImporter $importerCache = null;

    /** @var (Closure(self): ?string)|null */
    private static ?Closure $continueUrlResolver = null;

    /** @param  (Closure(self): ?string)|null  $resolver */
    public static function continueUrlUsing(?Closure $resolver): void
    {
        self::$continueUrlResolver = $resolver;
    }

    /** Where a member goes on once the records are in, or null when nothing waits for them. */
    public function continueUrl(): ?string
    {
        return $this->status === ImportStatus::Completed ? self::$continueUrlResolver?->__invoke($this) : null;
    }

    protected function casts(): array
    {
        return [
            'entity_type' => ImportEntityType::class,
            'status' => ImportStatus::class,
            'headers' => 'array',
            'column_mappings' => 'array',
            'completed_at' => 'datetime',
            'total_rows' => 'integer',
            'created_rows' => 'integer',
            'updated_rows' => 'integer',
            'skipped_rows' => 'integer',
            'failed_rows' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<FailedImportRow, $this> */
    public function failedRows(): HasMany
    {
        return $this->hasMany(FailedImportRow::class);
    }

    /** @param Builder<Import> $query */
    #[Scope]
    protected function completed(Builder $query): void
    {
        $query->where('status', ImportStatus::Completed);
    }

    /** @param Builder<Import> $query */
    #[Scope]
    protected function failed(Builder $query): void
    {
        $query->where('status', ImportStatus::Failed);
    }

    /** @param Builder<Import> $query */
    #[Scope]
    protected function forWorkspace(Builder $query, string $workspaceId): void
    {
        $query->where('workspace_id', $workspaceId);
    }

    public function isStalled(): bool
    {
        return $this->status === ImportStatus::Importing
            && $this->updated_at?->lt(now()->subMinutes(self::STALLED_AFTER_MINUTES)) === true;
    }

    public function processedRows(): int
    {
        return $this->created_rows + $this->updated_rows + $this->skipped_rows + $this->failed_rows;
    }

    /** How far a running import is. The last percent waits for the end. */
    public function progressPercent(): int
    {
        return $this->total_rows === 0 ? 0 : (int) min(round($this->processedRows() / $this->total_rows * 100), 99);
    }

    /** Refuses a change to an import that runs or ran, for example from a tab that was left open. */
    public function ensureNotStarted(): void
    {
        abort_if($this->status->isStarted(), 409, __('import-wizard-new::store.started'));
    }

    public function getImporter(): BaseImporter
    {
        return $this->importerCache ??= $this->entity_type->importer($this->workspace_id);
    }

    /**
     * @return Collection<int, ColumnData>
     */
    public function columnMappings(): Collection
    {
        $raw = $this->column_mappings ?? [];
        $importer = $this->getImporter();
        $fields = $importer->allFields();
        $entityLinks = collect($importer->entityLinks());
        $headerOrder = array_flip($this->headers ?? []);

        return ColumnData::collect($raw, Collection::class)
            ->each(function (ColumnData $col) use ($fields, $entityLinks): void {
                if ($col->isFieldMapping()) {
                    $col->importField = $fields->getByKey($col->target);
                } else {
                    $col->entityLinkField = $entityLinks->get($col->entityLink);
                }
            })
            ->sortBy(fn (ColumnData $col): int => $headerOrder[$col->source] ?? PHP_INT_MAX)
            ->values();
    }

    /** @param iterable<int, ColumnData> $mappings */
    public function setColumnMappings(iterable $mappings): void
    {
        $raw = collect($mappings)
            ->map(fn (ColumnData $m): array => $m->toArray())
            ->values()
            ->all();

        $this->update(['column_mappings' => $raw]);
    }

    public function getColumnMapping(string $source): ?ColumnData
    {
        return $this->columnMappings()->firstWhere('source', $source);
    }

    public function updateColumnMapping(string $source, ColumnData $newMapping): void
    {
        $mappings = $this->columnMappings()
            ->map(fn (ColumnData $m): ColumnData => $m->source === $source ? $newMapping : $m);

        $this->setColumnMappings($mappings);
    }

    public function transitionToImporting(): bool
    {
        $lock = Cache::lock("import-{$this->id}-start", 10);

        if (! $lock->get()) {
            return false;
        }

        try {
            $this->refresh();

            if ($this->status->isStarted()) {
                return false;
            }

            $this->update(['status' => ImportStatus::Importing]);

            return true;
        } finally {
            $lock->release();
        }
    }
}
