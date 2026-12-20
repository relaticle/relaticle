<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\SequenceLinks;
use Relaticle\Sequences\Queries\SequencesQuery;

#[Group('Sequences')]
final readonly class EnrollmentController
{
    public function __construct(private SequencesQuery $query, private HandleSequence $handler, private SequenceLinks $links) {}

    /** @return array<string, mixed> */
    #[Endpoint('Preview enrollments', 'Nothing starts. Each result carries a disposition (start, review or skip), its reasons, the planned dates and a `record` to send to the enroll endpoint unchanged. A sequence with steps that run without a person adds a reason until its version is activated in the app, the owner has allowed their mailbox there, the token holds email:send and the owner is the user of the token. It also adds a reason when the address opted out of sequence email or hard-bounced, and while reply detection has a known gap on the mailbox of the owner. A sequence with only reminders still starts for such an address and says so under `notices`.')]
    #[BodyParam('records', 'object[]', 'Records to preview.', required: true)]
    #[BodyParam('records[].sequence_id', 'string', 'A published sequence.', required: true)]
    #[BodyParam('records[].source_type', 'string', 'company, people, opportunity, task or note.', required: true, example: 'opportunity')]
    #[BodyParam('records[].source_id', 'string', required: true)]
    #[BodyParam('records[].target', 'string', 'The record to follow, as type:id from the preview choices.', required: false)]
    #[BodyParam('records[].recipient_id', 'string', required: false)]
    #[BodyParam('records[].address', 'string', required: false)]
    #[BodyParam('records[].owner_id', 'string', 'A workspace member who can create tasks.', required: false)]
    #[BodyParam('records[].restart_after', 'string', 'The ended run a preview offered to restart, from its restart_after.', required: false)]
    #[BodyParam('records[].overrides', 'object', 'Per step id: title, notes, gap or unit for this record only. A step that runs without a person takes none.', required: false)]
    public function preview(Request $request): array
    {
        return $this->links->attach($this->user($request), SequenceOperation::PREVIEW, $this->query->read($this->user($request), SequenceOperation::PREVIEW, $request->all(), $this->connection($request)));
    }

    /** @return array<string, mixed> */
    #[Endpoint('Enroll records', 'Starts a run per record. Each result carries a disposition: started, pending (an overlap waits for its owner), existing (already enrolled), review (preview again) or skip (the record cannot be enrolled). Only started and pending mean a run exists, and the other three carry no `error`. A run with steps that run without a person stays tied to the token that started it, and its owner must be the user of that token.')]
    #[BodyParam('records', 'object[]', 'Each `record` from the latest preview, unchanged, plus request_id.', required: true)]
    #[BodyParam('records[].request_id', 'string', 'An idempotency key. A repeat with the same id changes nothing and returns the run as it is now. Use a new id for every new attempt, including after review.', required: true, example: 'enroll-0001')]
    public function store(Request $request): array
    {
        return $this->write($request, SequenceOperation::ENROLL);
    }

    /** @return array<string, mixed> */
    #[Endpoint('List runs', 'One run per enrolled record, with its current step, the outcomes that step accepts and the revision an update needs. `delivery` carries the state of the email of a step that runs without a person (review, queued, sending, sent, failed, uncertain or cancelled) with its sender, recipient and error. A run in state approval_needed waits for its sender to approve the email in the app, and a run in state queued moves on when the email is recorded as sent. A run in state automation_held carries `automation_hold`: why a step that runs without a person was not allowed to run, and how to recover. When an update step met a value that changed after the run started, the reason is change_conflict and `change` lists each field with its value at enrollment, now and proposed. Only the enrollment owner confirms it, in the app. The outcome skipped keeps the value as it is now. `suppressed` is true when the address of the run opted out of sequence email or hard-bounced, and `wait` is set while a step waits for the mailbox to sync, which clears by itself.')]
    #[QueryParam('sequence_id', 'string', required: false)]
    #[QueryParam('enrollment_id', 'string', 'One run.', required: false)]
    #[QueryParam('target_id', 'string', 'The followed company, person or opportunity.', required: false)]
    #[QueryParam('status', 'string', 'waiting, review, paused, held, failed, active or finished.', required: false, example: 'waiting')]
    #[QueryParam('outcome', 'string', 'Runs that hold a recorded event (emails_sent, replies, calls_reached, calls_not_reached, meetings, opt_outs, bounces) or that ended for a reason (completed, replied, meeting_booked, stage_reached, reached, stopped, opted_out, bounced, dismissed).', required: false, example: 'replies')]
    #[QueryParam('owner', 'string', 'The workspace member who owns the run, or none for runs with no owner.', required: false)]
    #[QueryParam('due', 'string', 'today, overdue or upcoming, by your local day.', required: false, example: 'today')]
    #[QueryParam('page', 'integer', required: false, example: 1)]
    #[QueryParam('per_page', 'integer', 'Up to '.SequenceOperation::MAX_RECORDS.'.', required: false, example: 15)]
    public function index(Request $request): array
    {
        return $this->links->attach($this->user($request), SequenceOperation::RUNS, $this->query->read($this->user($request), SequenceOperation::RUNS, $request->query()));
    }

    /** @return array<string, mixed> */
    #[Endpoint('Update runs', 'Logs what happened on the current step, pauses, resumes, stops or reassigns the run, or records that the recipient opted out. No command approves or sends an email: sent records that the person sent the email themselves. paused and stopped cancel an email of the run that is still queued. Resuming a run with steps that run without a person needs email:send, is allowed only to the enrollment owner and ties the run to this token. reassigned is refused while the current step runs without a person. opted_out suppresses the address of the run for the whole workspace and leaves the run in its state. It is refused for a run without an address.')]
    #[BodyParam('records', 'object[]', 'Updates to apply.', required: true)]
    #[BodyParam('records[].enrollment_id', 'string', required: true)]
    #[BodyParam('records[].step_id', 'string', 'The current step from the run listing.', required: true)]
    #[BodyParam('records[].revision', 'integer', 'The revision from the run listing.', required: true, example: 2)]
    #[BodyParam('records[].request_id', 'string', 'An idempotency key. A repeat with the same id changes nothing and returns the run as it is now. Use a new id for every new update.', required: true, example: 'log-0001')]
    #[BodyParam('records[].command', 'string', 'sent, reached, no_answer, completed, skipped, paused, resumed, stopped, reassigned or opted_out.', required: true, example: 'reached')]
    #[BodyParam('records[].at', 'string', 'ISO 8601 with seconds and offset. Required for sent, reached, no_answer, completed and resumed. Ignored when resumed continues a run in state match_needed, which goes back to where it was.', required: false, example: '2027-01-06T10:00:00+00:00')]
    #[BodyParam('records[].reason', 'string', 'Required for paused and stopped.', required: false)]
    #[BodyParam('records[].assignee_id', 'string', 'Required for reassigned.', required: false)]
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
