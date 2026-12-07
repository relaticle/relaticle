<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Queries\ViewerZone;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\Tools\CustomAttributesDisplayFormatter;
use Relaticle\Chat\Services\Tools\CustomAttributesRequestValidator;
use Relaticle\Chat\Services\Tools\CustomAttributesSchemaDescriber;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Tools\Concerns\GuardsRecordNames;
use Relaticle\Chat\Tools\Concerns\LimitsPlanSteps;
use Relaticle\Chat\Tools\Concerns\ReportsSkippedRecords;
use Relaticle\Chat\Tools\Concerns\RequiresWorkspaceCapability;
use Relaticle\Chat\Tools\Concerns\ResolvesRecordNames;
use Relaticle\Chat\Tools\Concerns\ValidatesOwnedForeignKeys;
use Relaticle\Chat\Tools\Concerns\WithConversationContext;

abstract class BaseWriteCreateTool implements Tool
{
    use GuardsRecordNames;
    use LimitsPlanSteps;
    use ReportsSkippedRecords;
    use RequiresWorkspaceCapability;
    use ResolvesRecordNames;
    use ValidatesOwnedForeignKeys;
    use WithConversationContext;

    /** @return class-string */
    abstract protected function actionClass(): string;

    abstract protected function entityType(): string;

    protected function proposalEntity(): ProposalEntity
    {
        return ProposalEntity::from($this->entityType());
    }

    abstract public function description(): string;

    /** @return array<string, mixed> */
    abstract protected function entitySchema(JsonSchema $schema): array;

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    abstract protected function buildRecordDisplay(array $record): array;

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    abstract protected function extractRecordData(array $record): array;

    /**
     * Entity-specific per-record validation beyond custom attributes. Return an
     * error message to skip the record, or null to proceed.
     *
     * @param  array<string, mixed>  $record
     */
    protected function validateRecord(array $record, User $user): ?string
    {
        return null;
    }

    protected function requiredCapability(): ?WorkspaceCapability
    {
        return WorkspaceCapability::RecordsCreate;
    }

    private function missingCapabilityError(User $user): ?string
    {
        $capability = $this->requiredCapability();

        return $capability instanceof WorkspaceCapability ? $this->capabilityError($user, $capability) : null;
    }

    public function schema(JsonSchema $schema): array
    {
        $user = auth()->user();

        $customAttributesDescription = $user instanceof User
            ? resolve(CustomAttributesSchemaDescriber::class)->describe($user->currentWorkspace, $this->entityType())
            : 'Custom attribute values as key-value pairs.';

        $recordProperties = array_merge(
            $this->entitySchema($schema),
            ['custom_attributes' => $schema->object()->description($customAttributesDescription)],
        );

        return [
            'records' => $schema->array()
                ->items($schema->object($recordProperties))
                ->required()
                ->description(
                    "The {$this->entityType()} records to create. Pass ONE item for a single record,"
                    .' or up to '.config('chat.max_batch_size').' items to create them all in ONE proposal'
                    .' (never loop one call per record).',
                ),
        ];
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();

        $capabilityError = $this->missingCapabilityError($user);

        if ($capabilityError !== null) {
            return $capabilityError;
        }

        $planLimitError = $this->planStepLimitError();

        if ($planLimitError !== null) {
            return (string) json_encode(['error' => $planLimitError], JSON_UNESCAPED_SLASHES);
        }

        $records = $request['records'] ?? null;

        if (! is_array($records) || $records === []) {
            return (string) json_encode(['error' => 'Provide `records`: a non-empty array of records to create.'], JSON_UNESCAPED_SLASHES);
        }

        $maxBatchSize = (int) config('chat.max_batch_size');

        if (count($records) > $maxBatchSize) {
            return (string) json_encode(['error' => "Too many records: at most {$maxBatchSize} per proposal."], JSON_UNESCAPED_SLASHES);
        }

        $validator = resolve(CustomAttributesRequestValidator::class);
        $formatter = resolve(CustomAttributesDisplayFormatter::class);
        $definitions = resolve(WorkspaceCustomAttributes::class)->forEntity($user->currentWorkspace, $this->entityType())->where('active', true)->keyBy('code');

        $actionRecords = [];
        $items = [];

        /** @var list<array{record: string, reason: string}> $skipped */
        $skipped = [];

        // Per-record validation failures skip the record, never the whole call:
        // the real field rules (including unique-value checks, which is how a
        // duplicate person email is rejected) run here, the valid records still
        // become ONE proposal, and the skipped ones are reported back with their
        // reasons so the model can tell the user exactly what was left out.
        foreach (array_values($records) as $index => $record) {
            if (! is_array($record)) {
                return (string) json_encode(['error' => "records[{$index}] must be an object."], JSON_UNESCAPED_SLASHES);
            }

            $nameError = $this->nameError($record, required: true);

            if ($nameError !== null) {
                $skipped[] = $this->skippedRecord($record, $index, $nameError);

                continue;
            }

            $validation = $validator->validate($user, $this->entityType(), $record['custom_attributes'] ?? null, viewerZone: ViewerZone::strict($user->effectiveTimezone()), definitions: $definitions, conversationId: $this->resolveConversationId(), turnId: $this->resolveTurnId());

            if ($validation->error !== null) {
                $skipped[] = $this->skippedRecord($record, $index, $validation->error);

                continue;
            }

            $recordError = $this->validateRecord($record, $user);

            if ($recordError !== null) {
                $skipped[] = $this->skippedRecord($record, $index, $recordError);

                continue;
            }

            $data = $this->extractRecordData($record);
            $foreignKeyError = $this->foreignKeyError($user, $data);

            if ($foreignKeyError !== null) {
                $skipped[] = $this->skippedRecord($record, $index, $foreignKeyError);

                continue;
            }

            if ($validation->cleanFields !== []) {
                $data['custom_attributes'] = $validation->cleanFields;
            }

            $actionRecords[] = $data;
            $items[] = $this->withCustomAttributeRows(
                $this->buildRecordDisplay($record),
                $formatter->format($user, $this->entityType(), $validation->cleanFields, oldModel: null, definitions: $definitions),
            );
        }

        if ($actionRecords === []) {
            return $this->everyRecordFailedError($skipped);
        }

        $isBatch = count($actionRecords) > 1;

        $actionData = $isBatch
            ? ['_batch' => true, 'records' => $actionRecords]
            : $actionRecords[0];

        $displayData = $isBatch
            ? [
                'title' => $this->proposalEntity()->batchTitle(PendingActionOperation::Create, count($items)),
                'summary' => $this->proposalEntity()->batchSummary(PendingActionOperation::Create, count($items)),
                'items' => $items,
            ]
            : $items[0];

        $pending = resolve(PendingActionService::class)->createProposal(
            user: $user,
            conversationId: $this->resolveConversationId(),
            actionClass: $this->actionClass(),
            operation: PendingActionOperation::Create,
            entityType: $this->proposalEntity(),
            actionData: $actionData,
            displayData: $displayData,
            turnId: $this->resolveTurnId(),
        );

        $envelope = PendingActionEnvelope::for($pending, class_basename($this->actionClass()), $pending->action_data);

        return (string) json_encode($this->withSkippedRecords($envelope, $skipped), JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $display
     * @param  list<array<string, mixed>>  $customAttributeRows
     * @return array<string, mixed>
     */
    private function withCustomAttributeRows(array $display, array $customAttributeRows): array
    {
        if ($customAttributeRows === []) {
            return $display;
        }

        $existingFields = $display['fields'] ?? [];
        $display['fields'] = array_merge(is_array($existingFields) ? $existingFields : [], $customAttributeRows);

        return $display;
    }
}
