<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Support;

use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ValidationState;
use Relaticle\ImportWizard\Exceptions\ImportStoreException;
use Relaticle\ImportWizard\Jobs\ResolveMatchesJob;
use Relaticle\ImportWizard\Jobs\ValidateColumnJob;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;

/**
 * The background checks of an import. Every open wizard reads the same state from the cache.
 */
final readonly class ColumnValidation
{
    /** As long as an abandoned import is kept, so a member who comes back does not wait for the same checks again. */
    private const int REMEMBERED_HOURS = 24;

    /** The state of the last checks, or null when the columns were mapped differently since. */
    public function remembered(Import $import): ?ValidationState
    {
        $cached = $this->cached($import);

        return $cached !== null && $cached['hash'] === $this->mappingsHash($import)
            ? $this->refreshed(new ValidationState($cached['batch_ids']))
            : null;
    }

    public function refreshed(ValidationState $state): ValidationState
    {
        $batchIds = [];
        $failed = $state->failed;

        foreach ($state->batchIds as $source => $batchId) {
            $batch = Bus::findBatch($batchId);

            if ($this->hasFailed($batch)) {
                $batchIds[$source] = $batchId;
                $failed[$source] = true;
            } elseif ($batch?->finished()) {
                unset($failed[$source]);
            } else {
                $batchIds[$source] = $batchId;
            }
        }

        return new ValidationState($batchIds, $failed);
    }

    public function start(Import $import): ValidationState
    {
        foreach ($this->cached($import)['batch_ids'] ?? [] as $batchId) {
            Bus::findBatch($batchId)?->cancel();
        }

        try {
            ImportStore::withWriteLock(
                $import->id,
                static fn (ImportStore $store): bool => $store->connection()->statement('UPDATE import_rows SET relationships = NULL'),
                (int) config('import-wizard.store.lock.wait.web'),
            );
        } catch (ImportStoreException $e) {
            throw_unless($e->isLockTimeout(), $e);

            return ValidationState::locked();
        }

        $state = new ValidationState;

        foreach ($import->columnMappings() as $column) {
            $state = $state->withBatch($column->source, $this->dispatchColumn($import, $column));
        }

        return $this->remember($import, $state->withBatch(ValidationState::MATCHES, $this->dispatchMatches($import)));
    }

    public function startColumn(Import $import, ValidationState $state, ColumnData $column): ValidationState
    {
        $running = $state->batchIds[$column->source] ?? null;

        if ($running !== null) {
            Bus::findBatch($running)?->cancel();
        }

        return $this->remember($import, $state->withBatch($column->source, $this->dispatchColumn($import, $column)));
    }

    public function restartFailed(Import $import, ValidationState $state): ValidationState
    {
        foreach (array_map(strval(...), array_keys($state->failed)) as $source) {
            if ($source === ValidationState::MATCHES) {
                $state = $state->withBatch($source, $this->dispatchMatches($import));

                continue;
            }

            $column = $import->getColumnMapping($source);

            if ($column instanceof ColumnData) {
                $state = $this->startColumn($import, $state, $column);
            }
        }

        return $this->remember($import, $state);
    }

    public function remember(Import $import, ValidationState $state): ValidationState
    {
        if (! $state->isLocked()) {
            Cache::put("import-{$import->id}-validation", [
                'hash' => $this->mappingsHash($import),
                'batch_ids' => $state->batchIds,
            ], now()->addHours(self::REMEMBERED_HOURS));
        }

        return $state;
    }

    public function rememberMatches(Import $import, string $batchId): void
    {
        Cache::put("import-{$import->id}-match-resolution-batch", $batchId, now()->addHours(self::REMEMBERED_HOURS));
    }

    /** The batch that still looks for the records of the rows, or null when none runs. */
    public function runningMatches(Import $import): ?string
    {
        $batchId = Cache::get("import-{$import->id}-match-resolution-batch");

        return is_string($batchId) && Bus::findBatch($batchId)?->finished() === false ? $batchId : null;
    }

    private function dispatchColumn(Import $import, ColumnData $column): string
    {
        return Bus::batch([new ValidateColumnJob($import->id, $column)])
            ->name("Validate {$column->source}")
            ->onQueue('imports')
            ->dispatch()
            ->id;
    }

    private function dispatchMatches(Import $import): string
    {
        return Bus::batch([new ResolveMatchesJob(importId: $import->id)])
            ->name('Match resolution')
            ->onQueue('imports')
            ->dispatch()
            ->id;
    }

    private function hasFailed(?Batch $batch): bool
    {
        return ! $batch instanceof Batch || $batch->cancelled() || $batch->hasFailures();
    }

    /** @return array{hash: string, batch_ids: array<array-key, string>}|null */
    private function cached(Import $import): ?array
    {
        return Cache::get("import-{$import->id}-validation");
    }

    private function mappingsHash(Import $import): string
    {
        return hash('xxh128', (string) json_encode($import->column_mappings ?? []));
    }
}
