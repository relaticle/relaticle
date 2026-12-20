<?php

declare(strict_types=1);

namespace App\Mcp\Schema;

use App\Enums\CrmEntity;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use InvalidArgumentException;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\Step;

final readonly class SequenceSchema
{
    public static function description(string $operation, bool $proposal = false): string
    {
        $key = $proposal ? '' : ' request_id is an idempotency key: a repeat with the same id changes nothing and returns the run as it is now, so every new attempt needs a new id.';

        return match ($operation) {
            SequenceOperation::LIST => 'List the follow-up sequences of this workspace: each one\'s name, revision, published version and whether it accepts new enrollments. Call it to find a sequence id before reading, editing, publishing or enrolling.',
            SequenceOperation::GET => 'Read one sequence: its draft steps and schedule, and the published version that new enrollments use. Call it before editing, because a save replaces the whole step list and needs the current revision.',
            SequenceOperation::SAVE => 'Create or edit sequence drafts. A sequence is an ordered list of manual reminders (email, call or task), each with a wait in days before it. Every step becomes a task for a person, and nothing is ever sent. For a new sequence pass revision 0. To edit, pass sequence_id, its current revision and the full step list, keeping the id of each step you keep. A draft changes nothing for enrolled records until it is published.',
            SequenceOperation::PUBLISH => 'Publish the saved draft of a sequence as a new version, at the revision the last save or read returned. New enrollments use the published version, and runs already started keep theirs. Set accept_starts to true to let records be enrolled, or false to stop new enrollments. To change accept_starts alone and leave draft edits unpublished, pass publish false. Publishing sends nothing.',
            SequenceOperation::PREVIEW => 'Preview enrolling records in a published sequence. Nothing starts. Each row returns a disposition (start, review or skip), its reasons, the planned dates, the choices for the record to follow, the recipient and the owner, and a `record` to pass to the enroll tool unchanged. When a row says review, settle what its reasons name, asking the user when the choice is theirs, then preview again. A row that says skip cannot be enrolled.',
            SequenceOperation::ENROLL => $proposal
                ? 'Start a sequence for records. Pass each `record` exactly as the latest preview returned it. A record whose preview says review or skip, or is out of date, is refused with the reason. A run that overlaps another one waits for its owner to review it. The first reminder becomes a task when it is due.'
                : 'Start a sequence for records. Pass each `record` exactly as the latest preview returned it, and add a request_id.'.$key.' That includes a retry after a review row. Each row returns a disposition: started, pending (another run overlaps and its owner must review it), existing (already enrolled, so nothing new starts), review (the preview is out of date, so preview again) or skip (the record cannot be enrolled). Only started and pending mean a run exists. The first reminder becomes a task when it is due.',
            SequenceOperation::RUNS => 'List sequence runs, one per enrolled record, each with its current step, the time it is planned for, the outcomes that step accepts and the revision a run update needs. Filter by sequence, followed record, owner or one run. `due` filters the current step by the caller\'s local day.',
            SequenceOperation::COMMAND => 'Record what happened on the current step of a run, or pause, resume, stop or reassign the run. Copy enrollment_id, step_id and revision from the latest run listing.'.$key.' sent, reached, no_answer and completed log a real attempt at the time in `at`. reached ends the run, because the conversation happened. sent records that the person sent the email themselves. skipped moves on without an attempt. paused and stopped need a reason, resumed needs a future `at` and a paused run, and reassigned needs assignee_id.',
            default => throw new InvalidArgumentException("Unknown sequence operation [{$operation}]."),
        };
    }

    /** @return array<string, Type> */
    public static function schema(string $operation, JsonSchema $schema, bool $proposal = false): array
    {
        $page = [
            'page' => $schema->integer()->min(1),
            'per_page' => $schema->integer()->min(1)->max(SequenceOperation::MAX_RECORDS),
        ];

        return match ($operation) {
            SequenceOperation::LIST => [...$page, 'search' => $schema->string()->description('Part of a sequence name.')],
            SequenceOperation::GET => ['sequence_id' => $schema->string()->required()],
            SequenceOperation::RUNS => [...$page,
                'sequence_id' => $schema->string(),
                'enrollment_id' => $schema->string()->description('One run.'),
                'target_id' => $schema->string()->description('The id of the followed company, person or opportunity.'),
                'owner_id' => $schema->string()->description('The workspace member who owns the run.'),
                'due' => $schema->string()->enum(SequenceOperation::DUE)],
            default => ['records' => $schema->array()
                ->items($schema->object(self::fields($operation, $schema, $proposal))->withoutAdditionalProperties())
                ->min(1)->max(SequenceOperation::MAX_RECORDS)->required()],
        };
    }

    /** @return array<string, Type> */
    private static function fields(string $operation, JsonSchema $schema, bool $proposal): array
    {
        $revision = ['revision' => $schema->integer()->min(0)->required()];
        $sequence = ['sequence_id' => $schema->string()->required()];
        $request = $proposal ? [] : ['request_id' => $schema->string()->required()->description('An idempotency key, new for every new attempt.')];

        return match ($operation) {
            SequenceOperation::SAVE => [...$revision,
                'sequence_id' => $schema->string()->description('Omit for a new sequence.'),
                'name' => $schema->string()->required(),
                'steps' => $schema->array()->items($schema->object(self::stepFields($schema))->withoutAdditionalProperties()),
                'days' => $schema->array()->items($schema->integer()->min(1)->max(7))->description('Weekdays reminders may fall on. Monday is 1.'),
                'starts_at' => $schema->string()->description('Start of the working hours, as HH:mm.'),
                'ends_at' => $schema->string()->description('End of the working hours, as HH:mm.'),
                'timezone' => $schema->string()->description('An IANA zone such as Europe/Berlin.')],
            SequenceOperation::PUBLISH => [...$sequence, ...$revision,
                'accept_starts' => $schema->boolean()->description('Whether records can be enrolled. Required when publish is false.'),
                'publish' => $schema->boolean()->description('Defaults to true. Pass false to change accept_starts only.')],
            SequenceOperation::PREVIEW, SequenceOperation::ENROLL => [...$sequence,
                'source_type' => $schema->string()->enum(array_column(CrmEntity::cases(), 'value'))->required(),
                'source_id' => $schema->string()->required(),
                'owner_id' => $schema->string()->description('A workspace member who can create tasks.'),
                'target' => $schema->string()->description('The record to follow, as type:id from the preview choices.'),
                'recipient_id' => $schema->string(),
                'address' => $schema->string(),
                'restart_after' => $schema->string()->description('The ended run a preview offered to restart.'),
                'overrides' => $schema->object()->description('Per step id: title, notes, gap or unit for this record only.'),
                ...($operation === SequenceOperation::ENROLL ? [...$request,
                    'version_id' => $schema->string()->required(),
                    'preview_at' => $schema->integer()->required()->description('The preview time in Unix seconds, as the preview returned it.'),
                    ...($proposal ? [] : ['approval' => $schema->string()->required()])] : [])],
            SequenceOperation::COMMAND => [...$revision, ...$request,
                'enrollment_id' => $schema->string()->required(),
                'step_id' => $schema->string()->required(),
                'command' => $schema->string()->enum(SequenceOperation::COMMANDS)->required(),
                'assignee_id' => $schema->string()->description('A workspace member. Required for reassigned.'),
                'reason' => $schema->string()->description('Required for paused and stopped.'),
                'at' => $schema->string()->description('ISO 8601 with seconds and offset, such as 2027-01-04T09:00:00+01:00.')],
            default => [],
        };
    }

    /** @return array<string, Type> */
    private static function stepFields(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('Keep the id of an existing step. Omit for a new one.'),
            'kind' => $schema->string()->enum(array_keys(Step::ICONS))->required(),
            'title' => $schema->string()->required(),
            'notes' => $schema->string()->description('Instructions for the person doing the step.'),
            'gap' => $schema->integer()->min(0)->max(365)->description('Days to wait after the previous step.'),
            'unit' => $schema->string()->enum(Step::UNITS)->description('Whether gap counts calendar or business days.'),
            'policy' => $schema->string()->enum(Step::POLICIES)->description('ask waits for an outcome, required cannot be skipped, expire lapses when the next step is due.'),
            'assignee_id' => $schema->string()->description('A workspace member. Defaults to the run owner.'),
            'mode' => $schema->string()->enum(['reminder']),
        ];
    }
}
