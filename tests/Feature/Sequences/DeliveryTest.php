<?php

declare(strict_types=1);

use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\Email\DeleteEmailDraftTool as AgentDeleteDraftTool;
use App\Mcp\Tools\Email\SendEmailDraftTool as AgentSendDraftTool;
use App\Mcp\Tools\Email\UpdateEmailDraftTool as AgentUpdateDraftTool;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Google\Service\Exception as GoogleServiceException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\Email\DeleteEmailDraftTool as AssistantDeleteDraftTool;
use Relaticle\Chat\Tools\Email\SendEmailDraftTool as AssistantSendDraftTool;
use Relaticle\Chat\Tools\Email\UpdateEmailDraftTool as AssistantUpdateDraftTool;
use Relaticle\Chat\Tools\Sequences\ListSequenceRunsTool;
use Relaticle\Chat\Tools\Sequences\UpdateSequenceRunTool;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Actions\SendAgentEmailDraft;
use Relaticle\EmailIntegration\Actions\SendAssistantEmailDraft;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Livewire\DraftsTable;
use Relaticle\EmailIntegration\Livewire\EmailComposer;
use Relaticle\EmailIntegration\Livewire\OutboxTable;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\EmailSendingService;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\Sequences\Actions\ApproveMessage;
use Relaticle\Sequences\Actions\CancelRunMail;
use Relaticle\Sequences\Actions\DeliverStep;
use Relaticle\Sequences\Actions\HandOffMessage;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\QueueMessage;
use Relaticle\Sequences\Actions\RecordDelivery;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\SettleMessage;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Delivery\SequenceMail;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSuppression;

mutates(DeliverStep::class, QueueMessage::class, ApproveMessage::class, RecordDelivery::class, HandOffMessage::class, CancelRunMail::class, SettleMessage::class, SequenceMail::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->as = function (User $user): User {
        auth()->forgetGuards();
        $this->actingAs($user);
        Filament::setTenant($this->workspace);

        return $user;
    };
    ($this->as)($this->owner);
    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'email_address' => 'olivia@acme.test',
        'sync_cursor' => 'cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(),
    ])->refresh());
    $this->covered = fn () => $this->account->update(['last_synced_at' => now(), 'inbound_covered_at' => now()]);
    $this->email = (string) Str::ulid();
    $this->call = (string) Str::ulid();
    $this->steps = fn (string $mode = 'automatic', array $email = []): array => [
        ['id' => $this->email, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => $mode, 'subject' => 'Your renewal offer', 'body' => '<p>Hello, the offer is attached.</p>', 'gap' => 0, ...$email],
        ['id' => $this->call, 'kind' => 'call', 'title' => 'Call about the offer', 'gap' => 2, 'unit' => 'business'],
    ];
    $this->editor = fn (): Testable => livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id]);
    $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
    $this->renewal = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $this->person->id]);
    $this->ready = function (string $mode = 'automatic', array $email = [], array $values = []): Enrollment {
        $this->renewal->update(['custom_attributes' => $values]);
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => ($this->steps)($mode, $email)], 0);
        resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
        $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
        $editor = ($this->editor)();
        $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
        ($this->editor)()->call('consent', $this->account->id)->assertHasNoErrors();
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'])
            ->call('recipient', $this->renewal->id, $this->person->id)->set("rows.{$this->renewal->id}.address", 'lee@northwind.test')
            ->call('start')->assertHasNoErrors();

        return Enrollment::query()->where('target_id', $this->renewal->id)->sole();
    };
    $this->due = fn () => $this->artisan('sequences:run-due')->assertSuccessful();
    $this->outbox = fn () => $this->artisan('email:dispatch-outbox')->assertSuccessful();
    $this->recipients = fn (Enrollment $row): Testable => livewire(Recipients::class, ['sequenceId' => $row->sequence_id, 'enrollment' => $row->id]);
    $this->run = function (Enrollment $row): array {
        ($this->as)($this->owner);

        return ($this->recipients)($row)->viewData('progress') + [
            'row' => DB::table('sequence_runs')->where('id', $row->run_id)->first(),
            'progress' => Enrollment::query()->with('run')->findOrFail($row->id)->progressState(),
        ];
    };
    $this->retry = fn (Enrollment $row): Testable => ($this->recipients)($row)
        ->call('retry', $row->id, DB::table('sequence_runs')->where('id', $row->run_id)->value('step_id'), DB::table('sequence_runs')->where('id', $row->run_id)->value('expected_event'));
    $this->list = function (Enrollment $row, string $surface): array {
        if ($surface === 'assistant') {
            return json_decode(resolve(ListSequenceRunsTool::class)->handle(new Request(['enrollment_id' => $row->id])), true, flags: JSON_THROW_ON_ERROR)['data'][0];
        }
        $this->withToken($this->owner->createToken('Desk agent', ['read'])->plainTextToken);
        auth()->forgetGuards();

        return $surface === 'rest'
            ? $this->getJson('/api/v1/sequences/runs?enrollment_id='.$row->id)->assertOk()->json('data.0')
            : $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => 'list-sequence-runs-tool', 'arguments' => ['enrollment_id' => $row->id]],
            ])->assertOk()->assertJsonMissingPath('error')->json('result.structuredContent.data.0');
    };
    $this->message = fn (Enrollment $row): ?array => ($this->run)($row)['message'];
    $this->approve = function (Enrollment $row, ?string $revision = null): Testable {
        $message = ($this->message)($row);

        return ($this->recipients)($row)->call('approve', $row->id, $message['id'], $revision ?? $message['revision']);
    };
    $this->mail = fn (): ?Email => Email::query()->where('workspace_id', $this->workspace->id)->where('creation_source', EmailCreationSource::SEQUENCE)->whereNot('status', EmailStatus::DRAFT)->first();
    $this->requests = [];
    $this->lookups = [];
    $this->provider = function (?Closure $send = null, ?Closure $find = null): void {
        $service = Mockery::mock(MailServiceInterface::class);
        $service->shouldReceive('sendMessage')->andReturnUsing(function (array $data) use ($send): array {
            $this->requests[] = $data;

            return $send instanceof Closure ? $send($data) : ['provider_message_id' => 'provider-'.count($this->requests), 'thread_id' => 'thread-offer', 'rfc_message_id' => $data['rfc_message_id']];
        });
        $service->shouldReceive('findSentMessage')->andReturnUsing(function (string $id) use ($find): ?array {
            $this->lookups[] = $id;

            return $find instanceof Closure ? $find($id) : null;
        });
        $factory = Mockery::mock(MailServiceFactoryInterface::class);
        $factory->shouldReceive('make')->andReturn($service);
        app()->instance(MailServiceFactoryInterface::class, $factory);
    };
    ($this->provider)();
    $this->claim = function (?Email $mail = null): Email {
        ($this->outbox)();

        return tap($mail?->refresh() ?? ($this->mail)(), fn (Email $email) => expect($email->status)->toBe(EmailStatus::SENDING));
    };
    $this->work = function (Email $email, bool $final = false): ?Throwable {
        $job = new SendEmailJob($email->id);
        try {
            $job->handle(resolve(EmailSendingService::class), resolve(LinkEmailAction::class));
        } catch (Throwable $error) {
            if ($final) {
                $job->failed($error);
            }

            return $error;
        }

        return null;
    };
    $this->controls = fn (Enrollment $row): Testable => livewire(StepControls::class, ['enrollmentId' => $row->id, 'progress' => true]);
    $this->stop = fn (Enrollment $row): Testable => ($this->controls)($row)->set('reason', 'Changed plans')->call('apply', 'stopped')->assertHasNoErrors();
    $this->state = function (Enrollment $row): array {
        $run = ($this->run)($row);

        return [$run['progress'], $run['automation'], $run['message']['state'] ?? null];
    };
    $this->uncertain = function (): array {
        Bus::fake([SendEmailJob::class]);
        ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
        $enrollment = ($this->ready)();
        ($this->due)();
        $mail = ($this->claim)();
        expect(($this->work)($mail))->toBeInstanceOf(RuntimeException::class)
            ->and(($this->work)($mail))->toBeNull();

        return [$enrollment, $mail];
    };
    $this->settle = fn (Enrollment $row, string $choice, ?string $at = null): Testable => ($this->recipients)($row)
        ->call('settle', $row->id, ($this->message)($row)['id'], $choice, $at);
    $this->planned = fn (Enrollment $row, string $stepId): string => Date::parse(DB::table('sequence_step_runs')->where('run_id', $row->run_id)->where('step_id', $stepId)->value('planned_at'), 'UTC')->toDateString();
    $this->events = fn (Enrollment $row, string $reason): int => DB::table('sequence_run_events')->where('run_id', $row->run_id)->where('reason', $reason)->count();
    $this->stored = fn (Enrollment $row): object => DB::table('sequence_messages')->where('run_id', $row->run_id)->sole();
    $this->moveSender = function (): ConnectedAccount {
        $this->account->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
        $second = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'email_address' => 'olivia.second@acme.test',
            'sync_cursor' => 'cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(),
        ])->refresh());
        $editor = ($this->editor)();
        $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
        ($this->editor)()->call('consent', $second->id)->assertHasNoErrors();

        return $second;
    };
    $this->refused = function (string $mode = 'automatic', array $email = [], array $values = [], int $status = 400): array {
        Bus::fake([SendEmailJob::class]);
        ($this->provider)(fn () => throw new GoogleServiceException('Refused by the provider', $status));
        $enrollment = ($this->ready)($mode, $email, $values);
        ($this->due)();
        if ($mode === 'draft') {
            ($this->approve)($enrollment)->assertHasNoErrors();
        }
        $mail = ($this->claim)();
        expect(($this->work)($mail, final: true))->toBeInstanceOf(GoogleServiceException::class)
            ->and(($this->state)($enrollment))->toBe(['automation_held', 'send_failed', 'failed']);
        ($this->provider)();

        return [$enrollment, $mail];
    };
    $this->handedOver = function (): array {
        Bus::fake([SendEmailJob::class]);
        ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
        $enrollment = ($this->ready)();
        ($this->due)();
        $mail = ($this->claim)();
        expect(($this->work)($mail))->toBeInstanceOf(RuntimeException::class)
            ->and([($this->stored)($enrollment)->state, $mail->refresh()->status])->toBe(['sending', EmailStatus::SENDING]);

        return [$enrollment, $mail];
    };
    $this->earlier = function (Enrollment $row): Closure {
        $thread = fn (EmailDirection $direction, string $id, ?string $automatic = null): Email => resolve(StoreEmailAction::class)->execute($this->account, new FetchedEmailData(
            providerMessageId: $id, rfcMessageId: "<$id@mail.test>", threadId: 'thread-earlier', inReplyTo: null, subject: 'Earlier note', snippet: 'Hello', sentAt: now(),
            direction: $direction, folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false, bodyText: 'Hello', bodyHtml: null,
            participants: [
                ['email_address' => $direction === EmailDirection::OUTBOUND ? 'olivia@acme.test' : 'lee@northwind.test', 'name' => null, 'role' => 'from'],
                ['email_address' => $direction === EmailDirection::OUTBOUND ? 'lee@northwind.test' : 'olivia@acme.test', 'name' => null, 'role' => 'to'],
            ], attachments: [], automatic: $automatic,
        ));
        $this->travel(-1)->minutes();
        $sent = $thread(EmailDirection::OUTBOUND, 'earlier-1');
        $this->travel(1)->minutes();
        ($this->recipients)($row)->call('link', $row->id, $sent->id)->assertHasNoErrors();

        return fn (?string $automatic = null): Email => $thread(EmailDirection::INBOUND, 'reply-1', $automatic);
    };
});

it('queues once and advances only on sent', function (): void {
    $enrollment = ($this->ready)('draft');

    ($this->due)();
    ($this->due)();

    $review = ($this->message)($enrollment);
    expect($review)->toMatchArray(['state' => 'review', 'sender' => 'olivia@acme.test', 'recipient' => 'lee@northwind.test', 'subject' => 'Your renewal offer'])
        ->and($review['body'])->toContain('Hello, the offer is attached.')->toContain('data-sequence-unsubscribe')
        ->and(($this->mail)())->toBeNull()
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->email);

    ($this->approve)($enrollment)->assertHasNoErrors();
    ($this->due)();
    ($this->approve)($enrollment);
    ($this->due)();

    $queued = ($this->mail)();
    expect(DB::table('sequence_messages')->count())->toBe(1)
        ->and(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(1)
        ->and($queued->status)->toBe(EmailStatus::QUEUED)
        ->and(($this->message)($enrollment)['state'])->toBe('queued')
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->email)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0)
        ->and($this->requests)->toBe([]);

    $this->travelTo('2027-01-06 10:00:00');
    ($this->covered)();
    ($this->outbox)();
    ($this->outbox)();
    ($this->due)();

    $callDate = ($this->planned)($enrollment, $this->call);
    $run = ($this->run)($enrollment);
    expect($callDate)->toBe('2027-01-08')
        ->and($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['to'])->toBe([['email' => 'lee@northwind.test', 'name' => null]])
        ->and($queued->refresh()->status)->toBe(EmailStatus::SENT)
        ->and($queued->sent_at->toDateTimeString())->toBe('2027-01-06 10:00:00')
        ->and($run['row']->step_id)->toBe($this->call)
        ->and($run['message'])->toBeNull()
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1)
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'message_sent')->value('occurred_at'))->toBe('2027-01-06 10:00:00')
        ->and(DB::table('sequence_run_messages')->where('run_id', $enrollment->run_id)->where('email_id', $queued->id)->count())->toBe(1);
});

it('makes zero provider calls for a message cancelled before handoff and pauses the run', function (): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $queued = ($this->mail)();
    expect($queued->status)->toBe(EmailStatus::QUEUED)
        ->and(($this->message)($enrollment)['state'])->toBe('queued');

    livewire(OutboxTable::class)->callAction(TestAction::make('cancel')->table($queued));
    ($this->outbox)();
    ($this->due)();

    $run = ($this->run)($enrollment);
    expect($this->requests)->toBe([])
        ->and($queued->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and([$run['row']->state, $run['row']->step_id])->toBe(['paused', $this->email])
        ->and($run['message']['state'])->toBe('cancelled')
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0);
});

it('makes zero provider calls when something changed between the claim and the worker', function (string $change, array $expected): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)('automatic', ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    ($this->due)();
    $claimed = ($this->claim)();

    match ($change) {
        'stop' => ($this->stop)($enrollment),
        'opt out' => ($this->controls)($enrollment)->call('apply', 'opted_out')->assertHasNoErrors(),
        'plan approval revoked' => ($this->editor)()->call('revokePlan', DB::table('sequence_plan_approvals')->value('id'))->assertHasNoErrors(),
        'mailbox consent revoked' => ($this->editor)()->call('revokeConsent', DB::table('sequence_mailbox_consents')->value('id'))->assertHasNoErrors(),
        'protected value changed' => $this->renewal->update(['custom_attributes' => ['amount' => 120]]),
        'chosen address removed' => $this->person->update(['custom_attributes' => ['emails' => ['other@northwind.test']]]),
        'reply detection lost' => $this->account->update(['inbound_gap_reason' => InboundCoverage::HISTORY_EXPIRED, 'inbound_gap_at' => now()]),
    };
    expect(($this->work)($claimed))->toBeNull();
    ($this->due)();

    expect($this->requests)->toBe([])
        ->and($this->lookups)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and(($this->state)($enrollment))->toBe([...$expected, 'cancelled'])
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->email)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0);
})->with([
    'stop' => ['stop', ['stopped', null]],
    'opt out' => ['opt out', ['automation_held', 'suppressed']],
    'plan approval revoked' => ['plan approval revoked', ['automation_held', 'plan_revoked']],
    'mailbox consent revoked' => ['mailbox consent revoked', ['automation_held', 'consent_revoked']],
    'protected value changed' => ['protected value changed', ['review_needed', null]],
    'chosen address removed' => ['chosen address removed', ['failed', null]],
    'reply detection lost' => ['reply detection lost', ['automation_held', 'sync_history_expired']],
]);

it('puts a claimed message back until the mailbox has synced, then sends it once', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $this->travel(30)->minutes();
    $claimed = ($this->claim)();

    expect(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::QUEUED)
        ->and($claimed->scheduled_for->toDateTimeString())->toBe('2027-01-04 09:31:00')
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued']);

    ($this->covered)();
    $this->travel(1)->minutes();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('moves a send that became due outside the sequence hours to the next window', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $this->travelTo('2027-01-08 18:30:00');
    ($this->covered)();
    $claimed = ($this->claim)();

    expect(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::QUEUED)
        ->and($claimed->scheduled_for->toDateTimeString())->toBe('2027-01-11 09:00:00')
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
});

it('sends once and holds the run when the provider may have accepted the message', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    ($this->due)();

    $run = ($this->run)($enrollment);
    expect($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toBe([$mail->rfc_message_id])
        ->and($mail->refresh()->status)->toBe(EmailStatus::FAILED)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain'])
        ->and($run['recovery'])->toBe('confirm_sent')
        ->and($run['row']->step_id)->toBe($this->email)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0)
        ->and(DB::table('sequence_tasks')->count())->toBe(0);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.uncertain'))
        ->assertSeeHtml('data-mark-sent')->assertSeeHtml('data-resend-message')->assertDontSeeHtml('data-retry-reminder');

    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $mail->id]]]);
    ($this->retry)($enrollment);
    ($this->due)();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toHaveCount(2)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain'])
        ->and(DB::table('sequence_messages')->count())->toBe(1)
        ->and(Email::query()->count())->toBe(1);
});

it('does not send again after an abandoned claim is reclaimed', function (): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->claim)();
    ($this->work)($mail);
    $this->travel(config('email-integration.outbox.reclaim_sending_after_minutes') + 1)->minutes();
    ($this->covered)();

    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toHaveCount(1)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
});

it('settles an uncertain message as sent when a later lookup finds it', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    $this->travelTo('2027-01-05 10:00:00');
    ($this->covered)();
    ($this->provider)(find: fn (): array => ['provider_message_id' => 'found-1', 'thread_id' => 'thread-offer', 'rfc_message_id' => $mail->rfc_message_id]);

    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $mail->id]]]);
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-07')
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1);
});

it('lets the owner mark an uncertain message as sent and plans the next step from that time', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    $this->travelTo('2027-01-06 15:00:00');
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $id = ($this->message)($enrollment)['id'];
    ($this->as)($teammate);
    ($this->recipients)($enrollment)->assertDontSeeHtml('data-mark-sent')->call('settle', $enrollment->id, $id, 'sent', '2027-01-05T11:30')->assertForbidden();
    ($this->as)($this->owner);
    ($this->settle)($enrollment, 'sent', '2027-01-07T11:30')->assertHasErrors('message');
    expect(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);

    ($this->settle)($enrollment, 'sent', '2027-01-05T11:30')->assertHasNoErrors();

    $run = ($this->run)($enrollment);
    expect($this->requests)->toHaveCount(1)
        ->and($run['row']->step_id)->toBe($this->call)
        ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-07')
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and($mail->sent_at->toDateTimeString())->toBe('2027-01-05 11:30:00')
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'marked_sent')->value('occurred_at'))->toBe('2027-01-05 11:30:00')
        ->and(DB::table('sequence_run_messages')->where('email_id', $mail->id)->count())->toBe(1);
    ($this->work)($mail);
    expect($this->requests)->toHaveCount(1);
});

it('sends an uncertain message again only on the owner’s word, after one more lookup and every check', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    ($this->provider)();

    ($this->settle)($enrollment, 'resend')->assertHasNoErrors();
    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'resend')->value('actor_id'))->toBe($this->owner->id);
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(2)
        ->and($this->lookups)->toHaveCount(2)
        ->and($this->requests[1]['rfc_message_id'])->toBe($this->requests[0]['rfc_message_id'])
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(Email::query()->count())->toBe(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('does not send again on purpose to an address that opted out in between', function (): void {
    [$enrollment] = ($this->uncertain)();
    ($this->provider)();
    ($this->settle)($enrollment, 'resend')->assertHasNoErrors();
    $claimed = ($this->claim)();
    ($this->controls)($enrollment)->call('apply', 'opted_out')->assertHasNoErrors();

    ($this->work)($claimed);

    expect($this->requests)->toHaveCount(1)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'suppressed', 'cancelled']);
});

it('stops an uncertain run without another provider call', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();

    ($this->stop)($enrollment);
    ($this->work)($mail);

    expect($this->requests)->toHaveCount(1)
        ->and(($this->run)($enrollment)['row']->state)->toBe('stopped')
        ->and($mail->refresh()->status)->toBe(EmailStatus::FAILED);
});

it('shows a definite refusal with its reason and retries the same message in the next window', function (): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw new GoogleServiceException('Invalid To header', 400));
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    $mail = ($this->claim)();
    expect(($this->work)($mail, final: true))->toBeInstanceOf(GoogleServiceException::class);

    $failed = ($this->run)($enrollment);
    expect(($this->state)($enrollment))->toBe(['automation_held', 'send_failed', 'failed'])
        ->and($failed['recovery'])->toBe('retry_send')
        ->and($failed['message']['error'])->toContain('Invalid To header')
        ->and($failed['row']->step_id)->toBe($this->email);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.send_failed'))->assertSee('Invalid To header');

    $this->travelTo('2027-01-09 10:00:00');
    ($this->covered)();
    ($this->provider)();
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(($this->message)($enrollment)['id'])->toBe($failed['message']['id'])
        ->and(Email::query()->count())->toBe(1)
        ->and($mail->refresh()->status)->toBe(EmailStatus::QUEUED)
        ->and($mail->scheduled_for->toDateTimeString())->toBe('2027-01-11 09:00:00');
    ($this->recipients)($enrollment)->assertDontSee(Str::before(__('sequences::progress.retry_at'), ':'));
    ($this->outbox)();
    expect($mail->refresh()->status)->toBe(EmailStatus::QUEUED);

    $this->travelTo('2027-01-11 09:00:00');
    ($this->covered)();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(2)
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-13');
});

it('cancels the queued email when the run exits and never claims to recall one', function (string $exit, array $expected): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $queued = ($this->mail)();
    if ($exit === 'reply') {
        $thread = fn (EmailDirection $direction, string $id): Email => resolve(StoreEmailAction::class)->execute($this->account, new FetchedEmailData(
            providerMessageId: $id, rfcMessageId: "<$id@mail.test>", threadId: 'thread-earlier', inReplyTo: null, subject: 'Earlier note', snippet: 'Hello', sentAt: now(),
            direction: $direction, folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false, bodyText: 'Hello', bodyHtml: null,
            participants: [
                ['email_address' => $direction === EmailDirection::OUTBOUND ? 'olivia@acme.test' : 'lee@northwind.test', 'name' => null, 'role' => 'from'],
                ['email_address' => $direction === EmailDirection::OUTBOUND ? 'lee@northwind.test' : 'olivia@acme.test', 'name' => null, 'role' => 'to'],
            ], attachments: [],
        ));
        $this->travel(-1)->minutes();
        $sent = $thread(EmailDirection::OUTBOUND, 'earlier-1');
        $this->travel(1)->minutes();
        ($this->recipients)($enrollment)->call('link', $enrollment->id, $sent->id)->assertHasNoErrors();
    }

    match ($exit) {
        'stop' => ($this->stop)($enrollment),
        'pause' => ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors(),
        'opt out' => ($this->controls)($enrollment)->call('apply', 'opted_out')->assertHasNoErrors(),
        'unsubscribe link' => resolve(SuppressAddress::class)->execute($this->workspace, 'Lee@Northwind.test', SequenceSuppression::UNSUBSCRIBED, 'link:1'),
        'reply' => $thread(EmailDirection::INBOUND, 'reply-1'),
    };
    expect($queued->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and(DB::table('sequence_messages')->sole()->state)->toBe('cancelled');
    ($this->outbox)();
    ($this->due)();

    expect($this->requests)->toBe([])
        ->and($queued->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and(($this->state)($enrollment))->toBe([...$expected, 'cancelled'])
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0);
})->with([
    'stop' => ['stop', ['stopped', null]],
    'pause' => ['pause', ['paused', null]],
    'opt out' => ['opt out', ['automation_held', 'suppressed']],
    'unsubscribe link' => ['unsubscribe link', ['automation_held', 'suppressed']],
    'reply' => ['reply', ['replied', null]],
]);

it('completes the history of a message that left while the run was stopped and opens nothing', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    ($this->provider)(function (array $data) use ($enrollment): array {
        ($this->stop)($enrollment);

        return ['provider_message_id' => 'provider-late', 'thread_id' => 'thread-offer', 'rfc_message_id' => $data['rfc_message_id']];
    });

    ($this->work)(($this->claim)());
    ($this->due)();

    $run = ($this->run)($enrollment);
    $mail = ($this->mail)();
    expect($this->requests)->toHaveCount(1)
        ->and($mail->status)->toBe(EmailStatus::SENT)
        ->and([$run['row']->state, $run['row']->step_id])->toBe(['stopped', $this->email])
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1)
        ->and(DB::table('sequence_run_messages')->where('run_id', $enrollment->run_id)->where('email_id', $mail->id)->count())->toBe(1)
        ->and(DB::table('sequence_tasks')->count())->toBe(0);
    ($this->recipients)($enrollment)->assertSee(__('sequences::progress.message_sent'));
});

it('keeps the draft of a waiting message in its review, whoever tries to send, change or delete it', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->due)();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $review = EditSequence::getUrl(['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id, 'tab' => 'recipients']);
    expect([$draft->user_id, $draft->subject, $draft->creation_source])->toBe([$this->owner->id, 'Your renewal offer', EmailCreationSource::SEQUENCE])
        ->and($draft->participants()->where('role', 'to')->pluck('email_address')->all())->toBe(['lee@northwind.test'])
        ->and($draft->body->body_html)->toContain('data-sequence-unsubscribe');

    livewire(EmailComposer::class)->dispatch('composer:open', draftId: $draft->id)->assertRedirect($review)->assertSet('draftId', null);
    livewire(EmailComposer::class)->set('draftId', $draft->id)->set('accountId', $this->account->id)->set('to', ['lee@northwind.test'])
        ->set('subject', 'Changed')->set('bodyHtml', '<p>Changed</p>')->call('send')->assertRedirect($review);
    livewire(DraftsTable::class)->callAction(TestAction::make('deleteDraft')->table($draft))->assertNotified(__('filament/emails/composer.linked.title'));
    expect(fn () => resolve(SendAssistantEmailDraft::class)->execute($this->owner, ['draft_id' => $draft->id]))->toThrow(ValidationException::class)
        ->and(fn () => resolve(SendAgentEmailDraft::class)->execute($this->owner, $draft->id, null, new AgentConnection('Desk agent')))->toThrow(ValidationException::class);

    expect($draft->refresh()->subject)->toBe('Your renewal offer')
        ->and(Email::query()->count())->toBe(1)
        ->and(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and($this->requests)->toBe([]);

    ($this->approve)($enrollment)->assertHasNoErrors();

    expect(Email::query()->where('status', EmailStatus::DRAFT)->count())->toBe(0)
        ->and(Email::query()->where('status', EmailStatus::QUEUED)->count())->toBe(1)
        ->and(DB::table('sequence_messages')->sole()->draft_id)->toBeNull();
});

it('approves only for the sender and only the revision that was shown', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $message = ($this->message)($enrollment);

    ($this->as)($teammate);
    ($this->recipients)($enrollment)->assertDontSeeHtml('data-approve-message')->assertSee(__('sequences::delivery.review_owner', ['name' => 'Olivia Owner']))
        ->call('approve', $enrollment->id, $message['id'], $message['revision'])->assertForbidden();
    ($this->as)($this->owner);
    ($this->approve)($enrollment, str_repeat('0', 64))->assertHasErrors('message');

    expect(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0)
        ->and(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and(DB::table('sequence_messages')->sole()->approved_at)->toBeNull();
});

it('forgets a refused approval, so the same text needs a fresh approval after a value changed and changed back', function (): void {
    $enrollment = ($this->ready)('draft', ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    ($this->due)();
    $shown = ($this->message)($enrollment);
    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);

    ($this->approve)($enrollment, $shown['revision'])->assertHasErrors('message');

    $stored = DB::table('sequence_messages')->sole();
    expect([$stored->state, $stored->approved_at, $stored->approved_by])->toBe(['review', null, null])
        ->and(($this->state)($enrollment)[0])->toBe('review_needed');
    ($this->recipients)($enrollment)->assertSeeHtml('data-held-step')->assertDontSeeHtml('data-approve-message')->assertDontSeeHtml('data-approve-owner');

    $this->renewal->update(['custom_attributes' => ['amount' => 100]]);
    $hold = Enrollment::query()->with('run')->findOrFail($enrollment->id)->heldStep();
    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->email, $hold->hold());
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and(($this->message)($enrollment)['revision'])->toBe($shown['revision'])
        ->and(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0);
});

it('keeps the binding when the queued email is rescheduled in the outbox', function (): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $queued = ($this->mail)();

    livewire(OutboxTable::class)->assertActionVisible(TestAction::make('review')->table($queued))
        ->callAction(TestAction::make('reschedule')->table($queued), data: ['scheduled_for' => '2027-01-05 10:00:00']);
    ($this->outbox)();
    expect($this->requests)->toBe([])
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(DB::table('sequence_messages')->sole()->email_id)->toBe($queued->id);

    $this->travelTo('2027-01-05 10:00:00');
    ($this->covered)();
    ($this->outbox)();

    expect($this->requests)->toHaveCount(1)
        ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-07');
});

it('waits and checks again while the outbox of the sender is full', function (): void {
    config(['email-integration.outbox.max_queued_per_user' => 0]);
    $enrollment = ($this->ready)();

    ($this->due)();

    $run = ($this->run)($enrollment);
    expect([$run['progress'], $run['automation'], $run['wait']])->toBe(['waiting', null, 'outbox_full'])
        ->and($run['row']->wake_at)->toBe('2027-01-04 09:01:00')
        ->and(Email::query()->count())->toBe(0);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.wait_outbox_full'));

    config(['email-integration.outbox.max_queued_per_user' => 100]);
    $this->travel(1)->minutes();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(DB::table('sequence_messages')->count())->toBe(1);
});

it('tells the assistant what the message of a run needs, and proposes a pause only where the run takes one', function (string $state, string $tells, bool $pauses): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = match ($state) {
        'approval_needed' => tap(($this->ready)('draft'), fn () => ($this->due)()),
        'queued' => tap(($this->ready)(), fn () => ($this->due)()),
        'uncertain' => ($this->uncertain)()[0],
        'send_failed' => (function (): Enrollment {
            ($this->provider)(fn () => throw new GoogleServiceException('Invalid To header', 400));
            $enrollment = tap(($this->ready)(), fn () => ($this->due)());
            ($this->work)(($this->claim)(), final: true);

            return $enrollment;
        })(),
    };
    $run = ($this->list)($enrollment, 'assistant');
    $update = fn (array $change): ?string => json_decode(resolve(UpdateSequenceRunTool::class)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [[
        'enrollment_id' => $enrollment->id, 'step_id' => $run['step_id'], 'revision' => $run['revision'], ...$change,
    ]]])), true)['error'] ?? null;

    expect([$run['automation_hold']['reason'] ?? $run['state']])->toBe([$state])
        ->and($update(['command' => 'sent', 'at' => '2027-01-04T10:00:00+00:00']))
        ->toContain($tells, 'Recipients tab')->not->toContain('Settings tab', 'task is created', 'approval_needed', 'send_failed', 'automation_held')
        ->and($update(['command' => 'paused', 'reason' => 'Away']) === null)->toBe($pauses)
        ->and($update(['command' => 'stopped', 'reason' => 'Changed plans']))->toBeNull();
})->with([
    'a message waiting for approval' => ['approval_needed', 'No tool can approve it', true],
    'a queued message' => ['queued', 'moves on once the email is recorded as sent', true],
    'a failed send' => ['send_failed', 'checks again', false],
    'an uncertain send' => ['uncertain', 'marks it as sent', false],
]);

it('names the state of the message on the record panel, with a link to the run', function (string $mode, string $state): void {
    $enrollment = ($this->ready)($mode);
    ($this->due)();

    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])
        ->assertSee('Send the offer · '.__("sequences::progress.$state"))
        ->assertDontSee('Send the offer · '.__('sequences::progress.waiting'))
        ->assertSeeHtml(EditSequence::getUrl(['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id]));
})->with([['draft', 'approval_needed'], ['automatic', 'queued']]);

it('shows the message and its state on every surface, and none of them can approve it', function (string $surface): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();

    $run = ($this->list)($enrollment, $surface);

    expect($run['state'])->toBe('approval_needed')
        ->and($run['delivery'])->toBe(['state' => 'review', 'sender' => 'olivia@acme.test', 'recipient' => 'lee@northwind.test', 'error' => null])
        ->and($run['message']['subject'])->toBe('Your renewal offer')
        ->and($run['outcomes'])->toBe([]);
    ($this->as)($this->owner);
    $this->withToken($this->owner->createToken('Desk agent', ['read', 'create', 'update', 'email:send'])->plainTextToken);
    auth()->forgetGuards();
    $this->patchJson('/api/v1/sequences/runs', ['records' => [[
        'enrollment_id' => $enrollment->id, 'step_id' => $this->email, 'revision' => $run['revision'], 'command' => 'approved', 'request_id' => 'approve-1',
    ]]])->assertJsonMissingPath('data.0.id');
    expect(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0);
})->with(['rest', 'mcp', 'assistant']);

it('sends the text that is current after a refusal and a changed value', function (string $mode): void {
    [$enrollment, $mail] = ($this->refused)($mode, ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);

    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    $hold = Enrollment::query()->with('run')->findOrFail($enrollment->id)->heldStep();
    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->email, $hold->hold())->assertHasNoErrors();
    ($this->due)();
    $current = Enrollment::query()->findOrFail($enrollment->id)->prepared[$this->email]['body'];
    if ($mode === 'draft') {
        expect(($this->message)($enrollment)['body'])->toBe($current);
        ($this->approve)($enrollment)->assertHasNoErrors();
    }
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(2)
        ->and($this->requests[1]['body_html'])->toBe($current)->not->toBe($this->requests[0]['body_html'])
        ->and($this->requests[1]['rfc_message_id'])->toBe($this->requests[0]['rfc_message_id'])
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(Email::query()->count())->toBe(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
})->with(['draft', 'automatic']);

it('makes no provider call when the stored email is not the prepared message', function (string $part): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->mail)();
    $current = Enrollment::query()->findOrFail($enrollment->id)->prepared[$this->email]['body'];
    match ($part) {
        'body' => $mail->body()->update(['body_html' => '<p>Another text.</p>']),
        'subject' => $mail->forceFill(['subject' => 'Another subject'])->save(),
        'recipient' => $mail->participants()->where('role', 'to')->update(['email_address' => 'someone@elsewhere.test']),
        'copy' => $mail->participants()->create(['email_address' => 'someone@elsewhere.test', 'role' => 'cc']),
    };

    expect(($this->work)(($this->claim)()))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($mail->refresh()->status)->toBe(EmailStatus::CANCELLED);
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(Email::query()->count())->toBe(1);
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toMatchArray(['subject' => 'Your renewal offer', 'body_html' => $current, 'to' => [['email' => 'lee@northwind.test', 'name' => null]], 'cc' => [], 'bcc' => []]);
})->with(['body', 'subject', 'recipient', 'copy']);

it('sends a message whose body holds an image', function (): void {
    $enrollment = ($this->ready)('automatic', ['body' => '<p>Hello<br>see <img src="https://northwind.test/offer.png" alt="Offer"></p>']);
    ($this->due)();

    ($this->outbox)();

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['body_html'])->toContain('https://northwind.test/offer.png')
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('cancels the email a changed sender leaves behind, and never sends it', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $old = ($this->mail)();
    $second = ($this->moveSender)();
    ($this->outbox)();
    expect(($this->state)($enrollment))->toBe(['automation_held', 'send_failed', 'failed'])
        ->and(($this->stored)($enrollment)->handed_at)->toBeNull();

    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
    $new = Email::query()->where('connected_account_id', $second->id)->sole();
    expect(($this->stored)($enrollment)->email_id)->toBe($new->id)
        ->and($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
    ($this->work)(($this->claim)($new));
    expect($this->requests)->toHaveCount(1)
        ->and($new->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);

    $this->account->update(['status' => EmailAccountStatus::ACTIVE]);
    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->assertCanNotSeeTableRecords([$old]);
    DB::table('emails')->where('id', $old->id)->update(['status' => EmailStatus::FAILED->value]);
    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $old->id]]])
        ->assertNotified(Notification::make()->danger()->title(__('filament/pages/email-outbox.notifications.refused'))->body(__('sequences::delivery.orphan_refused')));
    expect($old->refresh()->status)->toBe(EmailStatus::FAILED);

    DB::table('emails')->where('id', $old->id)->update(['status' => EmailStatus::QUEUED->value, 'scheduled_for' => null]);
    expect(($this->work)(($this->claim)($old)))->toBeNull()
        ->and($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toBe([])
        ->and($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
});

it('moves a refused message to the new sender, and only looks it up once that send is in doubt', function (bool $accepted): void {
    [$enrollment, $old] = ($this->refused)();
    $second = ($this->moveSender)();
    if (! $accepted) {
        ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
    }

    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
    $new = Email::query()->where('connected_account_id', $second->id)->sole();
    expect($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
    $claimed = ($this->claim)($new);
    ($this->work)($claimed);
    ($this->work)($claimed);
    ($this->work)($claimed);

    expect($this->requests)->toHaveCount(2)
        ->and($this->requests[1]['rfc_message_id'])->toBe($new->rfc_message_id)
        ->and($this->lookups)->toBe($accepted ? [] : [$new->rfc_message_id])
        ->and($new->refresh()->status)->toBe($accepted ? EmailStatus::SENT : EmailStatus::FAILED);
    $accepted
        ? expect(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        : expect(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
})->with(['the new sender is accepted' => true, 'the new sender times out' => false]);

it('refuses to cancel in the outbox a message that may already have left', function (): void {
    [$enrollment, $mail] = ($this->handedOver)();
    Email::query()->whereKey($mail->id)->update(['status' => EmailStatus::QUEUED]);

    livewire(OutboxTable::class)->callAction(TestAction::make('cancel')->table($mail))
        ->assertNotified(Notification::make()->danger()->title(__('filament/pages/email-outbox.notifications.refused'))->body(__('sequences::delivery.cancel_refused')));

    expect($mail->refresh()->status)->toBe(EmailStatus::QUEUED)
        ->and(($this->stored)($enrollment)->state)->toBe('sending');
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toBe([$mail->rfc_message_id])
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
});

it('keeps a message in review when its failed email is retried in the outbox', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)('draft', ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    $mail = ($this->mail)();
    $this->account->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
    ($this->outbox)();
    $this->account->update(['status' => EmailAccountStatus::ACTIVE]);
    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    $hold = Enrollment::query()->with('run')->findOrFail($enrollment->id)->heldStep();
    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->email, $hold->hold())->assertHasNoErrors();
    ($this->due)();
    expect(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and($mail->refresh()->status)->toBe(EmailStatus::FAILED);

    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $mail->id]]])
        ->assertNotified(Notification::make()->danger()->title(__('filament/pages/email-outbox.notifications.refused'))->body(__('sequences::delivery.retry_refused')));
    expect($mail->refresh()->status)->toBe(EmailStatus::FAILED);

    DB::table('emails')->where('id', $mail->id)->update(['status' => EmailStatus::QUEUED->value, 'scheduled_for' => null]);
    expect(($this->work)(($this->claim)()))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($mail->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and(($this->message)($enrollment)['canApprove'])->toBeTrue();

    ($this->approve)($enrollment)->assertHasNoErrors();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['body_html'])->toBe(Enrollment::query()->findOrFail($enrollment->id)->prepared[$this->email]['body'])
        ->and(Email::query()->count())->toBe(1);
});

it('queues the message again when the run resumes after a doubtful reply arrived between the claim and the worker', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $reply = ($this->earlier)($enrollment);
    $claimed = ($this->claim)();
    $reply(FetchedEmailData::AUTOMATIC_REPLY);
    expect(($this->state)($enrollment)[0])->toBe('match_needed')
        ->and(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::CANCELLED);

    ($this->controls)($enrollment)->call('apply', 'resumed')->assertHasNoErrors();
    ($this->covered)();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::QUEUED);
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('writes nothing when it looks again at a queued message that is in order', function (): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->mail)();
    $rows = fn (): array => [
        DB::table('sequence_run_events')->count(), DB::table('sequence_messages')->count(), Email::query()->count(),
        ($this->stored)($enrollment)->updated_at, $mail->refresh()->updated_at->toDateTimeString(), $mail->status,
    ];
    $before = $rows();
    expect(($this->run)($enrollment)['row']->wake_at)->toBe('2027-01-04 09:15:00');

    $this->travel(15)->minutes();
    ($this->covered)();
    ($this->due)();

    expect($rows())->toBe($before)
        ->and(($this->run)($enrollment)['row']->wake_at)->toBe('2027-01-04 09:30:00')
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
});

it('keeps an approved message queued when a look finds the mailbox behind', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();

    $this->travel(15)->minutes();
    ($this->due)();

    expect(($this->run)($enrollment)['wait'])->toBe('outbox');
    ($this->covered)();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and(($this->stored)($enrollment)->state)->toBe('sent')
        ->and(($this->events)($enrollment, 'message_approved'))->toBe(1);
});

it('takes a second approval of the same message after a pause', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors();
    ($this->controls)($enrollment)->set('date', '2027-01-04T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');
    ($this->covered)();
    ($this->due)();
    expect(($this->message)($enrollment)['state'])->toBe('review');

    ($this->approve)($enrollment)->assertHasNoErrors();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(($this->events)($enrollment, 'message_approved'))->toBe(2);
});

it('lets the owner settle a refused message that was queued again, taken back and left without its sender', function (): void {
    [$enrollment, $old] = ($this->refused)();
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued']);

    ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors();
    $second = ($this->moveSender)();
    ($this->controls)($enrollment)->set('date', '2027-01-04T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');
    $second->update(['last_synced_at' => now(), 'inbound_covered_at' => now()]);
    ($this->due)();

    $held = ($this->run)($enrollment);
    expect([$held['progress'], $held['automation'], $held['message']['state'], $held['message']['canSettle']])->toBe(['automation_held', 'uncertain', 'uncertain', true])
        ->and(($this->list)($enrollment, 'rest')['delivery']['state'])->toBe('uncertain');
    ($this->as)($this->owner);

    ($this->settle)($enrollment, 'resend')->assertHasNoErrors();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
    $new = Email::query()->where('connected_account_id', $second->id)->sole();
    ($this->work)(($this->claim)($new));
    expect($this->requests)->toHaveCount(1)
        ->and(($this->stored)($enrollment)->state)->toBe('cancelled');

    ($this->due)();
    ($this->work)(($this->claim)($new));
    expect($this->requests)->toHaveCount(2)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('looks again at a run that waits on the outbox, and settles a message whose email disagrees with it', function (string $case, array $expected): void {
    if (str_starts_with($case, 'handed over')) {
        [$enrollment, $mail] = ($this->handedOver)();
    } else {
        Bus::fake([SendEmailJob::class]);
        $enrollment = ($this->ready)();
        ($this->due)();
        $mail = ($this->mail)();
    }
    $stored = DB::table('emails')->where('id', $mail->id);
    match (Str::after($case, ', ')) {
        'email cancelled' => $stored->update(['status' => EmailStatus::CANCELLED->value]),
        'email failed' => $stored->update(['status' => EmailStatus::FAILED->value]),
        'email gone' => $stored->delete(),
        'email sent' => $stored->update(['status' => EmailStatus::SENT->value, 'sent_at' => '2027-01-04 09:05:00', 'provider_message_id' => 'provider-1', 'thread_id' => 'thread-offer']),
    };
    $calls = count($this->requests);

    $this->travel(15)->minutes();
    ($this->covered)();
    ($this->due)();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe($expected)
        ->and($this->requests)->toHaveCount($calls)
        ->and(DB::table('sequence_messages')->count())->toBe(1)
        ->and(Email::query()->where('status', EmailStatus::QUEUED)->count())->toBe($expected[2] === 'queued' ? 1 : 0)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe($case === 'queued, email sent' ? 1 : 0);
    if ($case === 'queued, email sent') {
        expect(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
            ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-06');
    }
    if ($case === 'handed over, email gone') {
        ($this->provider)();
        ($this->settle)($enrollment, 'resend')->assertHasNoErrors();
        ($this->work)(($this->claim)());
        expect($this->requests)->toHaveCount(2)
            ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
    }
})->with([
    'queued, email cancelled' => ['queued, email cancelled', ['queued', null, 'queued']],
    'queued, email gone' => ['queued, email gone', ['queued', null, 'queued']],
    'queued, email sent' => ['queued, email sent', ['waiting', null, null]],
    'handed over, email cancelled' => ['handed over, email cancelled', ['automation_held', 'uncertain', 'uncertain']],
    'handed over, email failed' => ['handed over, email failed', ['automation_held', 'uncertain', 'uncertain']],
    'handed over, email gone' => ['handed over, email gone', ['automation_held', 'uncertain', 'uncertain']],
]);

it('records who approved a message that has to wait before it is queued', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    $this->travel(30)->minutes();

    ($this->approve)($enrollment)->assertHasNoErrors();

    expect(($this->events)($enrollment, 'message_approved'))->toBe(1)
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'message_approved')->value('actor_id'))->toBe($this->owner->id)
        ->and(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0);
    ($this->covered)();
    $this->travel(1)->minutes();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(($this->events)($enrollment, 'message_approved'))->toBe(1);
});

it('takes only an answer from the provider as a refusal', function (Throwable $error, bool $refused): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw $error);
    $enrollment = ($this->ready)();
    ($this->due)();

    ($this->work)(($this->claim)());

    expect((bool) ($this->stored)($enrollment)->resend)->toBe($refused)
        ->and($this->requests)->toHaveCount(1);
})->with([
    'a 400 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Bad request', 400), true],
    'a 401 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Unauthorized', 401), true],
    'a 403 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Forbidden', 403), true],
    'a 404 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Not found', 404), true],
    'a 422 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(422))), true],
    'a 429 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(429))), true],
    'a 408 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(408))), false],
    'a 500 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Backend error', 500), false],
    'a 502 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(502))), false],
    'a 503 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(503))), false],
    'a connection that failed' => [fn (): Throwable => new ConnectionException('Connection refused'), false],
    'a timeout' => [fn (): Throwable => new ConnectException('cURL error 28: Operation timed out', new PsrRequest('POST', 'https://mail.test')), false],
    'another exception whose code looks like a status' => [fn (): Throwable => new RuntimeException('Not found', 404), false],
]);

it('never sends a third time when a refusal is followed by a timeout', function (): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw (count($this->requests) === 1
        ? new GoogleServiceException('Bad request', 400)
        : new ConnectException('cURL error 28: Operation timed out', new PsrRequest('POST', 'https://mail.test'))));
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->claim)();

    ($this->work)($mail);
    ($this->work)($mail);
    ($this->work)($mail);
    ($this->work)($mail, final: true);

    expect($this->requests)->toHaveCount(2)
        ->and($this->lookups)->toHaveCount(2)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
});

it('locks the runs at one address in one order: the enrollments by id, then each run', function (string $path): void {
    $first = ($this->ready)();
    $expansion = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind expansion', 'contact_id' => $this->person->id]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$expansion->id => 'opportunity'])
        ->call('recipient', $expansion->id, $this->person->id)->set("rows.{$expansion->id}.address", 'lee@northwind.test')
        ->call('start')->assertHasNoErrors();
    $second = Enrollment::query()->with('run')->where('target_id', $expansion->id)->sole();
    if ($second->run->state === 'pending') {
        ($this->recipients)($second)->call('resolve', $second->id, true)->assertHasNoErrors();
    }
    ($this->due)();
    $controls = ($this->controls)($second);
    $locks = [];
    DB::listen(function (QueryExecuted $query) use (&$locks, $first, $second): void {
        if (! str_contains($query->sql, 'for update')) {
            return;
        }
        if (str_contains($query->sql, 'from "sequence_enrollments"')) {
            $locks[] = str_contains($query->sql, '"address" in') && str_contains($query->sql, 'order by "id" asc') ? 'the enrollments at the address, by id' : 'one enrollment';
        } elseif (str_contains($query->sql, 'from "sequence_runs"')) {
            $locks[] = match (true) {
                in_array($first->run_id, $query->bindings, true) => 'first run',
                in_array($second->run_id, $query->bindings, true) => 'second run',
                default => 'runs',
            };
        }
    });

    match ($path) {
        'an unsubscribe link' => resolve(SuppressAddress::class)->execute($this->workspace, 'lee@northwind.test', SequenceSuppression::UNSUBSCRIBED, 'link:1'),
        'an opt-out of the later run' => $controls->call('apply', 'opted_out')->assertHasNoErrors(),
    };

    expect($first->id)->toBeLessThan($second->id)
        ->and($locks[0])->toBe('the enrollments at the address, by id')
        ->and(array_slice(array_values(array_filter($locks, fn (string $lock): bool => str_ends_with($lock, ' run'))), -2))->toBe(['first run', 'second run'])
        ->and($locks)->not->toContain('runs');
})->with(['an unsubscribe link', 'an opt-out of the later run']);

it('shows why a message failed after its mailbox was disconnected', function (): void {
    [$enrollment] = ($this->refused)();
    ConnectedAccount::withoutEvents(fn () => $this->account->delete());

    $message = ($this->message)($enrollment);

    expect((string) $message['error'])->toContain('Refused by the provider')
        ->and($message['sender'])->toBe('olivia@acme.test');
});

it('looks up the review of a sequence email once for its row in the outbox, and never for other mail', function (): void {
    ($this->ready)();
    ($this->due)();
    resolve(SendEmailAction::class)->execute($this->owner, [
        'connected_account_id' => $this->account->id, 'subject' => 'A note', 'body_html' => '<p>Hello</p>',
        'to' => [['email' => 'sam@elsewhere.test', 'name' => null]], 'creation_source' => EmailCreationSource::COMPOSE,
    ]);
    $lookups = 0;
    DB::listen(function (QueryExecuted $query) use (&$lookups): void {
        $lookups += (int) str_contains($query->sql, '"sequence_messages"');
    });

    livewire(OutboxTable::class)->assertSee('Your renewal offer')->assertSee('A note')->assertSee(__('filament/emails/composer.linked.open'));

    expect($lookups)->toBe(1);
});

it('names a message that waits for approval the same way on its card and in the list', function (string $locale): void {
    expect(__('sequences::delivery.state_review', locale: $locale))->toBe(__('sequences::progress.approval_needed', locale: $locale))
        ->and(mb_strlen(__('sequences::progress.approval_needed', locale: $locale)))->toBeLessThanOrEqual(mb_strlen(__('sequences::progress.approval_needed', locale: 'en')));
})->with(['en', 'de', 'es', 'fr', 'it']);

it('makes zero provider calls after a pause, a doubtful reply or a lost owner between the claim and the worker', function (string $change, string $run): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $reply = $change === 'a doubtful reply' ? ($this->earlier)($enrollment) : null;
    $claimed = ($this->claim)();
    match ($change) {
        'a pause' => ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors(),
        'a doubtful reply' => $reply(FetchedEmailData::AUTOMATIC_REPLY),
        'a removed owner' => (function (): void {
            $admin = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
            $this->workspace->users()->attach($admin, ['role' => 'admin']);
            $this->workspace->forceFill(['user_id' => $admin->id])->save();
            $this->workspace->users()->detach($this->owner);
        })(),
    };

    expect(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($this->lookups)->toBe([])
        ->and(DB::table('emails')->where('id', $claimed->id)->value('status'))->toBe(EmailStatus::CANCELLED->value)
        ->and(($this->stored)($enrollment)->state)->toBe('cancelled')
        ->and(DB::table('sequence_runs')->where('id', $enrollment->run_id)->value('state'))->toBe($run)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0);
})->with([
    'a pause' => ['a pause', 'paused'],
    'a doubtful reply' => ['a doubtful reply', 'paused'],
    'a removed owner' => ['a removed owner', 'failed'],
]);

it('refuses to send, change or delete a linked draft through an agent or the assistant, and names its review', function (string $surface, string $change): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $review = EditSequence::getUrl(['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id, 'tab' => 'recipients']);
    $record = ['draft_id' => $draft->id, ...($change === 'change' ? ['connected_account_id' => $this->account->id, 'to' => ['lee@northwind.test'], 'subject' => 'Changed', 'body' => 'Changed'] : [])];

    if ($surface === 'agent') {
        RelaticleServer::actingAs($this->owner)->tool(match ($change) {
            'send' => AgentSendDraftTool::class,
            'change' => AgentUpdateDraftTool::class,
            'delete' => AgentDeleteDraftTool::class,
        }, $record)->assertHasErrors([$review]);
    } else {
        $card = json_decode((string) resolve(match ($change) {
            'send' => AssistantSendDraftTool::class,
            'change' => AssistantUpdateDraftTool::class,
            'delete' => AssistantDeleteDraftTool::class,
        })->handle(new Request(['records' => [$record]])), true, flags: JSON_THROW_ON_ERROR);
        $pending = PendingAction::query()->findOrFail($card['pending_action_id']);
        expect(fn () => resolve(PendingActionService::class)->approve($pending, $this->owner))->toThrow(ValidationException::class, $review);
    }

    expect($draft->refresh()->only(['status', 'subject']))->toBe(['status' => EmailStatus::DRAFT, 'subject' => 'Your renewal offer'])
        ->and(Email::query()->count())->toBe(1)
        ->and(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and($this->requests)->toBe([]);
})->with(['agent', 'assistant'])->with(['send', 'change', 'delete']);
