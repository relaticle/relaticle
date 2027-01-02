<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\Response;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\SequenceLinks;
use Relaticle\Sequences\Queries\SequencesQuery;

#[Group('Sequences')]
final readonly class EnrollmentController
{
    private const string URL = 'https://example.com/app/acme/sequences/01jz8x0m6v1b4n7q2r5t8w9y3a';

    private const string APPROVAL = 'd22d814758005c7d216169462b2c4e8e3b86fd2e8f46aa042ee72c0faf1ef736';

    private const array RUN = [
        'id' => '01jz8x0m6v1b4n7q2r5t8w9y3f', 'sequence_id' => '01jz8x0m6v1b4n7q2r5t8w9y3a', 'name' => 'Renewal follow-up',
        'target' => 'Northwind renewal', 'target_id' => '01jz8x0m6v1b4n7q2r5t8w9y3g', 'target_type' => 'opportunity',
        'owner_id' => '01jz8x0m6v1b4n7q2r5t8w9y3d', 'assignee_id' => '01jz8x0m6v1b4n7q2r5t8w9y3d', 'recipient_id' => null, 'address' => null,
        'version_id' => '01jz8x0m6v1b4n7q2r5t8w9y3b', 'state' => 'open', 'ended' => false, 'revision' => 2, 'step_id' => '01JZ8X0M6V1B4N7Q2R5T8W9Y3C',
        'step' => [
            'id' => '01JZ8X0M6V1B4N7Q2R5T8W9Y3C', 'kind' => 'task', 'title' => 'Call about the renewal', 'gap' => 2, 'unit' => 'calendar', 'mode' => 'reminder', 'policy' => 'expire',
            'assignee_id' => null, 'notes' => '', 'subject' => '', 'body' => '', 'variables' => [], 'entity' => null, 'changes' => [], 'attachments' => [], 'prompts' => [],
        ],
        'outcomes' => ['completed', 'skipped'], 'planned_at' => '2027-01-06T09:00:00+00:00', 'message' => null, 'delivery' => null, 'hold' => null, 'match' => null,
        'automation_hold' => null, 'change' => null, 'wait' => null, 'resumes_at' => null, 'suppressed' => false, 'url' => self::URL.'?enrollment=01jz8x0m6v1b4n7q2r5t8w9y3f',
    ];

    private const array PREVIEW = [
        'sequence_id' => '01jz8x0m6v1b4n7q2r5t8w9y3a', 'sequence' => 'Renewal follow-up', 'accept_starts' => true, 'source_id' => '01jz8x0m6v1b4n7q2r5t8w9y3g', 'name' => 'Northwind renewal',
        'disposition' => 'start', 'reasons' => [], 'notices' => [], 'overlap' => false, 'restart_after' => null, 'existing_id' => null,
        'targets' => ['opportunity:01jz8x0m6v1b4n7q2r5t8w9y3g' => 'Opportunity · Northwind renewal'], 'people' => [], 'addresses' => [], 'owner' => 'Dana Whitfield',
        'steps' => [['id' => '01JZ8X0M6V1B4N7Q2R5T8W9Y3C', 'kind' => 'task', 'title' => 'Call about the renewal', 'mode' => 'reminder']],
        'dates' => ['01JZ8X0M6V1B4N7Q2R5T8W9Y3C' => '2027-01-06T09:00:00+00:00'], 'messages' => [], 'protected' => [],
        'record' => [
            'sequence_id' => '01jz8x0m6v1b4n7q2r5t8w9y3a', 'source_type' => 'opportunity', 'source_id' => '01jz8x0m6v1b4n7q2r5t8w9y3g', 'version_id' => '01jz8x0m6v1b4n7q2r5t8w9y3b', 'preview_at' => 1799053200,
            'target' => 'opportunity:01jz8x0m6v1b4n7q2r5t8w9y3g', 'owner_id' => '01jz8x0m6v1b4n7q2r5t8w9y3d', 'approval' => self::APPROVAL,
        ],
        'url' => self::URL,
    ];

    public function __construct(private SequencesQuery $query, private HandleSequence $handler, private SequenceLinks $links) {}

    /** @return array<string, mixed> */
    #[Endpoint('Preview enrollments', 'Nothing starts. Each result carries a disposition (start, review or skip), its reasons, the planned dates and a `record` to send to the enroll endpoint unchanged. A sequence with steps that run without a person adds a reason until its version is activated in the app, the owner has allowed their mailbox there, the token holds email:send and the owner is the user of the token. It also adds a reason when the address opted out of sequence email or hard-bounced, and while reply detection has a known gap on the sending mailbox. A sequence with only reminders still starts for such an address and says so under `notices`. Needs `read`.')]
    #[BodyParam('records', 'object[]', 'Records to preview.', required: true)]
    #[BodyParam('records[].sequence_id', 'string', 'A published sequence.', required: true)]
    #[BodyParam('records[].source_type', 'string', 'company, people, opportunity, task or note.', required: true, example: 'opportunity')]
    #[BodyParam('records[].source_id', 'string', required: true)]
    #[BodyParam('records[].target', 'string', 'The record to follow, as type:id from the preview choices.', required: false)]
    #[BodyParam('records[].recipient_id', 'string', required: false)]
    #[BodyParam('records[].address', 'string', 'Leave it out to use the only address of the recipient. When the preview lists several under `addresses`, send one of them. Send an empty string for no address.', required: false)]
    #[BodyParam('records[].owner_id', 'string', 'A workspace member who can create tasks.', required: false)]
    #[BodyParam('records[].restart_after', 'string', 'The ended run a preview offered to restart, from its restart_after.', required: false)]
    #[BodyParam('records[].mailbox_id', 'string', 'The mailbox the emails of draft and automatic steps leave from. It belongs to the user of the token, who allowed it for this sequence in the app and then owns the run. The list email accounts tool of the MCP server returns the ids. Leave it out to send from the default mailbox of the owner.', required: false)]
    #[BodyParam('records[].starts_on', 'string', 'The day the first step is planned from, as YYYY-MM-DD in the timezone of the sequence. It moves to the next allowed weekday. Leave it out to start now.', required: false, example: '2027-01-11')]
    #[BodyParam('records[].overrides', 'object', 'Per step id: title, notes, gap or unit for this record only. A step that runs without a person takes none.', required: false)]
    #[Response(['data' => [self::PREVIEW]])]
    public function preview(Request $request): array
    {
        return $this->links->attach($this->user($request), SequenceOperation::PREVIEW, $this->query->read($this->user($request), SequenceOperation::PREVIEW, $request->all(), $this->connection($request)));
    }

    /** @return array<string, mixed> */
    #[Endpoint('Enroll records', 'Starts a run per record. Each result carries a disposition: started, pending (an overlap waits for its owner), existing (already enrolled), review (preview again) or skip (the record cannot be enrolled). Only started and pending mean a run exists, and the other three carry no `error`. A run with steps that run without a person stays tied to the token that started it, and its owner must be the user of that token. Needs `read` and `create`.')]
    #[BodyParam('records', 'object[]', 'Each `record` from the latest preview, unchanged, plus request_id.', required: true)]
    #[BodyParam('records[].request_id', 'string', 'An idempotency key. A repeat with the same id changes nothing and returns the run as it is now. Use a new id for every new attempt, including after review.', required: true, example: 'enroll-0001')]
    #[BodyParam('records[].sequence_id', 'string', 'From the preview.', required: true, example: '01jz8x0m6v1b4n7q2r5t8w9y3a')]
    #[BodyParam('records[].source_type', 'string', 'From the preview.', required: true, example: 'opportunity')]
    #[BodyParam('records[].source_id', 'string', 'From the preview.', required: true, example: '01jz8x0m6v1b4n7q2r5t8w9y3g')]
    #[BodyParam('records[].version_id', 'string', 'The published version the preview was made for.', required: true, example: '01jz8x0m6v1b4n7q2r5t8w9y3b')]
    #[BodyParam('records[].preview_at', 'integer', 'The preview time in Unix seconds, as the preview returned it.', required: true, example: 1799053200)]
    #[BodyParam('records[].approval', 'string', 'The digest of what the preview showed. A record that changed since then answers review.', required: true, example: self::APPROVAL)]
    #[BodyParam('records[].target', 'string', 'The record to follow, when the preview returned one.', required: false, example: 'opportunity:01jz8x0m6v1b4n7q2r5t8w9y3g')]
    #[BodyParam('records[].recipient_id', 'string', 'The recipient, when the preview returned one.', required: false)]
    #[BodyParam('records[].address', 'string', 'The email address, when the preview returned one.', required: false)]
    #[BodyParam('records[].owner_id', 'string', 'The owner of the run, when the preview returned one.', required: false)]
    #[BodyParam('records[].restart_after', 'string', 'The ended run to restart, when the preview returned one.', required: false)]
    #[BodyParam('records[].mailbox_id', 'string', 'The mailbox sent to the preview, unchanged.', required: false)]
    #[BodyParam('records[].starts_on', 'string', 'The start day sent to the preview, unchanged.', required: false, example: '2027-01-11')]
    #[BodyParam('records[].overrides', 'object', 'The overrides sent to the preview, unchanged.', required: false)]
    #[Response(['data' => [[...self::RUN, 'state' => 'waiting', 'revision' => 1, 'outcomes' => [], 'disposition' => 'started', 'reason' => 'started']]])]
    public function store(Request $request): array
    {
        return $this->write($request, SequenceOperation::ENROLL);
    }

    /** @return array<string, mixed> */
    #[Endpoint('List runs', 'One run per enrolled record, with its current step, the outcomes that step accepts and the revision an update needs. `delivery` carries the state of the email of a step that runs without a person (review, queued, sending, sent, failed, uncertain or cancelled) with its sender, recipient and error. A run in state approval_needed waits for its sender to edit or approve the email in the app. The outcome skipped sends nothing and goes on with the next step, and a required step does not take it. A run in state queued moves on when the email is recorded as sent. A run in state match_needed is paused because an email or a meeting may belong to it, and `match` carries the kind and why it is uncertain. The update contacted says it did and ends the run, resumed says it did not, and without an answer the run ends after 14 days. `resumes_at` is set while a run is paused because the recipient sent an automatic reply with a return date: the run goes on by itself at that time, and nobody has to resume it. A run in state automation_held carries `automation_hold`: why a step that runs without a person was not allowed to run, and how to recover. When an update step met a value that changed after the run started, the reason is change_conflict and `change` lists each field with its value at enrollment, now and proposed. Only the enrollment owner confirms it, in the app. The outcome skipped keeps the value as it is now. `suppressed` is true when the address of the run opted out of sequence email or hard-bounced, and `wait` is set while a step waits for the mailbox to sync, which clears by itself. Needs `read`.')]
    #[QueryParam('sequence_id', 'string', required: false)]
    #[QueryParam('enrollment_id', 'string', 'One run.', required: false)]
    #[QueryParam('target_id', 'string', 'A company, person or opportunity. It finds the runs that follow this record, and the runs that write to this person.', required: false)]
    #[QueryParam('status', 'string', 'waiting, review, paused, held, failed, active or finished.', required: false, example: 'waiting')]
    #[QueryParam('outcome', 'string', 'Runs that hold a recorded event (emails_sent, replies, contacts_made, meetings, opt_outs, bounces) or that ended for a reason (completed, replied, meeting_booked, stage_reached, contacted, stopped, opted_out, bounced, dismissed).', required: false, example: 'replies')]
    #[QueryParam('owner', 'string', 'The workspace member who owns the run, or none for runs with no owner.', required: false)]
    #[QueryParam('from', 'string', 'Only runs that started on this day or later, as YYYY-MM-DD in your time zone.', required: false, example: '2027-01-01')]
    #[QueryParam('to', 'string', 'Only runs that started on this day or earlier, as YYYY-MM-DD in your time zone.', required: false, example: '2027-03-31')]
    #[QueryParam('due', 'string', 'today, overdue or upcoming, by your local day.', required: false, example: 'today')]
    #[QueryParam('page', 'integer', required: false, example: 1)]
    #[QueryParam('per_page', 'integer', 'Up to '.SequenceOperation::MAX_RECORDS.'.', required: false, example: 15)]
    #[Response(['data' => [self::RUN], 'total' => 1, 'from' => 1, 'page' => 1, 'has_more' => false])]
    public function index(Request $request): array
    {
        return $this->links->attach($this->user($request), SequenceOperation::RUNS, $this->query->read($this->user($request), SequenceOperation::RUNS, $request->query()));
    }

    /** @return array<string, mixed> */
    #[Endpoint('Update runs', 'Logs what happened on the current step, pauses, resumes, stops or reassigns the run, or records that the recipient opted out. contacted records that somebody reached the recipient on any channel, and ends the run from any step. No command approves or sends an email: sent records that the person sent the email themselves. paused, stopped and contacted cancel an email of the run that is still queued. Resuming a run with steps that run without a person needs email:send, is allowed only to the enrollment owner and ties the run to this token. reassigned is refused while the current step runs without a person. opted_out suppresses the address of the run for the whole workspace and leaves the run in its state. It is refused for a run without an address. Needs `read` and `update`.')]
    #[BodyParam('records', 'object[]', 'Updates to apply.', required: true)]
    #[BodyParam('records[].enrollment_id', 'string', required: true)]
    #[BodyParam('records[].step_id', 'string', 'The current step from the run listing.', required: true)]
    #[BodyParam('records[].revision', 'integer', 'The revision from the run listing.', required: true, example: 2)]
    #[BodyParam('records[].request_id', 'string', 'An idempotency key. A repeat with the same id changes nothing and returns the run as it is now. Use a new id for every new update.', required: true, example: 'log-0001')]
    #[BodyParam('records[].command', 'string', 'sent, completed, contacted, skipped, paused, resumed, stopped, reassigned or opted_out.', required: true, example: 'completed')]
    #[BodyParam('records[].at', 'string', 'ISO 8601 with seconds and offset. Required for sent, completed, contacted and resumed. Ignored when resumed continues a run in state match_needed, which goes back to where it was.', required: false, example: '2027-01-06T10:00:00+00:00')]
    #[BodyParam('records[].reason', 'string', 'Required for paused and stopped.', required: false)]
    #[BodyParam('records[].assignee_id', 'string', 'Required for reassigned.', required: false)]
    #[Response(['data' => [[...self::RUN, 'state' => 'paused', 'revision' => 3, 'outcomes' => []]]])]
    public function update(Request $request): array
    {
        return $this->write($request, SequenceOperation::COMMAND);
    }

    /** @return array<string, mixed> */
    private function write(Request $request, string $operation): array
    {
        return $this->links->attach($this->user($request), $operation, $this->handler->execute($this->user($request), $operation, $request->all(), $this->connection($request)));
    }

    private function connection(Request $request): AgentConnection
    {
        return AgentConnection::fromToken($this->user($request)->currentAccessToken());
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
