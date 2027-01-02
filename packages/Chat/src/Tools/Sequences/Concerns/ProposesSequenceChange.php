<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\Sequences\Concerns;

use App\Mcp\Schema\SequenceSchema;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Actions\ApplySequenceChange;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\Tools\SequenceDisplay;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Tools\Concerns\LimitsPlanSteps;
use Relaticle\Chat\Tools\Concerns\ReportsSkippedRecords;
use Relaticle\Chat\Tools\Concerns\ReportsValidationFailures;
use Relaticle\Chat\Tools\Concerns\ValidatesOwnedForeignKeys;
use Relaticle\Chat\Tools\Concerns\WithConversationContext;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\SequencesQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait ProposesSequenceChange
{
    use LimitsPlanSteps;
    use ReportsSkippedRecords;
    use ReportsValidationFailures;
    use ValidatesOwnedForeignKeys;
    use WithConversationContext;

    abstract protected function operation(): string;

    public function description(): string
    {
        return SequenceSchema::description($this->operation(), proposal: true)
            .($this->operation() === SequenceOperation::PUBLISH
                ? ' To publish a sequence you save earlier in this turn, pass sequence_id as `$ref:<pending_action_id>` of that save, and the revision the save leaves it at: 1 for a new sequence.'
                : '')
            .' Returns a proposal for the user to approve. Nothing changes until they do.';
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return SequenceSchema::schema($this->operation(), $schema, proposal: true);
    }

    /** @return array<string, class-string<Sequence|Enrollment>> */
    protected function ownedForeignKeys(): array
    {
        return ['sequence_id' => Sequence::class, 'enrollment_id' => Enrollment::class];
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            resolve(SequencesQuery::class)->authorize($user);
        } catch (HttpException $exception) {
            return (string) json_encode(['error' => SequenceOperation::errorText($exception)], JSON_UNESCAPED_SLASHES);
        }

        $planLimitError = $this->planStepLimitError();

        if ($planLimitError !== null) {
            return (string) json_encode(['error' => $planLimitError], JSON_UNESCAPED_SLASHES);
        }

        try {
            $records = new SequenceOperation($this->operation())->input($request->all())['records'];
        } catch (ValidationException $exception) {
            return $this->validationError($exception);
        }

        [$entity, $actionRecords, $items, $skipped] = $this->checkedRecords($user, is_array($records) ? array_values($records) : []);

        if (! $entity instanceof ProposalEntity) {
            return $this->everyRecordFailedError($skipped);
        }

        $isBatch = count($actionRecords) > 1;

        $pending = resolve(PendingActionService::class)->createProposal(
            user: $user,
            conversationId: $this->resolveConversationId(),
            actionClass: ApplySequenceChange::class,
            operation: PendingActionOperation::Create,
            entityType: $entity,
            actionData: $isBatch ? ['_batch' => true, 'records' => $actionRecords] : $actionRecords[0],
            displayData: $isBatch
                ? [
                    'title' => $entity->batchTitle(PendingActionOperation::Create, count($items)),
                    'summary' => $entity->batchSummary(PendingActionOperation::Create, count($items)),
                    'record_type' => $items[0]['record_type'] ?? $entity->value,
                    'items' => $items,
                ]
                : $items[0],
            turnId: $this->resolveTurnId(),
        );

        return (string) json_encode(
            $this->withSkippedRecords(PendingActionEnvelope::for($pending, Str::beforeLast(class_basename(self::class), 'Tool'), $pending->action_data), $skipped),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param  list<mixed>  $records
     * @return array{?ProposalEntity, list<array<string, mixed>>, list<array<string, mixed>>, list<array{record: string, reason: string}>}
     */
    private function checkedRecords(User $user, array $records): array
    {
        $operation = new SequenceOperation($this->operation());
        $display = resolve(SequenceDisplay::class);
        $entity = null;
        $actionRecords = [];
        $items = [];
        $skipped = [];

        foreach ($records as $index => $record) {
            $label = is_array($record) ? $record : [];

            try {
                $row = $operation->record(is_array($record) ? Arr::except($record, ['request_id', 'approval']) : $record, proposal: true);
            } catch (ValidationException $exception) {
                $skipped[] = $this->skippedRecord($label, $index, SequenceOperation::errorText($exception));

                continue;
            }

            $proposal = $this->foreignKeyError($user, $row) ?? $display->proposal($user, $operation->operation, $row);

            if (is_array($proposal) && ($entity ?? $proposal['entity']) !== $proposal['entity']) {
                $proposal = 'One call proposes one kind of change. Propose this record in a separate call.';
            }

            $stored = is_array($proposal) ? $this->withRequestId($proposal['record']) : [];

            if (isset($stored['request_id']) && in_array($stored['request_id'], Arr::pluck($actionRecords, 'record.request_id'), true)) {
                $proposal = 'This repeats an earlier record of the same call. It is proposed once.';
            }

            if (is_string($proposal)) {
                $skipped[] = $this->skippedRecord($label, $index, $proposal);

                continue;
            }

            $entity = $proposal['entity'];
            $actionRecords[] = ['operation' => $operation->operation, 'name' => $proposal['display']['name'] ?? '', 'record' => $stored];
            $items[] = $proposal['display'];
        }

        return [$entity, $actionRecords, $items, $skipped];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function withRequestId(array $record): array
    {
        if (! in_array($this->operation(), [SequenceOperation::ENROLL, SequenceOperation::COMMAND, SequenceOperation::MANAGE], true)) {
            return $record;
        }

        $proposed = [$this->resolveConversationId(), $this->resolveTurnId(), Arr::sortRecursive($record)];

        return [...$record, 'request_id' => hash('sha256', json_encode($proposed, JSON_THROW_ON_ERROR))];
    }
}
