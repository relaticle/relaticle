<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools;

use App\Enums\CrmEntity;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Queries\ViewerZone;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\Tools\CustomAttributesDisplayFormatter;
use Relaticle\Chat\Services\Tools\CustomAttributesRequestValidator;
use Relaticle\Chat\Services\Tools\CustomAttributesSchemaDescriber;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Support\ProposalPayload;
use Relaticle\Chat\Tools\Concerns\GuardsRecordNames;
use Relaticle\Chat\Tools\Concerns\LimitsPlanSteps;
use Relaticle\Chat\Tools\Concerns\RequiresWorkspaceCapability;
use Relaticle\Chat\Tools\Concerns\ResolvesRecordNames;
use Relaticle\Chat\Tools\Concerns\ValidatesOwnedForeignKeys;
use Relaticle\Chat\Tools\Concerns\WithConversationContext;

abstract class BaseWriteUpdateTool implements Tool
{
    use GuardsRecordNames;
    use LimitsPlanSteps;
    use RequiresWorkspaceCapability;
    use ResolvesRecordNames;
    use ValidatesOwnedForeignKeys;
    use WithConversationContext;

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    abstract protected function entity(): CrmEntity;

    abstract protected function entityType(): string;

    protected function proposalEntity(): ProposalEntity
    {
        return ProposalEntity::from($this->entityType());
    }

    abstract protected function entityLabel(): string;

    abstract public function description(): string;

    /** @return array<string, mixed> */
    abstract protected function entitySchema(JsonSchema $schema): array;

    /**
     * Display rows for one record. Each row is `{label, old, new}` so the card
     * shows what changes, including what a cleared field or a re-linked set
     * gives up.
     *
     * @return array<string, mixed>
     */
    abstract protected function buildDisplayData(Request $request, Model $model): array;

    /** @return array<string, mixed> */
    abstract protected function extractActionData(Request $request): array;

    /**
     * Entity-specific request validation beyond custom attributes. Return an
     * error message to abort the proposal, or null to proceed.
     */
    protected function validateRequest(Request $request, User $user): ?string
    {
        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        $user = auth()->user();

        $customAttributesDescription = $user instanceof User
            ? resolve(CustomAttributesSchemaDescriber::class)->describe($user->currentWorkspace, $this->entityType())
            : 'Custom attribute values as key-value pairs.';

        $label = strtolower($this->entityLabel());

        $recordProperties = array_merge(
            ['id' => $schema->string()->description("The {$label} ULID to update.")->required()],
            $this->entitySchema($schema),
            ['custom_attributes' => $schema->object()->description($customAttributesDescription)],
        );

        return [
            'records' => $schema->array()
                ->items($schema->object($recordProperties))
                ->required()
                ->description(
                    "The {$label} records to update. Pass ONE item for a single record,"
                    .' or up to '.config('chat.max_batch_size').' items to update them all in ONE proposal'
                    .' (never loop one call per record). Each item carries its id plus ONLY the fields that change:'
                    .' omit a field to leave it untouched, pass null to clear it.',
                ),
        ];
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();

        $capabilityError = $this->capabilityError($user, WorkspaceCapability::RecordsUpdate);

        if ($capabilityError !== null) {
            return $capabilityError;
        }

        $planLimitError = $this->planStepLimitError();

        if ($planLimitError !== null) {
            return (string) json_encode(['error' => $planLimitError], JSON_UNESCAPED_SLASHES);
        }

        $records = $request['records'] ?? null;

        if (! is_array($records) || $records === []) {
            return (string) json_encode(['error' => 'Provide `records`: a non-empty array of records to update, each with its id.'], JSON_UNESCAPED_SLASHES);
        }

        $maxBatchSize = (int) config('chat.max_batch_size');

        if (count($records) > $maxBatchSize) {
            return (string) json_encode(['error' => "Too many records: at most {$maxBatchSize} per proposal."], JSON_UNESCAPED_SLASHES);
        }

        $validator = resolve(CustomAttributesRequestValidator::class);
        $formatter = resolve(CustomAttributesDisplayFormatter::class);
        $definitions = resolve(WorkspaceCustomAttributes::class)->forEntity($user->currentWorkspace, $this->entityType())->where('active', true)->keyBy('code');
        $models = $this->targetRecords($user, $records);
        $label = $this->entityLabel();

        $actionRecords = [];
        $items = [];

        /** @var list<array{index: int, reason: string}> $skipped */
        $skipped = [];

        foreach (array_values($records) as $index => $record) {
            if (! is_array($record)) {
                return (string) json_encode(['error' => "records[{$index}] must be an object."], JSON_UNESCAPED_SLASHES);
            }

            $recordRequest = new Request($record);
            $id = (string) $recordRequest->string('id');

            $model = $models->get($id);

            if (! $model instanceof Model) {
                return (string) json_encode(['error' => "records[{$index}]: {$label} with ID [{$id}] not found."], JSON_UNESCAPED_SLASHES);
            }

            if ($user->cannot('update', $model)) {
                return (string) json_encode(['error' => "records[{$index}]: You do not have permission to update this {$label}."], JSON_UNESCAPED_SLASHES);
            }

            $nameError = $this->nameError($record);

            if ($nameError !== null) {
                return (string) json_encode(['error' => "records[{$index}]: {$nameError}"], JSON_UNESCAPED_SLASHES);
            }

            $validation = $validator->validate($user, $this->entityType(), $record['custom_attributes'] ?? null, ignoreEntityId: $model->getKey(), viewerZone: ViewerZone::strict($user->effectiveTimezone()), definitions: $definitions, conversationId: $this->resolveConversationId(), turnId: $this->resolveTurnId());

            if ($validation->error !== null) {
                return (string) json_encode(['error' => "records[{$index}]: {$validation->error}"], JSON_UNESCAPED_SLASHES);
            }

            $requestError = $this->validateRequest($recordRequest, $user);

            if ($requestError !== null) {
                return (string) json_encode(['error' => "records[{$index}]: {$requestError}"], JSON_UNESCAPED_SLASHES);
            }

            $actionData = $this->extractActionData($recordRequest);
            $foreignKeyError = $this->foreignKeyError($user, $actionData);

            if ($foreignKeyError !== null) {
                return (string) json_encode(['error' => "records[{$index}]: {$foreignKeyError}"], JSON_UNESCAPED_SLASHES);
            }

            $actionData['_record_id'] = $model->getKey();
            $actionData['_model_class'] = $model::class;

            if ($validation->cleanFields !== []) {
                $actionData['custom_attributes'] = $validation->cleanFields;
            }

            $displayData = $this->buildDisplayData($recordRequest, $model);
            $displayData['name'] = (string) $model->getAttribute($this->proposalEntity()->titleKey());
            $customAttributeRows = $formatter->format($user, $this->entityType(), $validation->cleanFields, oldModel: $model, definitions: $definitions);

            if ($customAttributeRows !== []) {
                $existingFields = $displayData['fields'] ?? [];
                $displayData['fields'] = array_merge(is_array($existingFields) ? $existingFields : [], $customAttributeRows);
            }

            $requestedRows = is_array($displayData['fields'] ?? null) ? array_values($displayData['fields']) : [];
            $displayData['fields'] = $this->rowsThatChange($requestedRows);

            // A no-op record is not a validation failure: it carries no signal the model
            // needs to fix, so it is dropped from the proposal instead of aborting a batch
            // that has other records genuinely worth changing.
            if ($requestedRows === []) {
                $skipped[] = ['index' => $index, 'reason' => 'Nothing to update: no field that changes was passed.'];

                continue;
            }

            if ($displayData['fields'] === []) {
                $skipped[] = ['index' => $index, 'reason' => "Already up to date: every value matches what the {$label} has now."];

                continue;
            }

            $actionRecords[] = $actionData;
            $items[] = $displayData;
        }

        if ($actionRecords === []) {
            return (string) json_encode([
                'error' => 'Nothing to update: every record passed already matches its stored values.',
                'skipped' => $skipped,
            ], JSON_UNESCAPED_SLASHES);
        }

        $isBatch = count($actionRecords) > 1;

        $pending = resolve(PendingActionService::class)->createProposal(
            user: $user,
            conversationId: $this->resolveConversationId(),
            actionClass: $this->entity()->updateAction(),
            operation: PendingActionOperation::Update,
            entityType: $this->proposalEntity(),
            actionData: $isBatch ? ['_batch' => true, 'records' => $actionRecords] : $actionRecords[0],
            displayData: $isBatch
                ? [
                    'title' => $this->proposalEntity()->batchTitle(PendingActionOperation::Update, count($items)),
                    'summary' => $this->proposalEntity()->batchSummary(PendingActionOperation::Update, count($items)),
                    'items' => $items,
                ]
                : $items[0],
            turnId: $this->resolveTurnId(),
        );

        $publicRecords = array_map(ProposalPayload::withoutMarkers(...), $actionRecords);

        return (string) json_encode(PendingActionEnvelope::for(
            $pending,
            class_basename($this->entity()->updateAction()),
            $isBatch ? ['_batch' => true, 'records' => $publicRecords] : $publicRecords[0],
            afterMeta: $skipped === [] ? [] : ['skipped' => $skipped],
        ), JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<array-key, mixed>  $records
     * @return Collection<string, Model>
     */
    private function targetRecords(User $user, array $records): Collection
    {
        $ids = collect($records)
            ->filter(fn (mixed $record): bool => is_array($record))
            ->map(fn (array $record): string => (string) new Request($record)->string('id'))
            ->all();

        return $this->modelClass()::query()
            ->whereBelongsTo($user->currentWorkspace)
            ->whereKey($ids)
            ->with('customAttributeValues')
            ->get()
            ->keyBy(fn (Model $model): string => (string) $model->getKey());
    }

    /**
     * A row whose old and new values are identical is not a change; a model
     * that re-proposes an already-approved update would otherwise get a card
     * full of "X -> X" rows and ask the user to approve nothing. Rows that
     * carry raw `_oldValue`/`_newValue` are compared on those (rendered labels
     * collide: two companies or options can share a name); the raw keys are
     * stripped afterwards so only presentation is persisted.
     *
     * @param  list<mixed>  $rows
     * @return list<mixed>
     */
    private function rowsThatChange(array $rows): array
    {
        $changed = array_filter($rows, function (mixed $row): bool {
            if (! is_array($row)) {
                return true;
            }

            if (array_key_exists('_oldValue', $row) && array_key_exists('_newValue', $row)) {
                return ! $this->sameValue($row['_oldValue'], $row['_newValue']);
            }

            if (! array_key_exists('old', $row) || ! array_key_exists('new', $row)) {
                return true;
            }

            return $row['old'] !== $row['new'];
        });

        return array_values(array_map(static function (mixed $row): mixed {
            if (is_array($row)) {
                unset($row['_oldValue'], $row['_newValue']);
            }

            return $row;
        }, $changed));
    }

    /**
     * Lists compare as unordered id sets; everything else compares loosely
     * enough to treat 5 and "5" as the same stored value.
     */
    private function sameValue(mixed $old, mixed $new): bool
    {
        if (is_array($old) && is_array($new)) {
            $normalize = static function (array $values): array {
                $strings = array_map(static fn (mixed $value): string => (string) (is_scalar($value) ? $value : json_encode($value)), $values);
                sort($strings);

                return $strings;
            };

            return $normalize($old) === $normalize($new);
        }

        if (is_scalar($old) && is_scalar($new)) {
            return (string) $old === (string) $new;
        }

        return $old === $new;
    }
}
