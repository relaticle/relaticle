<?php

declare(strict_types=1);

namespace App\Mcp\Schema;

use App\Enums\CrmEntity;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use InvalidArgumentException;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;

final readonly class SequenceSchema
{
    public static function description(string $operation, bool $proposal = false): string
    {
        $key = $proposal ? '' : ' request_id is an idempotency key: a repeat with the same id changes nothing and returns the run as it is now, so every new attempt needs a new id.';

        return match ($operation) {
            SequenceOperation::LIST => 'List the follow-up sequences of this workspace: each one\'s name, status (draft, on, off or archived), revision, published version, whether it accepts new enrollments, how many people are in progress and when something last happened in it. Archived sequences are left out unless you ask for that status. A sequence nobody shared with the caller is never listed. Call it to find a sequence id before reading, editing, publishing or enrolling.',
            SequenceOperation::GET => 'Read one sequence: its draft steps, schedule and exits, and the published version that new enrollments use. A reply to an email linked to a run always ends that run. exit_on_meeting and exit_stages are the exits its author chose, and exit_stage_options lists the stages to choose from. Call it before editing, because a save removes every step you leave out and needs the current revision. `automation` is tasks when every step is a manual reminder. Any other value means the sequence has email steps that run without a person: only active means its published version may run them, and earlier means the published version only creates tasks while an earlier version is still activated for records in progress. When it is not active, give the user `automation_note` and `review_url`, because only an owner or admin can activate it, in the app. `entry` describes the entry trigger of the published version: its state (none, off, review, automatic, fallback or blocked) with a note for the user, and under `proposals` the records it proposed that still wait for a person, each with why it matched and anything unclear. The rule itself is `trigger` in the draft and in the published definition. A proposal is not a run: to start one, preview and enroll that record like any other, with its source_type and source_id, which answers the proposal. Turning a trigger on, off or to start by itself is done only in the app.',
            SequenceOperation::SAVE => 'Create or edit sequence drafts. A sequence is an ordered list of steps (email, task, note or update), each with a wait in days before it. An email or task step is a manual reminder unless you set its mode: it becomes a task for a person, and nothing is sent. A call, a visit or a message on another channel is a task step whose title says what to do. A note step adds a note with its body to the record of the run. An update step sets or clears fields of that record: give it entity and changes. Both run without a person as the enrollment owner, so the published version needs the same activation in the app, and a value changed after the run started is never overwritten without its owner confirming there. An email step with mode draft or automatic runs without a person, and no tool can allow that. With draft, the email waits until its sender approves the exact message in the app. With automatic, it is sent with no further click, from the mailbox chosen at enrollment. The result then carries `automation`, `automation_note` and `review_url`: an owner or admin must review and activate the published version in the app, so give the user that link. For a new sequence pass revision 0. To edit, pass sequence_id, its current revision and the full step list in order, keeping the id of each step you keep. A field you leave out of a kept step stays as it is, and a step you leave out is removed. A new step gets its id when it is saved, so to use the result of an earlier step in a later one, save the steps first, read the sequence for their ids, then save again with step.<id>.result in the later step. A draft changes nothing for enrolled records until it is published. `trigger` sets the one entry trigger of the sequence, or null for none: when a company, person or opportunity is created, or when a single-choice field of it changes into one option, the record is proposed for the sequence. Saving or publishing a trigger turns nothing on: an owner or admin turns it on in the app for each published version, and it never proposes records that matched before that.',
            SequenceOperation::PUBLISH => 'Publish the saved draft of a sequence as a new version, at the revision the last save or read returned. New enrollments use the published version, and runs already started keep theirs. Set accept_starts to true to let records be enrolled, or false to stop new enrollments. To change accept_starts alone and leave draft edits unpublished, pass publish false. Publishing sends nothing and activates nothing: email steps with mode draft or automatic stay held until an owner or admin activates the version in the app, at `review_url`.',
            SequenceOperation::MANAGE => 'Duplicate, archive, restore or delete sequences, at the revision the last save or read returned. duplicated makes a new draft with the same steps, settings and description. The copy is off and holds no people, no approval and no mailbox permission. archived turns the sequence off and hides it from the list. The people in it go on with their steps unless you pass stop_runs true, which stops every one of them in the background. Ask the user which they want when people are in progress. restored brings an archived sequence back, still off. deleted removes a sequence that was never published, for good. A published one keeps the history of its people, so archive it instead.'.($proposal ? '' : ' request_id is an idempotency key: a repeated duplicated with the same id returns the same copy.').' Sharing a sequence is done only in the app.',
            SequenceOperation::PREVIEW => 'Preview enrolling records in a published sequence. Nothing starts. Each row returns a disposition (start, review or skip), its reasons, the planned dates, the subject and body of each email step filled in for that record under `messages`, the choices for the record to follow, the recipient and the owner, and a `record` to pass to the enroll tool unchanged. When a row says review, settle what its reasons name, asking the user when the choice is theirs, then preview again. A row that says skip cannot be enrolled. A sequence with email steps that run without a person adds a reason until an owner or admin has activated its version in the app, the run owner has allowed their mailbox there, and this connection holds the email send permission. A connection can start such a run only with its own user as the owner. Such a sequence also adds a reason when the address opted out of sequence email or hard-bounced, when a reply or meeting on another run of that address waits for its owner, and while reply detection has a known gap on the sending mailbox, which the mailbox owner settles in the app. A sequence with only reminders still starts for an address that opted out and says so under `notices`.',
            SequenceOperation::ENROLL => $proposal
                ? 'Start a sequence for records. Pass each `record` exactly as the latest preview returned it. A record whose preview says review or skip, or is out of date, is refused with the reason. A run that overlaps another one waits for its owner to review it. The first reminder becomes a task when it is due.'
                : 'Start a sequence for records. Pass each `record` exactly as the latest preview returned it, and add a request_id.'.$key.' That includes a retry after a review row. Each row returns a disposition: started, pending (another run overlaps and its owner must review it), existing (already enrolled, so nothing new starts), review (the preview is out of date, so preview again) or skip (the record cannot be enrolled). Only started and pending mean a run exists. The first reminder becomes a task when it is due. A run with email steps that run without a person stays tied to the access token or connection that started it, and its owner must be the user of that connection.',
            SequenceOperation::RUNS => 'List sequence runs, one per enrolled record, each with its current step, the time it is planned for, the outcomes that step accepts and the revision a run update needs. `message` is the frozen text of the current step once it was prepared. `delivery` is set once an email step that runs without a person has an email: its state (review, queued, sending, sent, failed, uncertain or cancelled), the sender, the recipient and the error of a failed send. A run in state approval_needed waits for its sender to approve that exact email in the app, where they can also edit it for this one recipient. No tool can approve or edit it. The outcome skipped sends nothing and goes on with the next step, and a required step does not take it. A run in state queued has the email in the outbox of its sender: the run moves on only when the email is recorded as sent, from the time it really left. A run in state review_needed carries `hold`: the approved and current value of each changed variable, or the reason a value is missing. Its owner reviews it in the app. A run in state match_needed is paused because an email or a meeting may belong to it: `match` names the kind (reply, meeting or bounce) and why it is uncertain (ambiguous, automatic, conversation, new_email or report). new_email means the person wrote a new email to the run owner instead of replying. Its owner confirms it in the app: a reply or meeting ends the run, and a bounce suppresses the address and leaves the run where it was. For a reply or a meeting, ask the user whether it was about this run: contacted says yes and ends the run, and resumed says no and puts it back exactly where it was. Without an answer the run ends as finished after 14 days. `resumes_at` is set on a paused run whose recipient sent an automatic reply that names a return date: the run goes on by itself at that time, the day after the return date. Nobody has to resume it, and a member who may update the run still can. It is null for every other run, also for one a person paused. A run in state automation_held carries `automation_hold`: the reason a step that runs without a person was not allowed to run, and how to recover. When an update step met a value that changed after the run started, the reason is change_conflict and `change` lists each field with its value at enrollment, now and proposed. Only the enrollment owner confirms it, in the app. The outcome skipped keeps the value as it is now. `automation_hold.recovery` names the way out: skip_or_stop on the run, or reconnect, sync_on, wait, confirm and check in the app. retry_send means the mail provider refused the email for the reason in `delivery.error`: the owner checks again in the app and the same email is queued for the next sending time. confirm_sent means the provider may have accepted the email without confirming it: it is never sent again by itself, and the owner marks it as sent or sends it again on purpose in the app. retry_text means AI could not write the text of the step (ai_failed) or the workspace has no AI credits (ai_credits): nothing was sent, and the owner checks again in the app or the step is skipped. A run without an address is held with the reason address when such a step is due. `suppressed` is true when the address of the run opted out of sequence email or hard-bounced: an email step that runs without a person is then held with the reason suppressed, while a reminder still becomes a task. `wait` names what such a step waits for: the mailbox to sync (sync_stale), incoming mail to be processed (signals), room in a full outbox (outbox_full), its turn in the sending pace of the mailbox (pace), the name Outlook gives the conversation it answers (conversation), the text AI writes for this person (ai_text), the approval of its sender (approval) or the outbox to send the email (outbox). All but approval clear by themselves, so do nothing. replied, meeting_booked and stage_reached are runs an exit ended, and contacted is a run a person ended because they reached the recipient. Filter by sequence, owner, one run or record: `target_id` finds the runs that follow a record and the runs that write to a person, whatever they follow. `due` filters the current step by the caller\'s local day.',
            SequenceOperation::REPORT => 'Report on one sequence, over the runs the caller may see. `from` and `to` keep the runs that started on those days, and without them the report covers the whole life of the sequence. `statuses` counts each run once by where it stands now (waiting, review, paused, held, failed, active or finished). `runs` is their sum under any filter: the runs the outcome and owner filters leave, whatever the status filter. `opened` is the number of runs all filters open, equal to `runs` when no status is chosen. `events` counts recorded events by their own identity and says how many runs hold one: emails_sent (a real send or one a person logged, never a draft and never a message whose delivery is uncertain), replies, contacts_made (a person logged that they reached the recipient outside the linked emails), meetings, opt_outs (logged by a member, confirmed by the recipient on the unsubscribe link, or added in settings) and bounces. `exits` splits the finished runs by why they ended: completed (the run went through its last step, whatever the outcomes), replied, meeting_booked, stage_reached, contacted, stopped, opted_out, bounced or dismissed. opted_out and bounced count a stopped run only when that event was recorded before the stop. `owners` lists each owner with the runs the status and outcome filters leave, and runs with no owner under the id none. An exit is not a success: never add totals up into one. `reply_rate` and `contact_rate` count people, each as `count` of `of`, and a person with several runs counts once: the people who replied of the people who got an email, and the people whose run ended as contacted, replied or meeting_booked of the people who started. A run without a person counts as itself. `reply_rate` is null while no mailbox is connected, because nothing can find a reply then: say that, and never call it 0%. `steps` gives for each step the people who got there, the emails sent and its reply rate. A reply belongs to the last email sent before it. `weeks` gives the people who started in each week, named by its Monday, and how many of them replied, whenever that was. `deleted` counts the runs whose record or person was deleted. No other number holds them and no listing shows them. `proposals` counts open proposals, which are not runs. Each total carries `criteria`: pass them to the run listing to get exactly the runs behind it. status, outcome and owner each narrow the totals of the other two, and all of them narrow the rates, `steps` and `weeks`.',
            SequenceOperation::COMMAND => 'Record what happened on the current step of a run, pause, resume, stop or reassign the run, or record that its recipient opted out. Copy enrollment_id, step_id and revision from the latest run listing.'.$key.' sent and completed log what a person did on the current step at the time in `at`, and the run goes on with its next step. sent records that the person sent the email themselves. An email that left the connected mailbox of the assignee or the run owner to the address of the run is found and logged without this command, usually within minutes. contacted records that somebody reached the recipient, by phone, in a meeting or on any other channel, at the time in `at`. It ends the run from any step, also while the run waits, is paused or is held, because the follow-up did its job. Do not use it for an attempt nobody answered: that is completed. No command approves, sends or retries an email of a run: that is done in the app. skipped moves on without an attempt. paused, stopped and contacted cancel an email of the run that is still queued, and never one already handed to the mail provider. paused and stopped need a reason, resumed needs a future `at` and a paused run, and reassigned needs assignee_id. On a match_needed run, contacted says the email or meeting was about this run and ends it, and resumed says it was not: the run continues where it was and `at` is ignored. reassigned is refused while the current step is an email that runs without a person. opted_out records that the recipient asked for no more sequence email: the address of the run gets no email step that runs without a person from this workspace again, on any sequence, and the run keeps its state. It is refused for a run without an address, and only an owner or admin can lift it, in the app, unless the recipient also unsubscribed with the link in an email, which nobody can lift. On a run held with the reason suppressed, address, ai_failed or ai_credits, skipped moves past the held step unless the step is required.'.($proposal ? '' : ' Resuming a run with email steps that run without a person needs the email send permission, is allowed only to the enrollment owner, and ties the run to this connection.'),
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
            SequenceOperation::LIST => [...$page, 'search' => $schema->string()->description('Part of a sequence name.'),
                'status' => $schema->string()->enum(SequenceOperation::STATUSES)->description('draft was never published, on accepts new enrollments, and off is published and does not. Without it, every sequence that is not archived is listed.'),
                'author_id' => $schema->string()->description('The workspace member who created the sequence.'),
                'favorite' => $schema->boolean()->description('True for only the favorites of the caller, false for only the others.'),
                'sort' => $schema->string()->enum(SequenceOperation::SORTS)->description('Defaults to created_at. in_progress sorts by the number of people in progress.'),
                'direction' => $schema->string()->enum(['asc', 'desc'])->description('Defaults to asc.')],
            SequenceOperation::GET => ['sequence_id' => $schema->string()->required()],
            SequenceOperation::RUNS => [...$page,
                'sequence_id' => $schema->string(),
                'enrollment_id' => $schema->string()->description('One run.'),
                'target_id' => $schema->string()->description('The id of a company, person or opportunity. It finds the runs that follow this record, and the runs that write to this person.'),
                'due' => $schema->string()->enum(SequenceOperation::DUE),
                ...self::reportFilters($schema)],
            SequenceOperation::REPORT => ['sequence_id' => $schema->string()->required(), ...self::reportFilters($schema)],
            default => ['records' => $schema->array()
                ->items($schema->object(self::fields($operation, $schema, $proposal))->withoutAdditionalProperties())
                ->min(1)->max(SequenceOperation::MAX_RECORDS)->required()],
        };
    }

    /** @return array<string, Type> */
    private static function reportFilters(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_keys(SequenceReportQuery::STATUSES))->description('Where a run stands now.'),
            'outcome' => $schema->string()->enum([...array_keys(SequenceReportQuery::EVENTS), ...SequenceReportQuery::EXITS])
                ->description('Runs that hold at least one such recorded event, or finished runs that ended for this reason.'),
            'owner' => $schema->string()->description('The id of the workspace member who owns the run, or '.SequenceReportQuery::NO_OWNER.' for runs with no owner.'),
            'from' => $schema->string()->description('Runs that started on this day or later, as YYYY-MM-DD in the time zone of the caller.'),
            'to' => $schema->string()->description('Runs that started on this day or earlier, as YYYY-MM-DD in the time zone of the caller.'),
        ];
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
                'description' => $schema->string()->max(Sequence::DESCRIPTION_MAX_LENGTH)->nullable()->description('What the sequence is for, for the people in the workspace. Omit it to keep it, or pass null to clear it.'),
                'steps' => $schema->array()->max(Definition::MAX_STEPS)->items($schema->object(self::stepFields($schema))->withoutAdditionalProperties()),
                'days' => $schema->array()->items($schema->integer()->min(1)->max(7))->description('Weekdays reminders may fall on. Monday is 1.'),
                'starts_at' => $schema->string()->description('Start of the working hours, as HH:mm.'),
                'ends_at' => $schema->string()->description('End of the working hours, as HH:mm.'),
                'timezone' => $schema->string()->description('An IANA zone such as Europe/Berlin.'),
                'exit_on_meeting' => $schema->boolean()->description('End a run when a new meeting with its recipient is confirmed on the calendar of the run owner. Needs a connected calendar.'),
                'exit_stages' => $schema->array()->items($schema->string())->description('Opportunity stage option ids from exit_stage_options of a sequence read. A run that follows an opportunity ends when the opportunity moves to one of them.'),
                'one_conversation' => $schema->boolean()->description('Each email answers the one before it, under "Re:" and the first subject. Defaults to true. With false, every email needs its own subject.'),
                'signature' => $schema->boolean()->description('Add the default signature of the sending mailbox to the emails that run without a person. Defaults to true.'),
                'unsubscribe' => $schema->string()->enum(Definition::UNSUBSCRIBE)->description('The wording of the unsubscribe link under the emails that run without a person. default: "Unsubscribe from these emails". short: "Unsubscribe". polite: "If you’d rather not hear from me, unsubscribe here". person: "Not the right person? Unsubscribe". The link itself cannot be left out.'),
                'trigger' => self::trigger($schema)],
            SequenceOperation::PUBLISH => [...$sequence, ...$revision,
                'accept_starts' => $schema->boolean()->description('Whether records can be enrolled. Required when publish is false.'),
                'publish' => $schema->boolean()->description('Defaults to true. Pass false to change accept_starts only.')],
            SequenceOperation::MANAGE => [...$sequence, ...$revision, ...$request,
                'command' => $schema->string()->enum(SequenceOperation::MANAGES)->required(),
                'stop_runs' => $schema->boolean()->description('For archived only: also stop everyone in the sequence. Defaults to false.')],
            SequenceOperation::PREVIEW, SequenceOperation::ENROLL => [...$sequence,
                'source_type' => $schema->string()->enum(array_column(CrmEntity::cases(), 'value'))->required(),
                'source_id' => $schema->string()->required(),
                'owner_id' => $schema->string()->description('A workspace member who can create tasks.'),
                'target' => $schema->string()->description('The record to follow, as type:id from the preview choices.'),
                'recipient_id' => $schema->string(),
                'address' => $schema->string()->description('Leave it out to use the only address of the recipient. When the preview lists several under `addresses`, pass the one the user picks. Pass an empty string for no address.'),
                'restart_after' => $schema->string()->description('The ended run a preview offered to restart.'),
                'mailbox_id' => $schema->string()->description('The mailbox the emails of draft and automatic steps leave from: the id of a mailbox from the list email accounts tool that the user allowed for this sequence in the app. The user then owns the run. Omit it to send from the default mailbox of the owner.'),
                'starts_on' => $schema->string()->description('The day the first step is planned from, as YYYY-MM-DD in the timezone of the sequence. It moves to the next allowed weekday. Omit it to start now.'),
                'overrides' => $schema->object()->description('Per step id: title, notes, gap or unit for this record only. A step with mode draft or automatic takes none.'),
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

    private static function trigger(JsonSchema $schema): Type
    {
        return $schema->object([
            'entity' => $schema->string()->enum(Step::ENTITIES)->required()->description('The record type the trigger watches.'),
            'event' => $schema->string()->enum([Trigger::CREATED, Trigger::CHANGED])->required()->description('created: a record of that type is created. changed: field changes into value.'),
            'field' => $schema->string()->description('For changed only: the code of an active single-choice custom attribute of that record type, such as stage.'),
            'value' => $schema->string()->description('For changed only: the id of one option of that field. The record matches when the field changes into it from another value or from empty.'),
            'filter' => $schema->object()->description('Optional. A filter tree in the format the list tool of that record type takes. Only records that pass it when the change is processed are proposed.'),
            'imports' => $schema->boolean()->description('Count changes made by an import. Defaults to false.'),
            'mailbox' => $schema->boolean()->description('Count records the mailbox sync creates. Defaults to false.'),
        ])->nullable()->description('The entry trigger, or null for none. Changes made in the app, through the API, through MCP and by the assistant always count. Sample data and changes a sequence makes never do.');
    }

    /** @return array<string, Type> */
    private static function stepFields(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('Keep the id of an existing step. Omit for a new one.'),
            'kind' => $schema->string()->enum(array_keys(Step::ICONS))->required(),
            'title' => $schema->string()->required(),
            'notes' => $schema->string()->description('Instructions for the person doing the step.'),
            'subject' => $schema->string()->description('Email steps only. One line of plain text that may hold variables.'),
            'body' => $schema->string()->description('Email and note steps only. For a note it is the text of the note. The message as HTML: p, br, strong, em, s, a, ul, ol and li. A person adds images in the app: send an img back as you read it, or leave it out to remove the image. Plain text also works: a blank line starts a new paragraph. Write a variable as {{path}} in the text, or {{path|fallback}} to use the fallback when the value is empty. Without a fallback, an empty value holds the step for that record. recipient.email and the sender paths take no fallback. Paths: '.implode(', ', VariableValuesQuery::BUILT_IN).', a custom attribute as recipient.<code>, company.<code> or opportunity.<code>, and step.<id of an earlier step>.result or .date. A sequence read lists every path under `variables`. Values are filled in per record when the step is due. A number, date or choice a person approved at enrollment holds the step for review when it changes later.'),
            'gap' => $schema->integer()->min(0)->max(365)->description('Days to wait after the previous step.'),
            'unit' => $schema->string()->enum(Step::UNITS)->description('Whether gap counts calendar or business days.'),
            'policy' => $schema->string()->enum(Step::POLICIES)->description('What happens to an email or task step nobody marked as done. expire, the default, closes it when the next step is due, so the sequence goes on. It waits when the next step has mode automatic, and a last step closes '.Enrollment::LISTEN_DAYS.' days after its date. ask waits until somebody logs or skips it. required waits and cannot be skipped.'),
            'assignee_id' => $schema->string()->nullable()->description('A workspace member. Defaults to the run owner.'),
            'mode' => $schema->string()->enum(Step::MODES)->description('reminder, the default, creates a task for a person. draft and automatic are for email steps only. Both need a body before publishing, and a subject unless the emails of the sequence are one conversation and an earlier email step has one: the later email then answers it under "Re:" and that subject. draft prepares the email for its sender to review, automatic sends it without a person. Neither runs until an owner or admin activates the published version in the app. Omit it for a note or update step: both always run without a person and a read returns automatic for them.'),
            'entity' => $schema->string()->enum(Step::ENTITIES)->nullable()->description('Update steps only, and required there: the record type the step changes. A run only takes the step when its record is of that type.'),
            'changes' => $schema->object([
                'name' => $schema->string()->description('The new name of the record.'),
                'custom_attributes' => $schema->object()->description('Custom attribute values keyed by code, in the write format the record tools take. null clears a value. A date and time needs an offset: without one it is read as UTC.'),
            ])->description('Update steps only: the fields the step sets or clears on the record of the run. Needs at least one field before publishing. A value somebody changed after the run started is never overwritten: the run is held until its owner confirms or skips the step in the app.'),
            'variables' => $schema->array()->items($schema->object(['path' => $schema->string(), 'id' => $schema->string()]))
                ->description('Returned by a read. The save sets it again, so send it back unchanged or omit it.'),
            'attachments' => $schema->array()->items($schema->object(['path' => $schema->string(), 'name' => $schema->string(), 'size' => $schema->integer()]))
                ->description('Returned by a read. A person adds files in the app. Send them back unchanged or omit them, and the step keeps its files.'),
            'prompts' => $schema->array()->items($schema->object(['id' => $schema->string(), 'instruction' => $schema->string(), 'length' => $schema->string()->enum(Definition::PROMPT_LENGTHS)]))
                ->description('Email steps only, at most '.Definition::MAX_PROMPTS.': the texts AI writes for each person when the step is due, from the facts of the record. The body holds each one as {{ai.<id>}}, never the subject, and without a fallback. For a new one, send an id that is a new ULID, the instruction and the length. A person reads the text before the email leaves, so a step with mode automatic cannot be published with one. Omit it to keep the texts of the step. One that the body no longer holds is removed.'),
        ];
    }
}
