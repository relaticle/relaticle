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
use Knuckles\Scribe\Attributes\UrlParam;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\SequenceLinks;
use Relaticle\Sequences\Queries\SequencesQuery;

#[Group('Sequences', 'Manage follow-up sequences. A step is a manual reminder that becomes a task for a person, unless an email step is set to run without a person. Such a step sends from the mailbox chosen at enrollment: after its owner approves the email in the app (mode draft), or with no further click (mode automatic). It stays held until an owner or admin activates the version in the app. A write takes up to '.SequenceOperation::MAX_RECORDS.' records and answers 200 with one result per record, in the order sent. A record that was refused carries `error`, so read every result.')]
final readonly class SequenceController
{
    private const string URL = 'https://example.com/app/acme/sequences/01jz8x0m6v1b4n7q2r5t8w9y3a';

    private const array SEQUENCE = [
        'id' => '01jz8x0m6v1b4n7q2r5t8w9y3a', 'name' => 'Renewal follow-up', 'description' => null, 'status' => 'on', 'author_id' => '01jz8x0m6v1b4n7q2r5t8w9y3d', 'revision' => 3, 'accept_starts' => true,
        'version_id' => '01jz8x0m6v1b4n7q2r5t8w9y3b', 'version' => 1, 'unpublished_changes' => false, 'automation' => 'tasks', 'automation_note' => null, 'url' => self::URL,
    ];

    private const array DEFINITION = [
        'steps' => [[
            'id' => '01JZ8X0M6V1B4N7Q2R5T8W9Y3C', 'kind' => 'task', 'title' => 'Call about the renewal', 'gap' => 2, 'unit' => 'calendar', 'mode' => 'reminder', 'policy' => 'expire',
            'assignee_id' => null, 'notes' => '', 'subject' => '', 'body' => '', 'variables' => [], 'entity' => null, 'changes' => [], 'attachments' => [], 'prompts' => [],
        ]],
        'days' => [1, 2, 3, 4, 5], 'starts_at' => '09:00', 'ends_at' => '17:00', 'timezone' => 'Europe/Berlin', 'exit_on_meeting' => false, 'exit_stages' => [], 'trigger' => null,
        'one_conversation' => true, 'signature' => true, 'unsubscribe' => 'default',
    ];

    private const array REPORT = [
        'sequence_id' => self::SEQUENCE['id'], 'name' => self::SEQUENCE['name'], 'filters' => ['status' => null, 'outcome' => null, 'owner' => null, 'from' => null, 'to' => null], 'runs' => 8, 'opened' => 8, 'proposals' => 0, 'deleted' => 0,
        'reply_rate' => ['count' => 2, 'of' => 7], 'contact_rate' => ['count' => 3, 'of' => 8],
        'steps' => [['id' => '01jz8x0m6v1b4n7q2r5t8w9y3b', 'title' => 'Send the renewal offer', 'kind' => 'email', 'removed' => false, 'people' => 8, 'emails_sent' => 7, 'reply_rate' => ['count' => 2, 'of' => 7]]],
        'weeks' => [['week' => '2027-01-04', 'started' => 8, 'replied' => 2]],
        'statuses' => [['key' => 'waiting', 'label' => 'Scheduled', 'runs' => 5, 'criteria' => ['sequence_id' => self::SEQUENCE['id'], 'status' => 'waiting'], 'url' => self::URL.'?tab=recipients&status=waiting']],
        'events' => [['key' => 'replies', 'label' => 'Replies', 'events' => 3, 'runs' => 2, 'criteria' => ['sequence_id' => self::SEQUENCE['id'], 'outcome' => 'replies'], 'url' => self::URL.'?tab=recipients&outcome=replies']],
        'exits' => [['key' => 'replied', 'label' => 'Replied', 'runs' => 2, 'criteria' => ['sequence_id' => self::SEQUENCE['id'], 'outcome' => 'replied'], 'url' => self::URL.'?tab=recipients&outcome=replied']],
        'owners' => [['id' => '01jz8x0m6v1b4n7q2r5t8w9y3d', 'name' => 'Dana Whitfield', 'runs' => 8, 'reply_rate' => ['count' => 2, 'of' => 7], 'contact_rate' => ['count' => 3, 'of' => 8], 'criteria' => ['sequence_id' => self::SEQUENCE['id'], 'owner' => '01jz8x0m6v1b4n7q2r5t8w9y3d'], 'url' => self::URL.'?tab=recipients&owner=01jz8x0m6v1b4n7q2r5t8w9y3d']],
        'url' => self::URL.'?tab=recipients',
    ];

    public function __construct(private SequencesQuery $query, private HandleSequence $handler, private SequenceLinks $links) {}

    /** @return array<string, mixed> */
    #[Endpoint('List sequences', 'Returns each sequence you have access to with its status, its revision, its published version, whether it accepts new enrollments, how many people are in progress and when something last happened in it. Archived sequences are left out unless you ask for that status. Needs `read`.')]
    #[QueryParam('search', 'string', 'Part of the sequence name.', required: false, example: 'renewal')]
    #[QueryParam('status', 'string', 'draft was never published, on accepts new enrollments, and off is published and does not. Without it, every sequence that is not archived is listed.', required: false, example: 'on', enum: SequenceOperation::STATUSES)]
    #[QueryParam('author_id', 'string', 'The ULID of the workspace member who created the sequence.', required: false)]
    #[QueryParam('favorite', 'boolean', 'Send 1 for only your favorites, or 0 for only the others.', required: false)]
    #[QueryParam('sort', 'string', 'Defaults to created_at. in_progress sorts by the number of people in progress.', required: false, example: 'in_progress', enum: SequenceOperation::SORTS)]
    #[QueryParam('direction', 'string', 'Defaults to asc.', required: false, example: 'desc', enum: ['asc', 'desc'])]
    #[QueryParam('page', 'integer', required: false, example: 1)]
    #[QueryParam('per_page', 'integer', 'Up to '.SequenceOperation::MAX_RECORDS.'.', required: false, example: 15)]
    #[Response(['data' => [[...self::SEQUENCE, 'in_progress' => 8, 'last_activity_at' => '2027-01-04T08:00:00+00:00']], 'total' => 1, 'from' => 1, 'page' => 1, 'has_more' => false])]
    public function index(Request $request): array
    {
        return $this->links->attach($this->user($request), SequenceOperation::LIST, $this->query->read($this->user($request), SequenceOperation::LIST, $request->query()));
    }

    /** @return array<string, mixed> */
    #[Endpoint('Get a sequence', 'Returns the draft and the published version. Read it before an edit: a save removes every step you leave out and needs the current revision. `automation` is tasks when every step is a manual reminder. Otherwise only active means the published version may run its steps without a person, earlier means an earlier version is still activated for records in progress, and `review_url` opens the review in the app. Needs `read`.')]
    #[UrlParam('id', 'string', 'The sequence ULID.', example: '01jz8x0m6v1b4n7q2r5t8w9y3a')]
    #[Response(['data' => [
        ...self::SEQUENCE, 'draft' => self::DEFINITION, 'published' => self::DEFINITION,
        'entry' => ['state' => 'none', 'note' => 'This sequence has no entry trigger. Records enter only when they are enrolled.', 'since' => null, 'starts_as' => null, 'open_proposals' => 0, 'proposals' => []],
        'variables' => [['path' => 'recipient.first_name', 'label' => 'First name', 'scope' => 'recipient', 'protected' => false, 'detail' => null, 'fallback' => true]],
        'exit_stage_options' => [['id' => '01jz8x0m6v1b4n7q2r5t8w9y3e', 'name' => 'Closed Won']],
    ]])]
    public function show(Request $request, string $id): array
    {
        $result = $this->links->attach($this->user($request), SequenceOperation::GET, $this->query->read($this->user($request), SequenceOperation::GET, ['sequence_id' => $id]));

        return ['data' => $result['data'][0]];
    }

    /** @return array<string, mixed> */
    #[Endpoint('Get the report of a sequence', 'Counts over the runs you may see, for the whole life of the sequence unless `from` or `to` is set. `statuses` counts each run once by where it stands now: waiting, review, paused, held, failed, active or finished. `runs` is their sum under any filter: the runs the outcome and owner filters leave, whatever the status filter. `opened` is the number of runs all filters open, equal to `runs` when no status is chosen. `events` counts recorded events by their own identity and says how many runs hold one: emails_sent (a real send or one a person logged), replies, contacts_made (a person logged that they reached the recipient), meetings, opt_outs (logged by a member, confirmed by the recipient on the unsubscribe link, or added in settings) and bounces. `exits` splits the finished runs by why they ended. completed means the run went through its last step, whatever the outcomes. contacted means a person ended the run because they reached the recipient. opted_out and bounced count a stopped run only when that event was recorded before the stop. An exit is not a success. `owners` lists each owner with the runs the status and outcome filters leave, and runs with no owner under the id none. Each total carries `criteria`: send them to the run listing to get exactly the runs behind it. `proposals` counts open proposals, which are not runs. `reply_rate` and `contact_rate` count people, each as `count` of `of`, and a person with several runs counts once: the people who replied of the people who got an email, and the people whose run ended as contacted, replied or meeting_booked of the people who started. A run without a person counts as itself. `reply_rate` is null while no mailbox is connected, because nothing can find a reply then. `steps` gives for each step the people who got there, the emails sent and its reply rate. A reply belongs to the last email sent before it. `weeks` gives the people who started in each week, named by its Monday, and how many of them replied, whenever that was. `deleted` counts the runs whose record or person was deleted. No other number holds them and no listing shows them. Needs `read`.')]
    #[UrlParam('id', 'string', 'The sequence ULID.', example: '01jz8x0m6v1b4n7q2r5t8w9y3a')]
    #[QueryParam('status', 'string', 'Narrow the event and exit totals to runs in this status: waiting, review, paused, held, failed, active or finished.', required: false, example: 'finished')]
    #[QueryParam('outcome', 'string', 'Narrow the status totals to runs with this recorded event or exit reason.', required: false, example: 'replies')]
    #[QueryParam('owner', 'string', 'Narrow every total to the runs of one workspace member, or none for runs with no owner.', required: false)]
    #[QueryParam('from', 'string', 'Only runs that started on this day or later, as YYYY-MM-DD in your time zone.', required: false, example: '2027-01-01')]
    #[QueryParam('to', 'string', 'Only runs that started on this day or earlier, as YYYY-MM-DD in your time zone.', required: false, example: '2027-03-31')]
    #[Response(['data' => self::REPORT])]
    public function report(Request $request, string $id): array
    {
        $user = $this->user($request);
        $result = $this->links->attach($user, SequenceOperation::REPORT, $this->query->read($user, SequenceOperation::REPORT, [...$request->query(), 'sequence_id' => $id]));

        return ['data' => $result['data'][0]];
    }

    /** @return array<string, mixed> */
    #[Endpoint('Save drafts', 'Pass revision 0 for a new sequence. To edit, pass sequence_id, its current revision and the full step list in order. A field left out of a kept step stays as it is, and a step left out is removed. A draft changes nothing for enrolled records until it is published. Needs `read`, `create` and `update`.')]
    #[BodyParam('records', 'object[]', 'Drafts to save.', required: true)]
    #[BodyParam('records[].name', 'string', required: true, example: 'Renewal follow-up')]
    #[BodyParam('records[].description', 'string', 'What the sequence is for. Null clears it.', required: false, example: 'Follow up before a contract renews', nullable: true)]
    #[BodyParam('records[].revision', 'integer', 'Use 0 for a new sequence.', required: true, example: 0)]
    #[BodyParam('records[].sequence_id', 'string', 'Omit for a new sequence.', required: false)]
    #[BodyParam('records[].steps', 'object[]', 'Ordered steps. Each has kind (email, task, note or update), title, gap in days, and optional id, notes, unit, policy and assignee_id. A call is a task whose title says so. policy decides what happens to an email or task step nobody marked as done: expire (the default) closes it when the next step is due, ask waits for an outcome, and required waits and cannot be skipped. A note step carries body and adds a note to the record of the run. An update step carries entity (company, people or opportunity) and changes (name, and custom_attributes keyed by code where null clears a value). Both run without a person and never overwrite a value changed after the run started. An email step may also carry subject and body, with variables written as {{path}} or {{path|fallback}}. Keep the id of each step you keep. An email step may set mode to draft or automatic to run without a person. That needs a body before publishing, and a subject unless the emails of the sequence are one conversation and an earlier email step has one. An owner or admin must then activate the version in the app, at the `review_url` of the result. An email step can also hold texts that AI writes for each person when the step is due. prompts lists them, each with id (a new ULID), instruction and length (sentence or paragraph), and the body holds each as {{ai.<id>}}. A person has to read such a text, so a step with mode automatic cannot be published with one.', required: false)]
    #[BodyParam('records[].days', 'integer[]', 'Weekdays reminders may fall on. Monday is 1.', required: false)]
    #[BodyParam('records[].starts_at', 'string', 'Start of the working hours, as HH:mm.', required: false, example: '09:00')]
    #[BodyParam('records[].ends_at', 'string', 'End of the working hours, as HH:mm.', required: false, example: '17:00')]
    #[BodyParam('records[].timezone', 'string', required: false, example: 'Europe/Berlin')]
    #[BodyParam('records[].exit_on_meeting', 'boolean', 'End a run when a new meeting with its recipient is confirmed on the calendar of the run owner. Needs a connected calendar.', required: false, example: false)]
    #[BodyParam('records[].exit_stages', 'string[]', 'Opportunity stage option ids. A run that follows an opportunity ends when the opportunity moves to one of them. A sequence read lists the choices under exit_stage_options.', required: false)]
    #[BodyParam('records[].one_conversation', 'boolean', 'Each email answers the one before it, under "Re:" and the first subject. Defaults to true. With false, every email needs its own subject.', required: false, example: true)]
    #[BodyParam('records[].signature', 'boolean', 'Adds the default signature of the sending mailbox to the emails that run without a person. Defaults to true.', required: false, example: true)]
    #[BodyParam('records[].unsubscribe', 'string', 'The wording of the unsubscribe link under the emails that run without a person. default is "Unsubscribe from these emails", short is "Unsubscribe", polite is "If you’d rather not hear from me, unsubscribe here", and person is "Not the right person? Unsubscribe".', required: false, example: 'default', enum: Definition::UNSUBSCRIBE)]
    #[BodyParam('records[].trigger', 'object', 'The entry trigger, or null for none. It carries entity (company, people or opportunity) and event (created or changed). A changed trigger also needs field, the code of a single-choice custom attribute, and value, the id of one of its options. Optional are filter (a filter tree as the list endpoints take it), imports and mailbox (count changes made by an import or by the mailbox sync, both false by default). Saving a trigger turns nothing on: an owner or admin does that in the app.', required: false, example: ['entity' => 'opportunity', 'event' => 'created'], nullable: true)]
    #[Response(['data' => [[...self::SEQUENCE, 'status' => 'draft', 'revision' => 1, 'accept_starts' => false, 'version_id' => null, 'version' => null, 'unpublished_changes' => true, 'draft' => self::DEFINITION, 'published' => null]]])]
    public function store(Request $request): array
    {
        return $this->write($request, SequenceOperation::SAVE);
    }

    /** @return array<string, mixed> */
    #[Endpoint('Publish sequences', 'Publishes the saved draft as a new version and sets whether records can be enrolled. Runs already started keep the version they began with. To change accept_starts alone and leave draft edits unpublished, send publish false. Publishing activates nothing: steps that run without a person stay held until an owner or admin activates the version in the app. Needs `read` and `update`.')]
    #[BodyParam('records', 'object[]', 'Sequences to publish.', required: true)]
    #[BodyParam('records[].sequence_id', 'string', required: true)]
    #[BodyParam('records[].revision', 'integer', 'The revision the last save or read returned.', required: true, example: 1)]
    #[BodyParam('records[].accept_starts', 'boolean', 'True lets records be enrolled. False stops new enrollments. Required when publish is false.', required: false, example: true)]
    #[BodyParam('records[].publish', 'boolean', 'Defaults to true. False changes accept_starts only.', required: false, example: true)]
    #[Response(['data' => [self::SEQUENCE]])]
    public function publish(Request $request): array
    {
        return $this->write($request, SequenceOperation::PUBLISH);
    }

    /** @return array<string, mixed> */
    #[Endpoint('Manage sequences', 'Duplicates, archives, restores or deletes sequences. duplicated makes a new draft with the same steps, settings and description. The copy is off and holds no people, no approval and no mailbox permission. archived turns the sequence off and hides it from the list, and the people in it go on unless you send stop_runs. restored brings it back, still off. deleted removes a sequence that was never published and answers with its id, its name and the status deleted. Sharing a sequence is done only in the app. Needs `read`, `create`, `update` and `delete`.')]
    #[BodyParam('records', 'object[]', 'Sequences to change.', required: true)]
    #[BodyParam('records[].sequence_id', 'string', required: true)]
    #[BodyParam('records[].revision', 'integer', 'The revision the last save or read returned.', required: true, example: 3)]
    #[BodyParam('records[].request_id', 'string', 'An idempotency key. A repeated duplicated with the same key returns the same copy.', required: true, example: 'copy-renewal-1')]
    #[BodyParam('records[].command', 'string', required: true, example: 'archived', enum: SequenceOperation::MANAGES)]
    #[BodyParam('records[].stop_runs', 'boolean', 'For archived only: also stops everyone in the sequence, in the background. Defaults to false.', required: false, example: false)]
    #[Response(['data' => [[...self::SEQUENCE, 'status' => 'archived', 'revision' => 4, 'accept_starts' => false]]])]
    public function manage(Request $request): array
    {
        return $this->write($request, SequenceOperation::MANAGE);
    }

    /** @return array<string, mixed> */
    private function write(Request $request, string $operation): array
    {
        return $this->links->attach($this->user($request), $operation, $this->handler->execute($this->user($request), $operation, $request->all()));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
