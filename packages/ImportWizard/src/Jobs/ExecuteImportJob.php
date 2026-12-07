<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Jobs;

use App\Actions\CustomFields\EnsureTagOptionsExist;
use App\Enums\CreationSource;
use App\Models\ActivityLog\Activity;
use App\Models\CustomField;
use App\Models\User;
use App\Support\ActivityLog\CurrentImport;
use App\Support\ActivityLog\CustomFieldChangeLog;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use App\Support\CustomFields\CanonicalValue;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batch;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Middleware\FailOnException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomFieldValueTaken;
use Relaticle\CustomAttributes\Filament\Integration\Support\Imports\ImportDataStorage;
use Relaticle\CustomAttributes\Models\CustomFieldOption;
use Relaticle\CustomAttributes\Models\CustomFieldRelationship;
use Relaticle\CustomAttributes\Models\CustomFieldValue;
use Relaticle\CustomAttributes\Rules\UniqueCustomFieldValue;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Support\SafeValueConverter;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\EntityLink;
use Relaticle\ImportWizard\Data\ImportField;
use Relaticle\ImportWizard\Data\MatchableField;
use Relaticle\ImportWizard\Data\RelationshipMatch;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\EntityLinkStorage;
use Relaticle\ImportWizard\Enums\ImportOutcome;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Enums\MatchBehavior;
use Relaticle\ImportWizard\Enums\NumberFormat;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Events\CustomFieldValuesImported;
use Relaticle\ImportWizard\Exceptions\ImportStoreException;
use Relaticle\ImportWizard\Exceptions\MissingRequiredFieldException;
use Relaticle\ImportWizard\Exceptions\UnparsableDateException;
use Relaticle\ImportWizard\Importers\BaseImporter;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Notifications\ImportFinishedNotification;
use Relaticle\ImportWizard\Store\ImportRow;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\EntityLinkResolver;
use Relaticle\ImportWizard\Support\EntityLinkStorage\EntityLinkStorageInterface;
use Spatie\Activitylog\Support\CauserResolver;

#[Backoff([10, 30])]
#[Timeout(300)]
#[Tries(3)]
final class ExecuteImportJob implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public const string IMPORTED_EVENT = 'imported';

    public const string FAILED_EVENT = 'import_failed';

    private const string CUSTOM_FIELD_PREFIX = 'custom_fields_';

    /** @var array<string, string> Dedup map for auto-created records: "{entityLinkKey}:{name}" => id */
    private array $createdRecords = [];

    /** @var array<string, string> Matchable value => record ID for intra-import dedup */
    private array $matchableValueCache = [];

    /** @var array<string, CustomField|null> "{entity}:{code}" => the custom field an entity link matches on */
    private array $matchingFields = [];

    /** @var list<array{row: int, error: string, data?: array<string, mixed>}> */
    private array $failedRows = [];

    /** @var list<int> */
    private array $processedRows = [];

    /** @var list<int> Row numbers promoted from Create to Update by intra-import dedup */
    private array $dedupedRows = [];

    /** @var list<array<string, mixed>> */
    private array $pendingCustomFieldValues = [];

    /** @var array<string, array{field: CustomField, values: array<int, string>}> */
    private array $pendingTagOptions = [];

    /** @var array<string, array{entity: Model, field: CustomField, old: mixed, new: mixed}> */
    private array $pendingCustomFieldChanges = [];

    /** @var array<string, true> */
    private array $recordsCreatedHere = [];

    /** @var array<string, array<string, string>> custom field id => spelling => id of the record whose staged value holds it */
    private array $claimedUniqueValues = [];

    /** @var array<string, array<string, list<string>>> custom field id => lowercased spelling => ids of the records storing it when the chunk began */
    private array $storedUniqueValues = [];

    /**
     * Zone the CSV's naive datetimes are interpreted in: the importer's own, so an
     * imported value lands on the same instant as the same string typed into the form.
     * Resolved once in handle() because the job runs on the queue with no session.
     */
    private string $importerTimezone = 'UTC';

    public function __construct(
        private readonly string $importId,
        private readonly string $workspaceId,
    ) {
        $this->onQueue('imports');
    }

    /** @return list<FailOnException> */
    public function middleware(): array
    {
        return [new FailOnException(fn (\Throwable $e): bool => $e instanceof LogicException
            || ($e instanceof ImportStoreException && $e->isUploadFailure()))];
    }

    public function handle(): void
    {
        $handedOff = resolve(CurrentWorkspace::class)->within(
            $this->workspaceId,
            fn (): bool => CurrentSource::during(CreationSource::IMPORT, $this->runImport(...)),
        );

        if ($handedOff) {
            $this->handOff();
        }
    }

    private function handOff(): void
    {
        $next = new self($this->importId, $this->workspaceId);

        $this->batch() instanceof Batch
            ? $this->batch()->add([$next])
            : dispatch($next);
    }

    private function rememberDedupMaps(): void
    {
        Cache::put($this->dedupCacheKey('created'), $this->createdRecords, now()->addDay());
        Cache::put($this->dedupCacheKey('matchable'), $this->matchableValueCache, now()->addDay());
    }

    private function restoreDedupMaps(): void
    {
        $this->createdRecords = (array) Cache::get($this->dedupCacheKey('created'), []);
        $this->matchableValueCache = (array) Cache::get($this->dedupCacheKey('matchable'), []);
    }

    private function forgetDedupMaps(): void
    {
        Cache::forget($this->dedupCacheKey('created'));
        Cache::forget($this->dedupCacheKey('matchable'));
    }

    private function dedupCacheKey(string $map): string
    {
        return "import-execution:{$this->importId}:{$map}";
    }

    private function lockOwner(): string
    {
        return "execute:{$this->importId}:".($this->job?->uuid() ?? 'direct');
    }

    private function timeBoxExpired(int $startedAt): bool
    {
        return (hrtime(true) - $startedAt) / 1e9 >= (int) config('import-wizard.execution_time_box', 240);
    }

    private function runImport(): bool
    {
        $startedAt = hrtime(true);
        $import = Import::query()->findOrFail($this->importId);

        if ($import->workspace_id !== $this->workspaceId) {
            return false;
        }

        $store = ImportStore::forExecution($this->importId, $this->lockOwner());

        if (! $store instanceof ImportStore) {
            return false;
        }

        try {
            return $this->runFromStore($import, $store, $startedAt);
        } finally {
            $store->close();
        }
    }

    private function runFromStore(Import $import, ImportStore $store, int $startedAt): bool
    {
        $store->ensureProcessedColumn();
        $this->restoreDedupMaps();

        throw_if($store->query()->where('processed', false)->whereNull('match_action')->exists(), LogicException::class, 'Import match resolution is incomplete.');

        $this->importerTimezone = $import->user?->effectiveTimezone() ?? (string) config('app.timezone');

        $importer = $import->getImporter();
        $mappings = $import->columnMappings();

        $results = $this->resumedCounts($import);
        $allowedKeys = $this->allowedAttributeKeys($importer);
        $customFieldDefs = $this->loadCustomFieldDefinitions($importer);
        $fieldMappings = $mappings->filter(fn (ColumnData $col): bool => $col->isFieldMapping());
        $customFieldFormatMap = $this->buildCustomFieldFormatMap($fieldMappings);

        $matchField = $this->resolveMatchField($importer, $fieldMappings);
        $matchSourceColumn = $this->findMatchSourceColumn($matchField, $fieldMappings);

        $context = [
            'workspace_id' => $this->workspaceId,
            'creator_id' => $import->user_id,
        ];

        $currentImport = resolve(CurrentImport::class);
        $currentImport->set($import->id, $import->file_name);
        $handedOff = false;

        try {
            $processRows = function () use ($store, $importer, $fieldMappings, $allowedKeys, $customFieldDefs, $customFieldFormatMap, $matchField, $matchSourceColumn, $context, &$results, &$handedOff, $import, $startedAt): void {
                $store->query()
                    ->where('processed', false)
                    ->orderBy('row_number')
                    ->chunkById(500, function (Collection $rows) use ($importer, $fieldMappings, $allowedKeys, $customFieldDefs, $customFieldFormatMap, $matchField, $matchSourceColumn, $context, &$results, &$handedOff, $store, $import, $startedAt): bool {
                        $existingRecords = $this->preloadExistingRecords($rows, $importer, withCustomFieldValues: $customFieldFormatMap !== []);
                        $this->loadStoredUniqueValues($rows, $customFieldFormatMap, $customFieldDefs);

                        foreach ($rows as $row) {
                            $this->processRow($row, $importer, $fieldMappings, $allowedKeys, $customFieldDefs, $customFieldFormatMap, $matchField, $matchSourceColumn, $context, $results, $existingRecords);
                            $this->flushProcessedRows($store);
                        }
                        $this->flushCustomFieldValues();
                        $this->flushTagOptions();
                        $this->flushFailedRows($import);
                        $this->rememberDedupMaps();
                        $store->persist();
                        $this->persistResults($import, $results);

                        if ($this->timeBoxExpired($startedAt)) {
                            $handedOff = true;

                            return false;
                        }

                        return true;
                    });
            };

            CustomFields::writing(WriteSource::Import, fn (): mixed => resolve(CauserResolver::class)->withCauser($import->user, $processRows), actor: $import->user);

            if ($handedOff) {
                return true;
            }

            $import->update([
                'status' => ImportStatus::Completed,
                'completed_at' => now(),
                'created_rows' => $results['created'],
                'updated_rows' => $results['updated'],
                'skipped_rows' => $results['skipped'],
                'failed_rows' => $results['failed'],
            ]);

            $this->forgetDedupMaps();
            $this->logImportSummary($import, $results, self::IMPORTED_EVENT);

            $this->notifyUser($import, $results);

            return false;
        } catch (\Throwable $e) {
            $persisted = $e instanceof ImportStoreException || rescue(function () use ($store): bool {
                $store->persist();

                return true;
            }, false, report: true);

            if ($persisted) {
                $this->flushFailedRows($import);
                $this->persistResults($import, $results);
            }

            $this->rememberDedupMaps();
            $import->update(['status' => ImportStatus::Failed]);

            throw $e;
        } finally {
            $currentImport->clear();
        }
    }

    /** @param  array<string, int>  $results */
    private function logImportSummary(Import $import, array $results, string $event): void
    {
        if (Activity::query()->withoutGlobalScopes()->forSubject($import)->exists()) {
            return;
        }

        activity((string) config('activitylog.default_log_name'))
            ->performedOn($import)
            ->causedBy($import->user)
            ->withProperties([
                'import_file' => $import->file_name,
                'entity_type' => $import->entity_type->value,
                ...$results,
            ])
            ->event($event)
            ->log($event);
    }

    public function failed(\Throwable $exception): void
    {
        $import = Import::query()->find($this->importId);

        if ($import === null) {
            return;
        }

        if (! in_array($import->status, [ImportStatus::Completed, ImportStatus::Failed], true)) {
            $import->update(['status' => ImportStatus::Failed]);
        }

        $this->forgetDedupMaps();
        $this->flushFailedRows($import);

        $results = [
            'created' => $import->created_rows,
            'updated' => $import->updated_rows,
            'skipped' => $import->skipped_rows,
            'failed' => $import->failed_rows,
        ];

        CurrentSource::during(CreationSource::IMPORT, function () use ($import, $results): void {
            $this->logImportSummary($import, $results, self::FAILED_EVENT);
        });

        try {
            $this->notifyUser($import, $results, failed: $import->completed_at === null);
        } catch (\Throwable) {
        }
    }

    /**
     * @param  Collection<int, ColumnData>  $fieldMappings
     * @param  array<string, true>  $allowedKeys
     * @param  Collection<string, CustomField>  $customFieldDefs
     * @param  array<string, ColumnData>  $customFieldFormatMap
     * @param  array<string, mixed>  $context
     * @param  array<string, int>  $results
     * @param  array<string, Model>  $existingRecords
     */
    private function processRow(
        ImportRow $row,
        BaseImporter $importer,
        Collection $fieldMappings,
        array $allowedKeys,
        Collection $customFieldDefs,
        array $customFieldFormatMap,
        ?MatchableField $matchField,
        ?string $matchSourceColumn,
        array $context,
        array &$results,
        array $existingRecords = [],
    ): void {
        if (! $row->isCreate() && ! $row->isUpdate()) {
            $results['skipped']++;
            $this->markProcessed($row);

            return;
        }

        $effectiveAction = $row->match_action;
        $effectiveMatchedId = $row->matched_id;

        if ($effectiveAction === RowMatchAction::Create
            && $matchField instanceof MatchableField
            && $matchSourceColumn !== null
        ) {
            $cachedRecordId = $this->lookupMatchableValueCache($row, $matchField, $matchSourceColumn, $customFieldDefs);

            if ($cachedRecordId !== null) {
                $effectiveAction = RowMatchAction::Update;
                $effectiveMatchedId = $cachedRecordId;
                $this->dedupedRows[] = $row->row_number;
            }
        }

        $isCreate = $effectiveAction === RowMatchAction::Create;

        try {
            $data = $this->buildDataFromRow($row, $fieldMappings);

            if ($isCreate) {
                $this->assertRequiredFieldsPresent($data, $importer);
            }

            $existing = $isCreate
                ? (null)
                : $existingRecords[(string) $effectiveMatchedId] ?? $this->findExistingRecord($importer, $effectiveMatchedId);

            if (! $isCreate && ! $existing instanceof Model) {
                $results['skipped']++;
                $this->markProcessed($row);

                return;
            }

            DB::transaction(function () use ($row, $importer, $data, $existing, $context, $isCreate, $matchField, $matchSourceColumn, $allowedKeys, $customFieldDefs, $customFieldFormatMap, &$results): void {
                $pendingRelationships = $this->resolveEntityLinkRelationships($row, $data, $importer, $context);

                $prepared = $importer->prepareForSave($data, $existing, $context);
                $customFieldData = $this->extractCustomFieldData($prepared);
                $prepared = array_intersect_key($prepared, $allowedKeys);

                if (! $isCreate) {
                    unset($prepared['workspace_id'], $prepared['creator_id']);
                    $prepared = array_filter($prepared, filled(...));
                }

                $record = $isCreate
                    ? new ($importer->modelClass())
                    : $existing;

                if ($customFieldData !== []) {
                    ImportDataStorage::setMultiple($record, $customFieldData);
                }

                $record->forceFill($prepared);
                $record->save();

                $this->storeEntityLinkRelationships($record, $pendingRelationships, $context);

                $storedCustomFieldData = ImportDataStorage::pull($record);
                $batchableData = array_intersect_key($storedCustomFieldData, $customFieldDefs->all());
                $remainingData = array_diff_key($storedCustomFieldData, $batchableData);

                $this->collectCustomFieldValues($record, $batchableData, $customFieldDefs, $this->formatMapForRow($customFieldFormatMap, $row), $isCreate);

                if ($remainingData !== []) {
                    ImportDataStorage::setMultiple($record, $remainingData);
                }

                $importer->afterSave($record, $context);

                if ($isCreate) {
                    $this->recordsCreatedHere[$this->recordKey($record)] = true;
                }

                if ($isCreate && $matchField instanceof MatchableField && $matchSourceColumn !== null) {
                    $this->registerInMatchableValueCache($row, $matchField, $matchSourceColumn, (string) $record->getKey(), $customFieldDefs);
                }

                // Counted last. A rollback undoes the record but not a PHP counter, so
                // incrementing before the custom-field pass could report a row as created
                // that the database no longer holds.
                $results[$isCreate ? 'created' : 'updated']++;
            });

            $this->markProcessed($row);
        } catch (\Throwable $e) {
            $results['failed']++;
            $this->markProcessed($row);
            $this->recordFailedRow($row->row_number, $row->raw_data->all(), $e);
            report($e);
        }
    }

    /** @return Collection<string, CustomField> */
    private function loadCustomFieldDefinitions(BaseImporter $importer): Collection
    {
        return CustomField::query()
            ->withoutGlobalScopes()
            ->with(['options' => fn (Relation $q): Relation => $q->withoutGlobalScopes()])
            ->where('tenant_id', $this->workspaceId)
            ->where('entity_type', $importer->entityName())
            ->active()
            ->withRelationshipDefinition()
            ->get()
            // A field that links records is written through the ledger by the importer's
            // own pass, not upserted as a value row here. Two field types link records,
            // so the slot decides, never the type key.
            ->reject(fn (CustomField $field): bool => $field->relationshipDefinition() instanceof CustomFieldRelationship)
            ->keyBy('code');
    }

    /**
     * @param  array<string, mixed>  $customFieldData
     * @param  Collection<string, CustomField>  $customFieldDefs
     * @param  array<string, ColumnData>  $customFieldFormatMap
     */
    private function collectCustomFieldValues(
        Model $record,
        array $customFieldData,
        Collection $customFieldDefs,
        array $customFieldFormatMap = [],
        bool $isCreate = true,
    ): void {
        if ($customFieldData === []) {
            return;
        }

        $tenantKey = config('custom-fields.database.column_names.tenant_foreign_key');
        $existingValues = $isCreate
            ? collect()
            : $record->loadMissing('customFieldValues')->getRelation('customFieldValues')->keyBy('custom_field_id');

        $safeValues = $this->safeCustomFieldValues($record, $customFieldData, $customFieldDefs, $customFieldFormatMap, $existingValues, $isCreate);

        // Before the first value is staged: a row that fails here must leave nothing for the flush.
        $this->claimUniqueValues($record, $safeValues, $customFieldDefs, $existingValues);

        foreach ($safeValues as $code => $safeValue) {
            $cf = $customFieldDefs->get($code);
            $valueColumn = CustomFieldValue::getValueColumn($cf->type);

            if ($cf->promotesValuesToOptions() && is_array($safeValue)) {
                $this->accumulateTagOptions($cf, $safeValue);
            }

            $row = [
                'id' => (string) Str::ulid(),
                'entity_type' => $record->getMorphClass(),
                'entity_id' => $record->getKey(),
                'custom_field_id' => $cf->getKey(),
                $tenantKey => $this->workspaceId,
                'string_value' => null,
                'text_value' => null,
                'integer_value' => null,
                'float_value' => null,
                'json_value' => null,
                'boolean_value' => null,
                'date_value' => null,
                'datetime_value' => null,
            ];

            $row[$valueColumn] = $valueColumn === 'json_value' && $safeValue !== null
                ? json_encode($safeValue)
                : $safeValue;

            $this->pendingCustomFieldValues[] = $row;

            if (! $isCreate && ! isset($this->recordsCreatedHere[$this->recordKey($record)])) {
                $this->stageCustomFieldChange($record, $cf, $existingValues->get($cf->getKey()), $valueColumn, $row[$valueColumn]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $customFieldData
     * @param  Collection<string, CustomField>  $customFieldDefs
     * @param  array<string, ColumnData>  $customFieldFormatMap
     * @param  Collection<int|string, CustomFieldValue>  $existingValues
     * @return array<string, mixed>
     */
    private function safeCustomFieldValues(
        Model $record,
        array $customFieldData,
        Collection $customFieldDefs,
        array $customFieldFormatMap,
        Collection $existingValues,
        bool $isCreate,
    ): array {
        $safeValues = [];

        foreach ($customFieldData as $code => $value) {
            $cf = $customFieldDefs->get($code);

            if ($cf === null) {
                continue;
            }

            $value = $this->convertCustomFieldValue($value, $cf, $customFieldFormatMap[$code] ?? null);
            $safeValue = SafeValueConverter::toDbSafe($value, $cf->type, $cf);

            // SafeValueConverter passes string-backed types through untouched, and PostgreSQL
            // rejects a blank string for a date/timestamp column.
            if (is_string($safeValue) && blank($safeValue) && $cf->typeData->dataType->isDateOrDateTime()) {
                $safeValue = null;
            }

            if (! $isCreate && $cf->typeData->dataType === FieldDataType::MULTI_CHOICE && is_array($safeValue)) {
                $safeValue = $this->mergeWithExistingMultiChoiceValues($record, $cf, $safeValue, $existingValues->get($cf->getKey()));
            }

            $safeValues[$code] = $safeValue;
        }

        return $safeValues;
    }

    /**
     * @param  array<string, mixed>  $safeValues
     * @param  Collection<string, CustomField>  $customFieldDefs
     * @param  Collection<int|string, CustomFieldValue>  $existingValues
     */
    private function claimUniqueValues(Model $record, array $safeValues, Collection $customFieldDefs, Collection $existingValues): void
    {
        $recordId = (string) $record->getKey();
        $claims = [];

        foreach ($safeValues as $code => $safeValue) {
            $cf = $customFieldDefs->get($code);

            if (! $cf->settings->unique_per_entity_type) {
                continue;
            }

            $held = $this->uniqueValueSpellings($cf, $existingValues->get($cf->getKey())?->getAttribute($cf->getValueColumn()));

            foreach (Arr::wrap($safeValue) as $candidate) {
                $spellings = $this->uniqueValueSpellings($cf, $candidate);

                if (array_intersect($spellings, $held) !== []) {
                    continue;
                }

                throw_if(
                    $this->claimedByAnotherRecord($recordId, $cf, $spellings) || $this->storedOnAnotherRecord($recordId, $cf, $spellings, $candidate),
                    UniqueCustomFieldValueTaken::class,
                    $record,
                    $cf,
                    (string) $candidate,
                );

                $claims[$cf->getKey()] = [...$claims[$cf->getKey()] ?? [], ...$spellings];
            }
        }

        foreach ($claims as $customFieldId => $spellings) {
            $this->claimedUniqueValues[$customFieldId] = array_replace(
                $this->claimedUniqueValues[$customFieldId] ?? [],
                array_fill_keys($spellings, $recordId),
            );
        }
    }

    /** @return list<string> */
    private function uniqueValueSpellings(CustomField $cf, mixed $value): array
    {
        return array_values(Collection::wrap($value)
            ->filter(fn (mixed $item): bool => is_scalar($item) && filled($item))
            ->flatMap(fn (mixed $item): array => CanonicalValue::spellings($cf, (string) $item))
            ->unique()
            ->all());
    }

    /** @param  list<string>  $spellings */
    private function claimedByAnotherRecord(string $recordId, CustomField $cf, array $spellings): bool
    {
        $claimed = $this->claimedUniqueValues[$cf->getKey()] ?? [];

        return array_any($spellings, fn (string $spelling): bool => isset($claimed[$spelling]) && $claimed[$spelling] !== $recordId);
    }

    /** @param  list<string>  $spellings */
    private function storedOnAnotherRecord(string $recordId, CustomField $cf, array $spellings, mixed $candidate): bool
    {
        $lowercased = array_map(mb_strtolower(...), $spellings);
        $this->rememberStoredUniqueValues($cf, $lowercased);

        $storedElsewhere = array_any(
            $lowercased,
            fn (string $spelling): bool => array_diff($this->storedUniqueValues[$cf->getKey()][$spelling], [$recordId]) !== [],
        );

        return $storedElsewhere && TenantContextService::withTenant(
            $this->workspaceId,
            fn (): bool => validator(
                ['value' => $candidate],
                ['value' => [new UniqueCustomFieldValue($cf, $recordId)]],
            )->fails(),
        );
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     * @param  array<string, ColumnData>  $customFieldFormatMap
     * @param  Collection<string, CustomField>  $customFieldDefs
     */
    private function loadStoredUniqueValues(Collection $rows, array $customFieldFormatMap, Collection $customFieldDefs): void
    {
        $this->storedUniqueValues = [];

        foreach ($customFieldFormatMap as $code => $mapping) {
            $cf = $customFieldDefs->get($code);

            if (! $cf?->settings->unique_per_entity_type) {
                continue;
            }

            // A cell's canonical form has spellings the raw cell does not, and a row is checked by them.
            $values = $rows
                ->map(fn (ImportRow $row): mixed => $row->getFinalValue($mapping->source))
                ->filter(fn (mixed $cell): bool => is_scalar($cell) && filled($cell))
                ->flatMap(fn (mixed $cell): array => [(string) $cell, ...explode(',', (string) $cell)])
                ->flatMap(fn (string $value): array => [$value, CanonicalValue::of($cf, trim($value))]);

            $this->rememberStoredUniqueValues($cf, array_map(mb_strtolower(...), $this->uniqueValueSpellings($cf, $values)));
        }
    }

    /** @param  list<string>  $lowercasedSpellings */
    private function rememberStoredUniqueValues(CustomField $cf, array $lowercasedSpellings): void
    {
        $known = $this->storedUniqueValues[$cf->getKey()] ?? [];
        $unknown = array_values(array_diff($lowercasedSpellings, array_map(strval(...), array_keys($known))));

        if ($unknown === []) {
            return;
        }

        $recordIdsByValue = new EntityLinkResolver($this->workspaceId)->recordIdsByValue($cf, $unknown);

        $this->storedUniqueValues[$cf->getKey()] = array_replace($known, array_fill_keys($unknown, []), $recordIdsByValue);
    }

    private function recordKey(Model $record): string
    {
        return $record->getMorphClass().'|'.$record->getKey();
    }

    private function stageCustomFieldChange(Model $record, CustomField $field, ?CustomFieldValue $existing, string $column, mixed $rawValue): void
    {
        $valueModel = CustomFields::valueModel();
        $incoming = new $valueModel;
        $incoming->setRawAttributes([$column => $rawValue]);
        $incoming->setRelation('customField', $field);

        $existing?->setRelation('customField', $field);

        $key = $this->recordKey($record).'|'.$field->getKey();

        $this->pendingCustomFieldChanges[$key] ??= [
            'entity' => $record,
            'field' => $field,
            'old' => $existing?->getValue(),
            'new' => null,
        ];
        $this->pendingCustomFieldChanges[$key]['new'] = $incoming->getValue();
    }

    /**
     * @param  array<int, int|string>  $newValues
     * @return array<int, int|string>
     */
    private function mergeWithExistingMultiChoiceValues(
        Model $record,
        CustomField $cf,
        array $newValues,
        ?CustomFieldValue $existing,
    ): array {
        $entityType = $record->getMorphClass();
        $entityId = $record->getKey();
        $cfId = $cf->getKey();

        $existingValues = [];

        foreach ($this->pendingCustomFieldValues as $pending) {
            if ($pending['entity_type'] === $entityType
                && (string) $pending['entity_id'] === (string) $entityId
                && (string) $pending['custom_field_id'] === (string) $cfId
                && $pending['json_value'] !== null
            ) {
                $existingValues = json_decode($pending['json_value'], true) ?? [];
            }
        }

        if ($existingValues === [] && $existing?->json_value !== null) {
            $existingValues = $existing->json_value->all();
        }

        if ($existingValues === []) {
            return $newValues;
        }

        return array_values(array_unique([...$existingValues, ...$newValues]));
    }

    private function flushCustomFieldValues(): void
    {
        if ($this->pendingCustomFieldValues === []) {
            return;
        }

        $tenantKey = config('custom-fields.database.column_names.tenant_foreign_key');
        $table = config('custom-fields.database.table_names.custom_field_values');
        $uniqueBy = ['entity_type', 'entity_id', 'custom_field_id', $tenantKey];
        $updateColumns = [
            'string_value', 'text_value', 'integer_value', 'float_value',
            'json_value', 'boolean_value', 'date_value', 'datetime_value',
            'source', 'updated_at',
        ];
        $provenance = ['source' => CustomFields::writeContext()->source->value, 'updated_at' => now()];

        $deduplicated = [];

        foreach ($this->pendingCustomFieldValues as $row) {
            $key = $row['entity_type'].'|'.$row['entity_id'].'|'.$row['custom_field_id'].'|'.$row[$tenantKey];
            $deduplicated[$key] = [...$row, ...$provenance];
        }

        foreach (array_chunk(array_values($deduplicated), 500) as $chunk) {
            DB::table($table)->upsert($chunk, $uniqueBy, $updateColumns);
        }

        $this->pendingCustomFieldValues = [];
        $this->claimedUniqueValues = [];

        event(new CustomFieldValuesImported(array_values(array_map(
            static fn (array $row): array => [
                'entity_type' => (string) $row['entity_type'],
                'entity_id' => (string) $row['entity_id'],
                'custom_field_id' => (string) $row['custom_field_id'],
                'tenant_id' => (string) $row[$tenantKey],
            ],
            $deduplicated,
        ))));

        $changeLog = resolve(CustomFieldChangeLog::class);

        foreach ($this->pendingCustomFieldChanges as $change) {
            $changeLog->record($change['entity'], $change['field'], $change['old'], $change['new']);
        }

        $this->pendingCustomFieldChanges = [];
    }

    /** @param array<int, mixed> $values */
    private function accumulateTagOptions(CustomField $cf, array $values): void
    {
        $code = $cf->code;

        $this->pendingTagOptions[$code] ??= ['field' => $cf, 'values' => []];

        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                $this->pendingTagOptions[$code]['values'][] = $value;
            }
        }
    }

    private function flushTagOptions(): void
    {
        foreach ($this->pendingTagOptions as $pending) {
            resolve(EnsureTagOptionsExist::class)->execute($pending['field'], $pending['values']);
        }

        $this->pendingTagOptions = [];
    }

    private function markProcessed(ImportRow $row): void
    {
        $this->processedRows[] = $row->row_number;
    }

    private function flushProcessedRows(ImportStore $store): void
    {
        if ($this->dedupedRows !== []) {
            $store->connection()->table('import_rows')
                ->whereIn('row_number', $this->dedupedRows)
                ->update(['match_action' => RowMatchAction::Update->value]);

            $this->dedupedRows = [];
        }

        if ($this->processedRows === []) {
            return;
        }

        $store->connection()->table('import_rows')
            ->whereIn('row_number', $this->processedRows)
            ->update(['processed' => true]);

        $this->processedRows = [];
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     * @return array<string, Model>
     */
    private function preloadExistingRecords(Collection $rows, BaseImporter $importer, bool $withCustomFieldValues): array
    {
        $updateIds = $rows
            ->filter(fn (ImportRow $row): bool => $row->isUpdate() && $row->matched_id !== null)
            ->pluck('matched_id')
            ->unique()
            ->all();

        if ($updateIds === []) {
            return [];
        }

        $modelClass = $importer->modelClass();

        return $modelClass::query()
            ->where('workspace_id', $this->workspaceId)
            ->whereIn((new $modelClass)->getKeyName(), $updateIds)
            ->when($withCustomFieldValues, fn (Builder $query): Builder => $query->with('customFieldValues'))
            ->get()
            ->keyBy(fn (Model $model): string => (string) $model->getKey())
            ->all();
    }

    /** @param array<string, mixed> $rawData */
    private function recordFailedRow(int $rowNumber, array $rawData, \Throwable $e): void
    {
        $this->failedRows[] = [
            'row' => $rowNumber,
            'error' => Str::limit($e->getMessage(), 500),
            'data' => $rawData,
        ];
    }

    /** @param  array<string, int>  $results */
    private function persistResults(Import $import, array $results): void
    {
        $import->update([
            'created_rows' => $results['created'],
            'updated_rows' => $results['updated'],
            'skipped_rows' => $results['skipped'],
            'failed_rows' => $results['failed'],
        ]);
    }

    private function flushFailedRows(Import $import): void
    {
        if ($this->failedRows === []) {
            return;
        }

        $now = now();

        $rows = collect($this->failedRows)->map(fn (array $row): array => [
            'id' => (string) Str::ulid(),
            'import_id' => $import->id,
            'workspace_id' => $this->workspaceId,
            'data' => json_encode($row['data'] ?? ['row_number' => $row['row']]),
            'validation_error' => $row['error'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($rows->chunk(100) as $chunk) {
            $import->failedRows()->insert($chunk->all());
        }

        $this->failedRows = [];
    }

    /**
     * A required field that arrives blank used to be written straight through, producing
     * records like a company whose name is the empty string: invisible in the list, absent
     * from search, and counted as a successful import. The wizard flags these at the review
     * step, but nothing re-checked them at write time, so continuing past the warning
     * created them anyway.
     *
     * Only enforced on create. An update legitimately carries a partial payload. A blank
     * cell there means "leave this column alone", not "erase the name".
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MissingRequiredFieldException
     */
    private function assertRequiredFieldsPresent(array $data, BaseImporter $importer): void
    {
        foreach ($importer->allFields()->required() as $field) {
            $value = $data[$field->key] ?? null;

            if (is_string($value) ? trim($value) === '' : blank($value)) {
                throw new MissingRequiredFieldException($field->label);
            }
        }
    }

    /**
     * Emit a key only for a mapped column whose cell the row actually carried, so that key
     * presence downstream means "carried" and a blank value means "carried empty" rather
     * than "withheld". Without the reject, a skipped or errored cell would arrive as null
     * and read as an instruction to clear the field.
     *
     * @param  Collection<int, ColumnData>  $fieldMappings
     * @return array<string, mixed>
     */
    private function buildDataFromRow(ImportRow $row, Collection $fieldMappings): array
    {
        return $fieldMappings
            ->reject(fn (ColumnData $mapping): bool => $row->isValueWithheld($mapping->source))
            ->mapWithKeys(fn (ColumnData $mapping): array => [
                $mapping->target => $row->getFinalValue($mapping->source),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $prepared
     * @return array<string, mixed>
     */
    private function extractCustomFieldData(array &$prepared): array
    {
        $customFieldData = [];

        foreach ($prepared as $key => $value) {
            if (! str_starts_with($key, self::CUSTOM_FIELD_PREFIX)) {
                continue;
            }

            unset($prepared[$key]);

            $customFieldData[Str::after($key, self::CUSTOM_FIELD_PREFIX)] = $value;
        }

        return $customFieldData;
    }

    /**
     * Build a map from custom field code to its ColumnData for format lookups.
     *
     * @param  Collection<int, ColumnData>  $fieldMappings
     * @return array<string, ColumnData>
     */
    private function buildCustomFieldFormatMap(Collection $fieldMappings): array
    {
        return $fieldMappings
            ->filter(fn (ColumnData $m): bool => str_starts_with($m->target, self::CUSTOM_FIELD_PREFIX))
            ->mapWithKeys(fn (ColumnData $m): array => [
                Str::after($m->target, self::CUSTOM_FIELD_PREFIX) => $m,
            ])
            ->all();
    }

    /**
     * Review's date picker writes corrections in ISO, whatever format the column's own cells use.
     *
     * @param  array<string, ColumnData>  $formatMap
     * @return array<string, ColumnData>
     */
    private function formatMapForRow(array $formatMap, ImportRow $row): array
    {
        return array_map(fn (ColumnData $column): ColumnData => $column->dateFormat instanceof DateFormat && $row->corrections?->has($column->source)
            ? new ColumnData($column->source, $column->target, $column->entityLink, DateFormat::ISO, $column->numberFormat)
            : $column, $formatMap);
    }

    /**
     * Apply format-aware conversion for date/datetime and float custom field values.
     *
     * @throws UnparsableDateException when a date column holds something that is not a date
     */
    private function convertCustomFieldValue(mixed $value, CustomField $cf, ?ColumnData $columnData): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $dataType = $cf->typeData->dataType;

        // A cell holding only whitespace means "no value", not a malformed date. It is
        // cleared downstream, so it must not reach the parser and be failed as garbage.
        if ($dataType->isDateOrDateTime() && trim($value) === '') {
            return $value;
        }

        if ($dataType === FieldDataType::DATE || $dataType === FieldDataType::DATE_TIME) {
            $format = $columnData instanceof ColumnData ? ($columnData->dateFormat ?? DateFormat::ISO) : DateFormat::ISO;
            $parsed = $format->parse($value, $dataType->isTimestamp(), $this->importerTimezone);

            /**
             * An unparseable date used to be returned as-is, which the SafeValueConverter
             * then blanked to null: the row imported, the value vanished, and the summary
             * still said "0 failed". Silently dropping data the user handed us is worse
             * than refusing the row, so fail it and let the existing failed-row path
             * surface the column and the offending value.
             */
            if (! $parsed instanceof CarbonImmutable) {
                throw new UnparsableDateException($cf->name, $value, $format);
            }

            return $dataType === FieldDataType::DATE
                ? $parsed->format('Y-m-d')
                : $parsed->format('Y-m-d H:i:s');
        }

        if ($dataType === FieldDataType::FLOAT) {
            $format = $columnData instanceof ColumnData ? ($columnData->numberFormat ?? NumberFormat::POINT) : NumberFormat::POINT;

            return $format->parse($value);
        }

        if ($dataType === FieldDataType::SINGLE_CHOICE) {
            return $this->resolveChoiceValue($cf, $value);
        }

        if ($dataType === FieldDataType::MULTI_CHOICE) {
            return $this->resolveMultiChoiceValue($cf, $value);
        }

        return $value;
    }

    private function resolveChoiceValue(CustomField $cf, string $value): int|string
    {
        $option = $cf->options->firstWhere('name', $value);

        if (! $option) {
            $option = $cf->options->first(
                fn (CustomFieldOption $opt): bool => mb_strtolower((string) $opt->name) === mb_strtolower($value)
            );
        }

        if ($option) {
            $key = $option->getKey();

            return CustomFields::optionModelUsesStringKeys() ? (string) $key : $key;
        }

        $isExistingId = $cf->options->contains(fn (CustomFieldOption $opt): bool => (string) $opt->getKey() === $value);

        if ($isExistingId) {
            return CustomFields::optionModelUsesStringKeys() ? $value : (int) $value;
        }

        return $value;
    }

    /**
     * @return array<int, int|string>
     */
    private function resolveMultiChoiceValue(CustomField $cf, string $value): array
    {
        $items = array_map(trim(...), explode(',', $value));

        if ($cf->typeData->acceptsArbitraryValues) {
            return $items;
        }

        $resolved = [];

        foreach ($items as $item) {
            $resolved[] = $this->resolveChoiceValue($cf, $item);
        }

        return $resolved;
    }

    /** @return array<string, true> */
    private function allowedAttributeKeys(BaseImporter $importer): array
    {
        $keys = collect($importer->allFields())
            ->reject(fn (ImportField $field): bool => $field->key === 'id')
            ->pluck('key')
            ->merge(['workspace_id', 'creator_id'])
            ->merge(
                collect($importer->entityLinks())
                    ->pluck('foreignKey')
                    ->filter()
            )
            ->all();

        /** @var array<string, true> */
        return array_fill_keys($keys, true);
    }

    private function findExistingRecord(BaseImporter $importer, ?string $matchedId): ?Model
    {
        if ($matchedId === null) {
            return null;
        }

        $modelClass = $importer->modelClass();

        return $modelClass::query()
            ->where('workspace_id', $this->workspaceId)
            ->find($matchedId);
    }

    /**
     * Resolve the highest-priority matchable field from the mapped columns.
     *
     * Returns null if no matchable field is mapped or the match behavior is Create-only.
     *
     * @param  Collection<int, ColumnData>  $fieldMappings
     */
    private function resolveMatchField(BaseImporter $importer, Collection $fieldMappings): ?MatchableField
    {
        $mappedFieldKeys = $fieldMappings->pluck('target')->all();
        $matchField = $importer->getMatchFieldForMappedColumns($mappedFieldKeys);

        if (! $matchField instanceof MatchableField || $matchField->isCreate()) {
            return null;
        }

        return $matchField;
    }

    /**
     * Find the CSV source column name that maps to the given matchable field.
     *
     * @param  Collection<int, ColumnData>  $fieldMappings
     */
    private function findMatchSourceColumn(?MatchableField $matchField, Collection $fieldMappings): ?string
    {
        $mapping = $fieldMappings->first(
            fn (ColumnData $col): bool => $col->target === $matchField?->field
        );

        return $mapping?->source;
    }

    /** @param  Collection<string, CustomField>  $customFieldDefs */
    private function lookupMatchableValueCache(ImportRow $row, MatchableField $matchField, string $sourceColumn, Collection $customFieldDefs): ?string
    {
        foreach ($this->normalizeMatchableValues($row, $matchField, $sourceColumn, $customFieldDefs) as $normalized) {
            if (isset($this->matchableValueCache[$normalized])) {
                return $this->matchableValueCache[$normalized];
            }
        }

        return null;
    }

    /** @param  Collection<string, CustomField>  $customFieldDefs */
    private function registerInMatchableValueCache(ImportRow $row, MatchableField $matchField, string $sourceColumn, string $recordId, Collection $customFieldDefs): void
    {
        foreach ($this->normalizeMatchableValues($row, $matchField, $sourceColumn, $customFieldDefs) as $normalized) {
            $this->matchableValueCache[$normalized] = $recordId;
        }
    }

    /**
     * Extract the matchable values from a row's source column, each as its lowercased
     * spelling and, for a custom field, its canonical form, so two spellings of one value
     * share a cache entry.
     *
     * For multi-value fields (email, phone), splits on commas.
     *
     * @param  Collection<string, CustomField>  $customFieldDefs
     * @return list<string>
     */
    private function normalizeMatchableValues(ImportRow $row, MatchableField $matchField, string $sourceColumn, Collection $customFieldDefs): array
    {
        $rawValue = $row->getFinalValue($sourceColumn);

        if (blank($rawValue)) {
            return [];
        }

        $parts = $matchField->multiValue
            ? explode(',', (string) $rawValue)
            : [(string) $rawValue];

        $field = str_starts_with($matchField->field, self::CUSTOM_FIELD_PREFIX)
            ? $customFieldDefs->get(Str::after($matchField->field, self::CUSTOM_FIELD_PREFIX))
            : null;

        return array_values(array_unique(array_merge(...array_map(
            fn (string $part): array => $this->lowercasedSpellings($part, $field),
            $parts,
        ))));
    }

    /** @return list<string> */
    private function lowercasedSpellings(string $value, ?CustomField $field): array
    {
        $value = trim($value);

        return array_values(array_filter([
            mb_strtolower($value),
            $field instanceof CustomField ? mb_strtolower(CanonicalValue::of($field, $value)) : '',
        ], fn (string $spelling): bool => $spelling !== ''));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     * @return array<int, array{link: EntityLink, strategy: EntityLinkStorageInterface, ids: array<int|string>}>
     */
    private function resolveEntityLinkRelationships(
        ImportRow $row,
        array &$data,
        BaseImporter $importer,
        array $context,
    ): array {
        if ($row->relationships === null || $row->relationships->count() === 0) {
            return [];
        }

        $entityLinks = $importer->entityLinks();
        $pending = [];

        $grouped = collect($row->relationships->all())->groupBy('relationship');

        foreach ($grouped as $linkKey => $matches) {
            $link = $entityLinks[$linkKey] ?? null;

            if ($link === null) {
                continue;
            }

            $resolvedIds = $this->resolveLinkIds($matches, $link, $context);

            if ($resolvedIds === []) {
                continue;
            }

            $storageStrategy = $link->getStorageStrategy();
            $data = $storageStrategy->prepareData($data, $link, $resolvedIds);

            $pending[] = [
                'link' => $link,
                'strategy' => $storageStrategy,
                'ids' => $resolvedIds,
            ];
        }

        return $pending;
    }

    /**
     * @param  Collection<int, RelationshipMatch>  $matches
     * @param  array<string, mixed>  $context
     * @return array<int, string>
     */
    private function resolveLinkIds(Collection $matches, EntityLink $link, array $context): array
    {
        $existingIds = $matches
            ->filter(fn (RelationshipMatch $match): bool => $match->isExisting() && $match->id !== null)
            ->map(fn (RelationshipMatch $match): string => (string) $match->id)
            ->unique()
            ->values()
            ->all();

        if ($link->allowMultiple && $existingIds !== []) {
            return $existingIds;
        }

        $resolvedId = $this->resolveGroupedMatches($matches, $link, $context);

        return $resolvedId === null ? [] : [$resolvedId];
    }

    /**
     * @param  Collection<int, RelationshipMatch>  $matches
     * @param  array<string, mixed>  $context
     */
    private function resolveGroupedMatches(
        Collection $matches,
        EntityLink $link,
        array $context,
    ): ?string {
        foreach ($matches as $match) {
            if ($match->isExisting() && $match->id !== null) {
                return $match->id;
            }
        }

        $creationMatch = $this->resolveCreationMatch($matches);

        if (! $creationMatch instanceof RelationshipMatch || blank($creationMatch->name)) {
            return null;
        }

        $creationName = trim($creationMatch->name);

        if ($creationName === '') {
            return null;
        }

        $dedupKeys = array_map(
            fn (string $spelling): string => "{$link->key}:{$spelling}",
            $this->lowercasedSpellings($creationName, $this->matchingCustomField($link, $creationMatch, $context)),
        );

        foreach ($dedupKeys as $dedupKey) {
            if (isset($this->createdRecords[$dedupKey])) {
                return $this->createdRecords[$dedupKey];
            }
        }

        if ($link->storageType === EntityLinkStorage::CustomFieldValue) {
            return $this->resolveRecordFieldByName($link, $creationName, $context, $dedupKeys);
        }

        /** @var Model $record */
        $record = new $link->targetModelClass;
        $record->forceFill([
            'name' => $creationName,
            'workspace_id' => $context['workspace_id'],
            'creator_id' => $context['creator_id'],
        ]);
        $record->save();

        $this->populateMatchingCustomField($record, $link, $creationMatch, $context);

        $id = (string) $record->getKey();

        $this->rememberCreated($dedupKeys, $id);

        return $id;
    }

    /** @param  Collection<int, RelationshipMatch>  $matches */
    private function resolveCreationMatch(Collection $matches): ?RelationshipMatch
    {
        $preferred = $matches->first(
            fn (RelationshipMatch $m): bool => $m->isCreate() && $m->behavior === MatchBehavior::Create
        );

        return $preferred ?? $matches->first(
            fn (RelationshipMatch $m): bool => $m->isCreate() && $m->behavior === MatchBehavior::MatchOrCreate
        );
    }

    /** @param  array<string, mixed>  $context */
    private function populateMatchingCustomField(
        Model $record,
        EntityLink $link,
        RelationshipMatch $match,
        array $context,
    ): void {
        $cf = $this->matchingCustomField($link, $match, $context);

        if (! $cf instanceof CustomField) {
            return;
        }

        $valueColumn = CustomFieldValue::getValueColumn($cf->type);
        $tenantKey = config('custom-fields.database.column_names.tenant_foreign_key');
        $isJsonColumn = $valueColumn === 'json_value';
        $safeValue = SafeValueConverter::toDbSafe($isJsonColumn ? [$match->name] : $match->name, $cf->type, $cf);

        if (blank($safeValue)) {
            return;
        }

        $this->pendingCustomFieldValues[] = [
            'id' => (string) Str::ulid(),
            'entity_type' => $record->getMorphClass(),
            'entity_id' => $record->getKey(),
            'custom_field_id' => $cf->getKey(),
            $tenantKey => $context['workspace_id'],
            'string_value' => null,
            'text_value' => null,
            'integer_value' => null,
            'float_value' => null,
            'json_value' => null,
            'boolean_value' => null,
            'date_value' => null,
            'datetime_value' => null,
            $valueColumn => $isJsonColumn ? json_encode($safeValue) : $safeValue,
        ];
    }

    /** @param  array<string, mixed>  $context */
    private function matchingCustomField(EntityLink $link, RelationshipMatch $match, array $context): ?CustomField
    {
        if ($match->matchField === null || ! str_starts_with($match->matchField, self::CUSTOM_FIELD_PREFIX)) {
            return null;
        }

        $fieldCode = Str::after($match->matchField, self::CUSTOM_FIELD_PREFIX);
        $memoKey = "{$link->targetEntity}:{$fieldCode}";

        if (! array_key_exists($memoKey, $this->matchingFields)) {
            $this->matchingFields[$memoKey] = CustomField::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $context['workspace_id'])
                ->where('entity_type', $link->targetEntity)
                ->where('code', $fieldCode)
                ->first();
        }

        return $this->matchingFields[$memoKey];
    }

    /**
     * Record custom fields should never auto-create target entities, only match existing ones.
     *
     * @param  array<string, mixed>  $context
     * @param  list<string>  $dedupKeys
     */
    private function resolveRecordFieldByName(
        EntityLink $link,
        string $name,
        array $context,
        array $dedupKeys,
    ): ?string {
        $record = $link->targetModelClass::query()
            ->where('workspace_id', $context['workspace_id'])
            ->where('name', $name)
            ->first();

        if ($record === null) {
            return null;
        }

        $id = (string) $record->getKey();

        $this->rememberCreated($dedupKeys, $id);

        return $id;
    }

    /** @param  array<string, int>  $results */
    private function notifyUser(Import $import, array $results, bool $failed = false): void
    {
        $user = User::query()->find($import->user_id);

        if ($user === null) {
            return;
        }

        $outcome = match (true) {
            $failed => ImportOutcome::Failed,
            $results['failed'] > 0 => ImportOutcome::CompletedWithFailures,
            default => ImportOutcome::Completed,
        };

        $user->notify(new ImportFinishedNotification($import, $outcome));
    }

    /**
     * @param  array<int, array{link: EntityLink, strategy: EntityLinkStorageInterface, ids: array<int|string>}>  $pendingRelationships
     * @param  array<string, mixed>  $context
     */
    private function storeEntityLinkRelationships(
        Model $record,
        array $pendingRelationships,
        array $context,
    ): void {
        foreach ($pendingRelationships as $pending) {
            $pending['strategy']->store($record, $pending['link'], $pending['ids'], $context);
        }
    }

    /**
     * @param  list<string>  $dedupKeys
     */
    private function rememberCreated(array $dedupKeys, string $id): void
    {
        foreach ($dedupKeys as $dedupKey) {
            $this->createdRecords[$dedupKey] = $id;
        }
    }

    /**
     * Where the previous slice of this import left off, so a handed-off job continues the
     * tally rather than restarting it.
     *
     * @return array<string, int>
     */
    private function resumedCounts(Import $import): array
    {
        return [
            'created' => $import->created_rows,
            'updated' => $import->updated_rows,
            'skipped' => $import->skipped_rows,
            'failed' => $import->failed_rows,
        ];
    }
}
