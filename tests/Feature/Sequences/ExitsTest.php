<?php

declare(strict_types=1);

use App\Actions\Task\CompleteTask;
use App\Actions\Task\DeleteTask;
use App\Actions\Task\UpdateTask;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Resources\OpportunityResource\Pages\OpportunitiesBoard;
use App\Livewire\App\AppDatabaseNotifications;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\Sequences\PublishSequenceTool;
use Relaticle\Chat\Tools\Sequences\UpdateSequenceRunTool;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Actions\StoreMeetingAction;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\NormalizedAttendee;
use Relaticle\EmailIntegration\Data\NormalizedMeetingPayload;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Enums\CalendarEventStatus;
use Relaticle\EmailIntegration\Enums\CalendarVisibility;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\Sequences\Actions\CaptureSignal;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\LinkSentEmail;
use Relaticle\Sequences\Actions\LogSentEmail;
use Relaticle\Sequences\Actions\MatchReply;
use Relaticle\Sequences\Actions\PauseRun;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\ReassignStep;
use Relaticle\Sequences\Actions\RecordContact;
use Relaticle\Sequences\Actions\ResolveMatch;
use Relaticle\Sequences\Actions\ResolveStep;
use Relaticle\Sequences\Actions\ResumeRun;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\StopAllRuns;
use Relaticle\Sequences\Actions\StopRun;
use Relaticle\Sequences\Actions\WakeRun;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Exceptions\SignalStalled;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceTask;
use Relaticle\Sequences\Notifications\ReplyReceivedNotification;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Relaticle\Sequences\Queries\SequencesQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Helpers\ImportExecutionFixture;

mutates(CaptureSignal::class, ProcessSignal::class, LinkSentEmail::class, LogSentEmail::class, MatchReply::class, WakeRun::class, ResolveMatch::class, ResumeRun::class, ReplyReceivedNotification::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 14:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->publish = function (array $exits = []): void {
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', ...$exits, 'steps' => [
            ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer'],
            ['id' => $this->second, 'kind' => 'task', 'title' => 'Call about the offer', 'gap' => 2],
        ]], 0);
        resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
        $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    };
    $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
    $this->renewal = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $this->person->id]);
    $this->expansion = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind expansion', 'contact_id' => $this->person->id]);
    $this->mailbox = fn (User $user, array $state = []): ConnectedAccount => ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'email_address' => "mailbox-{$user->id}@acme.test", ...$state,
    ]));
    $this->account = ($this->mailbox)($this->owner);
    $this->recipients = fn (Enrollment $enrollment): Testable => livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id]);
    $this->enroll = function (Opportunity $opportunity): Enrollment {
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'], versionId: $this->sequence->refresh()->published_version_id)
            ->call('recipient', $opportunity->id, $this->person->id)->set("rows.$opportunity->id.address", 'lee@northwind.test')->call('start')->assertHasNoErrors();
        $enrollment = Enrollment::query()->where('sequence_id', $this->sequence->id)->where('target_id', $opportunity->id)->sole();
        if ($enrollment->run->state === 'pending') {
            ($this->recipients)($enrollment)->call('resolve', $enrollment->id, true)->assertHasNoErrors();
        }

        return $enrollment->refresh();
    };
    $this->mail = fn (string $thread, EmailDirection $direction, array $state = []): FetchedEmailData => new FetchedEmailData(
        providerMessageId: $state['id'] ?? (string) Str::ulid(),
        rfcMessageId: $state['rfc'] ?? '<'.Str::ulid().'@mail.test>',
        threadId: $thread,
        inReplyTo: null,
        subject: $state['subject'] ?? 'Your renewal offer',
        snippet: 'Thanks, let us talk.',
        sentAt: $state['sent_at'] ?? now(),
        direction: $direction,
        folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox,
        hasAttachments: false,
        isRead: false,
        bodyText: $state['body'] ?? 'Thanks, let us talk.',
        bodyHtml: null,
        participants: [
            ['email_address' => $state['from'] ?? ($direction === EmailDirection::OUTBOUND ? $this->account->email_address : 'Lee@Northwind.test'), 'name' => null, 'role' => 'from'],
            ['email_address' => $state['to'] ?? ($direction === EmailDirection::OUTBOUND ? 'lee@northwind.test' : $this->account->email_address), 'name' => null, 'role' => 'to'],
        ],
        attachments: $state['attachments'] ?? [],
        automatic: $state['automatic'] ?? null,
        report: $state['report'] ?? null,
        isBulkMail: $state['bulk'] ?? false,
    );
    $this->store = fn (FetchedEmailData $data, ?ConnectedAccount $account = null): Email => resolve(StoreEmailAction::class)->execute($account ?? $this->account, $data);
    $this->sent = fn (string $thread, array $state = []): Email => ($this->store)(($this->mail)($thread, EmailDirection::OUTBOUND, $state), $state['account'] ?? null);
    $this->reply = fn (string $thread, array $state = []): Email => ($this->store)(($this->mail)($thread, EmailDirection::INBOUND, $state), $state['account'] ?? null);
    $this->linked = function (Opportunity $opportunity, string $thread): Enrollment {
        $enrollment = ($this->enroll)($opportunity);
        ($this->sent)($thread);

        return $enrollment;
    };
    $this->replies = fn (): Builder => DB::table('sequence_signals')->where('kind', SequenceSignal::REPLY);
    $this->states = fn (): array => Enrollment::query()->with('run')->orderBy('id')->get()->map(
        static fn (Enrollment $row): string => $row->progressState(),
    )->all();
    $this->teammate = function (): User {
        $teammate = User::factory()->create(['name' => 'Tom Teammate', 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
        $this->workspace->users()->attach($teammate, ['role' => 'member']);

        return $teammate;
    };
    $this->stage = fn (string $name): string => (string) array_flip(resolve(StageOptionsQuery::class)->names($this->workspace))[$name];
    $this->move = fn (Opportunity $opportunity, string $stage): Testable => livewire(OpportunitiesBoard::class)->call('moveCard', $opportunity->id, ($this->stage)($stage));
    $this->meet = fn (array $state = []): ?Meeting => resolve(StoreMeetingAction::class)->execute(new NormalizedMeetingPayload(
        providerEventId: $state['id'] ?? 'evt-1', providerRecurringEventId: null, icalUid: null, title: 'Renewal call', description: null, location: null,
        startsAt: $state['starts_at'] ?? now()->addDay(), endsAt: ($state['starts_at'] ?? now()->addDay())->addHour(), allDay: false,
        organizerEmail: null, organizerName: null, status: $state['status'] ?? CalendarEventStatus::CONFIRMED, visibility: CalendarVisibility::DEFAULT,
        selfResponseStatus: AttendeeResponseStatus::ACCEPTED, htmlLink: null,
        attendees: [
            new NormalizedAttendee(($state['account'] ?? $this->account)->email_address, null, AttendeeResponseStatus::ACCEPTED, true, true),
            new NormalizedAttendee('Lee@Northwind.test', null, $state['response'] ?? AttendeeResponseStatus::NEEDS_ACTION, false, false),
        ],
    ), $state['account'] ?? $this->account);
    $this->events = fn (string $reason): int => DB::table('sequence_run_events')->where('reason', $reason)->count();
    $this->command = fn (Enrollment $row, array $change): array => resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::COMMAND, ['records' => [[
        'enrollment_id' => $row->id, 'step_id' => $row->run()->value('step_id'), 'revision' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->count(),
        'request_id' => (string) Str::ulid(), ...$change,
    ]]])['data'][0];
    $this->controls = fn (Enrollment $row): Testable => livewire(StepControls::class, ['enrollmentId' => $row->id]);
    $this->decline = fn (Enrollment $row): Testable => ($this->recipients)($row)->call('declineMatch', $row->id, (string) $row->refresh()->pendingSignal());
    $this->out = fn (array $state = []): Email => ($this->reply)('thread-renewal', ['automatic' => FetchedEmailData::AUTOMATIC_REPLY, 'subject' => 'Out of office', ...$state]);
});

it('stops renewal but leaves expansion running', function (): void {
    ($this->publish)();
    $renewalId = ($this->linked)($this->renewal, 'thread-renewal')->id;
    $expansion = ($this->linked)($this->expansion, 'thread-expansion');
    $this->travel(1)->hours();
    $inbound = ($this->mail)('thread-renewal', EmailDirection::INBOUND);

    ($this->store)($inbound);
    ($this->store)($inbound);

    $repliedRuns = Enrollment::query()->whereRelation('run', 'state', 'replied')->pluck('id')->all();
    expect($repliedRuns)->toBe([$renewalId])
        ->and($expansion->refresh()->ended_at)->toBeNull()
        ->and($expansion->run->state)->toBe('waiting')
        ->and(Enrollment::query()->findOrFail($renewalId)->ended_at)->not->toBeNull()
        ->and(($this->replies)()->count())->toBe(1)
        ->and(DB::table('sequence_run_events')->where('reason', 'replied')->count())->toBe(1);

    try {
        DB::transaction(function (): never {
            ($this->reply)('thread-expansion');

            throw new RuntimeException('Rolled back after the reply was stored');
        });
    } catch (RuntimeException) {
    }

    expect(($this->replies)()->count())->toBe(1)
        ->and($expansion->refresh()->run->state)->toBe('waiting');
});

it('pauses both runs when a reply could answer either and lets the owner settle each', function (): void {
    ($this->publish)();
    $renewal = ($this->enroll)($this->renewal);
    $expansion = ($this->enroll)($this->expansion);
    ($this->sent)('thread-shared');
    $this->travel(1)->hours();

    ($this->reply)('thread-shared', ['subject' => 'Re: Your renewal offer']);

    $signal = ($this->replies)()->sole()->id;
    expect(($this->states)())->toBe(['match_needed', 'match_needed'])->and(($this->events)('replied'))->toBe(0);
    $this->actingAs(($this->teammate)());
    ($this->recipients)($renewal)->assertSee('Only the enrollment owner can say yes.')->assertSee('(subject hidden)')
        ->assertDontSee('Re: Your renewal offer')->assertDontSeeHtml('data-confirm-match')->assertSeeHtml('data-decline-match')
        ->call('confirmMatch', $renewal->id, $signal)->assertForbidden();
    ($this->decline)($expansion)->assertHasNoErrors()->assertDontSeeHtml('data-match');
    ($this->recipients)($expansion)->call('declineMatch', $expansion->id, $signal)->assertHasErrors('stale');
    $this->actingAs($this->owner);
    ($this->recipients)($renewal)->assertSee('Possible reply')->assertSee('Re: Your renewal offer')->assertSeeHtml('data-confirm-match')
        ->call('confirmMatch', $renewal->id, $signal)->assertHasNoErrors()->assertSee('Replied');
    ($this->recipients)($renewal)->call('confirmMatch', $renewal->id, $signal)->assertHasErrors('stale');

    expect(($this->states)())->toBe(['replied', 'waiting'])->and(($this->events)('replied'))->toBe(1)
        ->and($renewal->refresh()->ended_at)->not->toBeNull();
});

it('leaves a run alone for a colleague\'s mailbox, an earlier reply and a record link alone', function (): void {
    ($this->publish)();
    $linked = ($this->linked)($this->renewal, 'thread-renewal');
    $unlinked = ($this->enroll)($this->expansion);
    $theirs = ($this->mailbox)(($this->teammate)(), ['email_address' => 'tom@acme.test']);
    $this->travel(1)->hours();

    ($this->reply)('thread-renewal', ['account' => $theirs, 'to' => 'tom@acme.test']);
    ($this->reply)('thread-renewal', ['sent_at' => now()->subHours(2)]);

    expect(($this->states)())->toBe(['waiting', 'waiting'])
        ->and(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(0)
        ->and(DB::table('sequence_run_events')->whereIn('reason', ['replied', 'match'])->count())->toBe(0)
        ->and(Email::query()->where('direction', EmailDirection::INBOUND)->whereHas('people', fn ($people) => $people->whereKey($this->person->id))->count())->toBe(2)
        ->and($linked->refresh()->ended_at)->toBeNull()->and($unlinked->refresh()->ended_at)->toBeNull();
});

it('pauses for an out-of-office note and keeps running through a delivery delay', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->travel(1)->hours();

    ($this->reply)('thread-renewal', ['automatic' => FetchedEmailData::AUTOMATIC_REPORT, 'subject' => 'Delivery delayed: Your renewal offer',
        'report' => new DeliveryReport([['recipient' => 'lee@northwind.test', 'action' => 'delayed', 'status' => '4.4.7']])]);
    expect(($this->states)())->toBe(['waiting'])->and(($this->events)('delivery_delayed'))->toBe(1)->and(($this->events)('match'))->toBe(0);

    ($this->reply)('thread-renewal', ['automatic' => FetchedEmailData::AUTOMATIC_REPLY, 'subject' => 'Out of office']);
    expect(($this->states)())->toBe(['match_needed'])->and(($this->events)('replied'))->toBe(0);
    ($this->recipients)($enrollment)->assertSee('An automatic reply arrived')->assertSee('Out of office');

    $this->travel(1)->hours();
    ($this->reply)('thread-renewal', ['subject' => 'Re: Your renewal offer']);
    expect(($this->states)())->toBe(['replied'])->and(($this->events)('replied'))->toBe(1);
});

it('reads a reply the provider filed as bulk mail and still leaves a newsletter out', function (string $thread, string $state): void {
    ($this->publish)();
    ($this->linked)($this->renewal, $thread);
    $this->travel(1)->hours();
    $deliver = function (string $thread, string $from): void {
        $mail = ($this->mail)($thread, EmailDirection::INBOUND, ['bulk' => true, 'from' => $from]);
        $this->mock(MailServiceFactoryInterface::class)->shouldReceive('make->fetchMessage')->andReturn($mail);
        dispatch_sync(new StoreEmailJob($this->account, $mail->providerMessageId));
    };

    $deliver('thread-newsletter', 'news@northwind.test');
    expect(($this->states)())->toBe(['waiting'])->and(Email::query()->where('direction', EmailDirection::INBOUND)->exists())->toBeFalse();

    $deliver('thread-renewal', 'Lee@Northwind.test');
    expect(($this->states)())->toBe([$state])->and(Email::query()->where('direction', EmailDirection::INBOUND)->count())->toBe(1);
})->with([
    'a known conversation' => ['thread-renewal', 'replied'],
    'a conversation Outlook has not named yet' => [MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'abc', 'match_needed'],
]);

it('reads automatic mail from its headers and sender', function (array $headers, string $sender, ?string $automatic): void {
    expect(FetchedEmailData::automaticFrom($headers, $sender))->toBe($automatic);
})->with([
    'an automatic answer' => [['auto-submitted' => 'auto-replied'], 'lee@northwind.test', 'reply'],
    'a generated notice' => [['auto-submitted' => 'auto-generated; owner-email="lee@northwind.test"'], 'lee@northwind.test', 'reply'],
    'an auto reply precedence' => [['precedence' => ' Auto_Reply '], 'lee@northwind.test', 'reply'],
    'a delivery report' => [['content-type' => 'multipart/report; report-type=delivery-status'], 'lee@northwind.test', 'report'],
    'a mailer daemon' => [[], 'MAILER-DAEMON@northwind.test', 'report'],
    'a person' => [['auto-submitted' => 'no'], 'lee@northwind.test', null],
    'no headers' => [[], 'lee@northwind.test', null],
]);

it('never stops on a placeholder conversation and pauses until the owner decides', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'abc');
    $this->travel(1)->hours();

    ($this->reply)('conversation-1');

    expect(($this->states)())->toBe(['match_needed'])->and(($this->events)('replied'))->toBe(0);
    ($this->recipients)($enrollment)->assertSee('the conversation could not be confirmed');
});

it('links only email that the owner or the assignee of the step sent to the enrolled address', function (): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $teammate = ($this->teammate)();
    $theirs = ['account' => ($this->mailbox)($teammate, ['email_address' => 'tom@acme.test']), 'from' => 'tom@acme.test'];
    $this->travel(10)->minutes();

    ($this->sent)('thread-theirs', $theirs);
    ($this->sent)('thread-elsewhere', ['to' => 'someone@elsewhere.test']);
    expect(DB::table('sequence_run_messages')->count())->toBe(0)->and(($this->states)())->toBe(['open']);

    resolve(ReassignStep::class)->execute($this->owner, $enrollment->refresh(), $this->first, $teammate->id, 'reassign-1');
    $this->travel(10)->minutes();
    $sent = ($this->sent)('thread-assigned', $theirs);

    expect(DB::table('sequence_run_messages')->pluck('email_id')->all())->toBe([$sent->id])->and(($this->states)())->toBe(['waiting'])
        ->and(DB::table('sequence_run_events')->where('reason', 'sent')->sole()->actor_id)->toBe($teammate->id);
    ($this->recipients)($enrollment)->assertSee('Found in the Gmail of Tom Teammate. Sent Mon Jan 4, 2027 14:20.');
    $this->travel(1)->hours();

    ($this->reply)('thread-assigned', ['account' => $theirs['account'], 'to' => 'tom@acme.test']);

    expect(($this->states)())->toBe(['replied']);
});

it('hides a private reply from a teammate and still shows why the run ended', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->travel(1)->hours();
    $reply = ($this->reply)('thread-renewal', ['subject' => 'Re: confidential pricing']);
    Email::query()->update(['privacy_tier' => EmailPrivacyTier::PRIVATE]);

    $this->actingAs(($this->teammate)());
    ($this->recipients)($enrollment)->assertSee('Replied')->assertDontSee('confidential pricing')->assertDontSee('Your renewal offer')
        ->assertDontSee('(subject hidden)')->assertDontSee($this->account->email_address)
        ->assertSeeHtml('data-linked')->assertDontSeeHtml(Email::query()->where('direction', EmailDirection::OUTBOUND)->sole()->id);
    $this->actingAs($this->owner);
    ($this->recipients)($enrollment)->assertSee('Re: confidential pricing')->assertSee('Your renewal offer');
    expect($reply->refresh()->privacy_tier)->toBe(EmailPrivacyTier::PRIVATE);
});

it('ends a run for a newly confirmed meeting only when its sequence opted in', function (): void {
    ($this->publish)(['exit_on_meeting' => true]);
    $this->account->updateQuietly(['calendar_sync_cursor' => 'cursor-1', 'last_calendar_synced_at' => now()]);
    $enrollment = ($this->enroll)($this->renewal);
    $importing = ($this->mailbox)($this->owner, ['email_address' => 'importing@acme.test', 'calendar_sync_cursor' => null]);

    ($this->meet)(['id' => 'declined', 'response' => AttendeeResponseStatus::DECLINED]);
    ($this->meet)(['id' => 'tentative', 'status' => CalendarEventStatus::TENTATIVE]);
    ($this->meet)(['id' => 'past', 'starts_at' => now()->subDays(3)]);
    ($this->meet)(['id' => 'imported', 'account' => $importing]);
    ($this->meet)(['id' => 'theirs', 'account' => ($this->mailbox)(($this->teammate)(), ['calendar_sync_cursor' => 'cursor-2', 'last_calendar_synced_at' => now()])]);
    ($this->meet)(['id' => 'tentative']);
    expect(($this->states)())->toBe(['waiting'])->and(DB::table('sequence_signals')->count())->toBe(0);

    ($this->meet)(['id' => 'booked']);
    ($this->meet)(['id' => 'booked']);

    expect(($this->states)())->toBe(['meeting_booked'])->and(($this->events)('meeting_booked'))->toBe(1)
        ->and(DB::table('sequence_signals')->count())->toBe(1);
    ($this->recipients)($enrollment)->assertSee('Meeting booked')->assertSee('Renewal call');
});

it('ends a run for a meeting found while an expired calendar cursor rebuilds', function (): void {
    ($this->publish)(['exit_on_meeting' => true]);
    $this->account->updateQuietly(['calendar_sync_cursor' => null, 'last_calendar_synced_at' => now()->subMinutes(5)]);
    ($this->enroll)($this->renewal);

    ($this->meet)(['id' => 'booked']);

    expect(($this->states)())->toBe(['meeting_booked']);
});

it('keeps a run on a version that did not opt in and pauses two runs that could both own a meeting', function (): void {
    ($this->publish)();
    $this->account->updateQuietly(['calendar_sync_cursor' => 'cursor-1', 'last_calendar_synced_at' => now()]);
    ($this->enroll)($this->renewal);
    ($this->meet)(['id' => 'first']);
    expect(($this->states)())->toBe(['waiting']);

    $draft = resolve(SaveSequence::class)->execute($this->owner, $this->sequence, ['name' => 'Renewal follow-up', 'exit_on_meeting' => true, 'steps' => [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer'],
    ]], $this->sequence->revision);
    resolve(PublishSequence::class)->execute($this->owner, $draft, $draft->revision);
    $expansion = ($this->enroll)($this->expansion);
    ($this->enroll)(Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind services', 'contact_id' => $this->person->id]));

    ($this->meet)(['id' => 'second']);

    expect(($this->states)())->toBe(['waiting', 'match_needed', 'match_needed']);
    ($this->recipients)($expansion)->assertSee('Possible meeting')->assertSee('more than one run was open')
        ->call('confirmMatch', $expansion->id, DB::table('sequence_signals')->latest('id')->value('id'))->assertHasNoErrors()->assertSee('Meeting booked');
    expect(($this->states)())->toBe(['waiting', 'meeting_booked', 'match_needed']);
});

it('ends only the run that follows the opportunity when the board moves it to a chosen stage', function (): void {
    ($this->publish)(['exit_stages' => [($this->stage)('Closed Won')]]);
    $renewal = ($this->enroll)($this->renewal);
    $expansion = ($this->enroll)($this->expansion);

    ($this->move)($this->renewal, 'Negotiation/Review');
    expect(($this->states)())->toBe(['waiting', 'waiting'])->and(DB::table('sequence_signals')->count())->toBe(1);

    ($this->move)($this->renewal, 'Closed Won');
    $this->renewal->refresh()->update(['custom_attributes' => ['stage' => ($this->stage)('Closed Won')]]);

    expect(($this->states)())->toBe(['stage_reached', 'waiting'])->and(($this->events)('stage_reached'))->toBe(1)
        ->and(DB::table('sequence_signals')->count())->toBe(2)
        ->and(DB::table('sequence_signals')->latest('id')->value('actor_id'))->toBe($this->owner->id);
    ($this->recipients)($renewal)->assertSee('Stage reached')->assertSee('Closed Won');

    resolve(PauseRun::class)->execute($this->owner, $expansion, $this->first, 'Customer is away', 'pause-1');
    ($this->move)($this->expansion, 'Closed Won');
    expect(($this->states)())->toBe(['stage_reached', 'stage_reached'])->and($expansion->refresh()->ended_at)->not->toBeNull();
});

it('rolls a stage signal back with the change that caused it', function (): void {
    ($this->publish)(['exit_stages' => [($this->stage)('Closed Won')]]);
    ($this->enroll)($this->renewal);

    try {
        DB::transaction(function (): never {
            $this->renewal->update(['custom_attributes' => ['stage' => ($this->stage)('Closed Won')]]);

            throw new RuntimeException('Rolled back after the stage changed');
        });
    } catch (RuntimeException) {
    }

    expect(DB::table('sequence_signals')->count())->toBe(0)->and(($this->states)())->toBe(['waiting']);
});

it('handles a signal in the enrolled workspace after its owner switched and restores the worker', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->travel(1)->hours();
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    ($this->reply)('thread-renewal');
    Queue::assertPushed(ProcessSignalJob::class, 1);
    Queue::swap($queue);
    $other = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $workspace = $other->currentWorkspace;
    $workspace->users()->attach($this->owner, ['role' => 'viewer']);
    expect($this->owner->fresh()->switchWorkspace($workspace))->toBeTrue();
    $this->actingAs($other);
    Filament::setTenant($workspace);
    resolve(CurrentWorkspace::class)->set($workspace);
    $signal = SequenceSignal::query()->withoutGlobalScopes()->where('kind', SequenceSignal::REPLY)->sole();

    resolve(ProcessSignal::class)->execute($workspace->id, $signal->id);
    expect($signal->refresh()->processed_at)->toBeNull()->and($signal->attempts)->toBe(0);

    app()->call([new ProcessSignalJob($this->workspace->id, $signal->id), 'handle']);

    expect(auth()->user())->toBe($other)->and(resolve(CurrentWorkspace::class)->get())->toBe($workspace)
        ->and(Filament::getTenant())->toBe($workspace)->and($this->owner->fresh()->current_workspace_id)->toBe($workspace->id)
        ->and($signal->refresh()->processed_at)->not->toBeNull()->and($signal->attempts)->toBe(1);
    resolve(CurrentWorkspace::class)->within($this->workspace, function () use ($enrollment): void {
        expect($enrollment->refresh()->run->state)->toBe('replied')->and($enrollment->ended_at)->not->toBeNull();
    });
});

it('picks up a signal no worker finished, reports one that keeps failing once and still retries it hourly', function (): void {
    Exceptions::fake();
    ($this->publish)();
    ($this->linked)($this->renewal, 'thread-renewal');
    $this->travel(1)->hours();
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    ($this->reply)('thread-renewal');
    $pass = function (int $pushed): void {
        Queue::releaseUniqueJobLocks();
        $this->artisan('sequences:run-due')->assertSuccessful();
        Queue::assertPushed(ProcessSignalJob::class, $pushed);
    };

    $pass(1);
    $this->travel(2)->minutes();
    $pass(2);
    Exceptions::assertNothingReported();

    ($this->replies)()->update(['attempts' => SequenceSignal::MAX_ATTEMPTS, 'attempted_at' => now()]);
    $pass(3);
    $pass(3);
    $this->travel(59)->minutes();
    $pass(3);
    $this->travel(2)->minutes();
    $pass(4);
    Exceptions::assertReported(fn (SignalStalled $e): bool => str_contains($e->getMessage(), ($this->replies)()->sole()->id));
    Exceptions::assertReportedCount(1);

    Queue::swap($queue);
    $this->travel(61)->minutes();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect(($this->states)())->toBe(['replied'])->and(($this->events)('replied'))->toBe(1)
        ->and(DB::table('sequence_tasks')->whereNull('closed_at')->count())->toBe(0);
    $this->travelTo('2027-01-08 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::query()->count())->toBe(1)->and(($this->states)())->toBe(['replied']);
});

it('keeps a stop, a logged contact and a stage exit working with email sync off', function (): void {
    Feature::for(null)->deactivate(EmailIntegration::class);
    ($this->publish)(['exit_stages' => [($this->stage)('Closed Won')]]);
    $renewal = ($this->enroll)($this->renewal);
    $expansion = ($this->enroll)($this->expansion);
    $third = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind services', 'contact_id' => $this->person->id]);
    $services = ($this->enroll)($third);

    ($this->recipients)($renewal)->assertDontSeeHtml('data-linked-emails');
    livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])->assertSeeHtml('data-exit-stage')->assertDontSeeHtml('data-exit-meeting')
        ->assertDontSee('Recipient replies');
    resolve(StopRun::class)->execute($this->owner, $renewal, 'No longer needed', 'stop-1');
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(ResolveStep::class)->execute($this->owner, $expansion->refresh(), $this->first, new StepOutcome('sent', now()), 'sent-1');
    $this->travelTo('2027-01-06 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(RecordContact::class)->execute($this->owner, $expansion->refresh(), now(), 'contacted-1');
    ($this->move)($third, 'Closed Won');

    expect(($this->states)())->toBe(['stopped', 'contacted', 'stage_reached'])->and($services->refresh()->ended_at)->not->toBeNull();
});

it('ends a run from any state when somebody logs that they reached the person, on every surface', function (string $surface, string $state): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    if ($state !== 'waiting') {
        $this->artisan('sequences:run-due')->assertSuccessful();
    }
    if ($state === 'paused') {
        ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors();
    }
    if ($state === 'match_needed') {
        $this->travel(1)->minutes();
        ($this->out)();
    }
    $call = sequenceSurface($this, $this->owner, $surface);
    $run = $call('ListSequenceRuns', ['target_id' => $this->person->id]);
    expect($run)->id->toBe($enrollment->id)->state->toBe($state);

    $call('UpdateSequenceRun', ['records' => [[
        'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'request_id' => 'contacted-1',
        'command' => 'contacted', 'at' => '2027-01-04T14:00:00Z',
    ]]]);

    resolve(CurrentWorkspace::class)->set($this->workspace);
    expect(($this->states)())->toBe(['contacted'])
        ->and($enrollment->refresh()->ended_at)->not->toBeNull()
        ->and(($this->events)('contacted'))->toBe(1)
        ->and(Task::query()->listed()->count())->toBe(0);
})->with(['rest', 'mcp', 'chat'])->with(['waiting', 'open', 'paused', 'match_needed']);

it('stops every open run of a sequence once and leaves other sequences and ended runs alone', function (): void {
    ($this->publish)();
    $other = $this->sequence;
    $kept = ($this->enroll)($this->renewal);
    ($this->publish)();
    $running = ($this->enroll)($this->renewal);
    $ended = ($this->enroll)($this->expansion);
    resolve(RecordContact::class)->execute($this->owner, $ended, now(), 'contacted-1');

    resolve(StopAllRuns::class)->execute($this->owner, $this->sequence, 'We changed our prices');

    expect(array_map(static fn (Enrollment $row): string => $row->run->refresh()->state, [$kept, $running, $ended]))->toBe(['waiting', 'stopped', 'contacted'])
        ->and(DB::table('sequence_run_events')->where('reason', 'stopped')->sole())->toMatchObject(['run_id' => $running->run_id, 'detail' => 'We changed our prices']);

    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    expect(fn () => resolve(StopAllRuns::class)->execute($viewer, $other, 'No longer needed'))->toThrow(HttpException::class);
});

it('shows a run that needs a check the same way wherever its state is read', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->travel(1)->hours();
    ($this->reply)('thread-renewal', ['automatic' => FetchedEmailData::AUTOMATIC_REPLY]);

    $view = ($this->recipients)($enrollment);
    expect(sequenceStatusTotals($view))->toBe(['review' => 1]);
    $view->assertSeeHtml('data-total="review"')->assertSee('Needs a check')
        ->set('status', 'paused')->assertDontSee('Northwind renewal')
        ->set('status', 'review')->assertSee('Northwind renewal');
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->assertSeeInOrder(['Needs a check', __('sequences::progress.match_reply_automatic')]);

    $read = fn (): array => resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::RUNS, ['enrollment_id' => $enrollment->id])['data'][0];
    $run = $read();
    $update = fn (array $change): array => json_decode(resolve(UpdateSequenceRunTool::class)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [[
        'enrollment_id' => $enrollment->id, 'step_id' => $run['step_id'], 'revision' => $run['revision'], ...$change,
    ]]])), true);
    expect($run['state'])->toBe('match_needed')->and($run['match'])->toBe(['kind' => 'reply', 'reason' => 'automatic'])
        ->and($update(['command' => 'paused', 'reason' => 'Away']))->toHaveKey('error')
        ->and($update(['command' => 'sent', 'at' => '2027-01-04T15:00:00Z'])['error'])->toContain('needs a check', 'Recipients tab')
        ->and(PendingAction::count())->toBe(0)
        ->and($update(['command' => 'resumed', 'at' => '2027-01-06T10:00:00Z']))->toHaveKey('pending_action_id')
        ->and(collect(PendingAction::sole()->display_data['fields'])->pluck('value', 'label')->all())
        ->toMatchArray(['Possible reply' => 'Not confirmed. The run continues where it was.'])->not->toHaveKey('When');

    resolve(ResolveMatch::class)->execute($this->owner, $enrollment, DB::table('sequence_signals')->where('kind', 'reply')->sole()->id, 'confirm-1');
    $view = ($this->recipients)($enrollment);
    expect($read())->toMatchArray(['state' => 'replied', 'match' => null])->and(sequenceStatusTotals($view))->toBe(['finished' => 1]);
    $view->assertSeeHtml('data-total="replied"')->set('outcome', 'replied')->assertSee('Northwind renewal')
        ->set('outcome', 'stopped')->assertDontSee('Northwind renewal');
});

it('refuses a signal and an email of another workspace', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->travel(1)->hours();
    ($this->reply)('thread-renewal', ['automatic' => FetchedEmailData::AUTOMATIC_REPLY]);
    $other = User::factory()->withWorkspace()->create();
    $foreign = (string) Str::ulid();
    DB::table('sequence_signals')->insert([
        'id' => $foreign, 'workspace_id' => $other->currentWorkspace->id, 'kind' => 'reply', 'event_id' => 'elsewhere', 'source' => 'mailbox',
        'data' => '{}', 'occurred_at' => now(), 'created_at' => now(),
    ]);

    ($this->recipients)($enrollment)->call('confirmMatch', $enrollment->id, $foreign)->assertNotFound();
    $entry = (string) Str::ulid();
    DB::table('sequence_signals')->insert([
        'id' => $entry, 'workspace_id' => $this->workspace->id, 'kind' => 'entry', 'event_id' => 'created:opportunity:1', 'source' => 'web',
        'data' => '{}', 'occurred_at' => now(), 'created_at' => now(),
    ]);
    ($this->recipients)($enrollment)->call('confirmMatch', $enrollment->id, $entry)->assertNotFound();

    expect(($this->states)())->toBe(['match_needed']);
});

it('writes and reads the exit choices the same way outside the app', function (string $surface): void {
    $call = sequenceSurface($this, $this->owner, $surface);
    $won = ($this->stage)('Closed Won');

    $saved = $call('SaveSequence', ['records' => [['name' => 'Renewal follow-up', 'revision' => 0, 'exit_on_meeting' => true, 'exit_stages' => [$won],
        'steps' => [['kind' => 'email', 'title' => 'Send the offer']]]]], ['Recipient replies', 'Meeting booked', 'Opportunity stage: Closed Won']);
    $read = $call('GetSequence', ['sequence_id' => $saved['id']]);

    expect($read['draft'])->toMatchArray(['exit_on_meeting' => true, 'exit_stages' => [$won]])
        ->and(collect($read['exit_stage_options'])->firstWhere('id', $won))->toBe(['id' => $won, 'name' => 'Closed Won']);
})->with(['rest', 'mcp', 'chat']);

it('saves the exit choices from the settings view and refuses a stage of another workspace', function (): void {
    ($this->publish)();
    $won = ($this->stage)('Closed Won');
    $other = User::factory()->withWorkspace()->create();
    $foreign = array_key_first(resolve(StageOptionsQuery::class)->names($other->currentWorkspace));

    livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])
        ->assertSee('Recipient replies')->assertSee('Always on')->assertSeeHtml('data-exit-meeting')
        ->set('settings.exit_on_meeting', true)->set('settings.exit_stages', [$won])->call('saveDraft')->assertHasNoErrors()
        ->set('settings.exit_stages', [$won, $foreign])->call('saveDraft')->assertHasErrors();

    expect($this->sequence->refresh()->draft)->exitOnMeeting->toBeTrue()->exitStages->toBe([$won]);
});

it('ends the run once when an import moves the followed opportunity to a chosen stage', function (): void {
    ($this->publish)(['exit_stages' => [($this->stage)('Closed Won')]]);
    ($this->enroll)($this->renewal);
    ($this->enroll)($this->expansion);
    $this->user = $this->owner;
    $import = function (Opportunity $opportunity, string $stage): void {
        ImportExecutionFixture::readyStore($this, ['ID', 'Stage'], [
            ImportExecutionFixture::row(2, ['ID' => $opportunity->id, 'Stage' => $stage], ['match_action' => RowMatchAction::Update->value, 'matched_id' => $opportunity->id]),
        ], [ColumnData::toField(source: 'ID', target: 'id'), ColumnData::toField(source: 'Stage', target: 'custom_attributes_stage')], ImportEntityType::Opportunity);
        ImportExecutionFixture::run($this);
        ImportStore::delete($this->import->id);
    };

    $import($this->renewal, 'Closed Won');
    $import($this->renewal, 'Closed Won');
    $import($this->expansion, 'Negotiation/Review');
    $import($this->expansion, 'Negotiation/Review');

    expect(($this->states)())->toBe(['stage_reached', 'waiting'])->and(($this->events)('stage_reached'))->toBe(1)
        ->and(DB::table('sequence_signals')->orderBy('id')->pluck('source')->all())->toBe(['import', 'import']);
});

it('keeps the planned times of a waiting run and lets the worker pick up work that came due meanwhile', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(ResolveStep::class)->execute($this->owner, $enrollment->refresh(), $this->first, new StepOutcome('sent', now()), 'sent-1');
    $plan = fn (): array => [
        DB::table('sequence_runs')->where('id', $enrollment->run_id)->first(['state', 'wake_at', 'expected_event', 'step_id', 'attempts']),
        DB::table('sequence_step_runs')->where('run_id', $enrollment->run_id)->orderBy('id')->pluck('planned_at', 'step_id')->all(),
    ];
    $before = $plan();
    $this->travel(1)->hours();

    ($this->out)();
    $this->travelTo('2027-01-07 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['match_needed'])->and(Task::query()->count())->toBe(1);

    expect(($this->command)($enrollment, ['command' => 'resumed', 'at' => '2027-01-20T10:00:00Z']))->toMatchArray(['state' => 'waiting', 'match' => null])
        ->and($plan())->toEqual($before);
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['open'])->and(Task::query()->count())->toBe(2);
});

it('catches up with the reminder task when the note was not a reply', function (string $change, string $state): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travel(1)->hours();
    ($this->out)();
    resolve($change)->execute($this->owner, Task::sole());
    expect(($this->states)())->toBe(['match_needed']);

    ($this->decline)($enrollment)->assertHasNoErrors();

    expect(($this->states)())->toBe([$state])->and(($this->events)('resumed'))->toBe(1);
})->with(['completed' => [CompleteTask::class, 'waiting'], 'deleted' => [DeleteTask::class, 'paused']]);

it('expires a restored step by the date its task was moved to during the check', function (): void {
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer', 'policy' => 'expire'],
        ['id' => $this->second, 'kind' => 'task', 'title' => 'Call about the offer', 'gap' => 2],
    ]], 0);
    resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
    $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($enrollment->run->refresh()->wake_at->toDateTimeString())->toBe('2027-01-06 14:00:00');
    $this->travel(1)->hours();
    ($this->out)();
    resolve(UpdateTask::class)->execute($this->owner, Task::sole(), ['custom_attributes' => ['due_date' => '2027-01-05 15:00:00']]);

    ($this->decline)($enrollment)->assertHasNoErrors();

    expect(($this->states)())->toBe(['open'])->and($enrollment->run->refresh()->wake_at->toDateTimeString())->toBe('2027-01-07 15:00:00');
});

it('asks about a possible reply on a held step and leaves it held unless the owner confirms it', function (bool $confirmed): void {
    $this->renewal->update(['custom_attributes' => ['amount' => 100]]);
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Follow up', 'gap' => 2, 'subject' => 'Your offer', 'body' => '<p>The offer of {{opportunity.amount}} still stands.</p>'],
    ]], 0);
    resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
    $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(ResolveStep::class)->execute($this->owner, $enrollment->refresh(), $this->first, new StepOutcome('sent', now()), 'sent-1');
    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);
    $this->travelTo('2027-01-06 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['review_needed']);
    $held = DB::table('sequence_runs')->where('id', $enrollment->run_id)->first(['state', 'wake_at', 'expected_event', 'attempts']);

    ($this->out)();

    expect(($this->states)())->toBe(['match_needed'])->and(($this->events)('match'))->toBe(1);
    ($this->recipients)($enrollment)->assertSeeHtml('data-match')->assertDontSeeHtml('data-held-step')->assertSee('Out of office');
    if ($confirmed) {
        ($this->recipients)($enrollment)->call('confirmMatch', $enrollment->id, DB::table('sequence_signals')->where('kind', 'reply')->sole()->id)->assertHasNoErrors();
        expect(($this->states)())->toBe(['replied'])->and($enrollment->refresh()->ended_at)->not->toBeNull();

        return;
    }
    ($this->decline)($enrollment)->assertHasNoErrors();

    expect(($this->states)())->toBe(['review_needed'])
        ->and(DB::table('sequence_runs')->where('id', $enrollment->run_id)->first(['state', 'wake_at', 'expected_event', 'attempts']))->toEqual($held);
    ($this->recipients)($enrollment)->assertSeeHtml('data-held-step')->assertDontSeeHtml('data-match')->assertSee('$120.00')
        ->call('review', $enrollment->id, $this->second, $enrollment->refresh()->prepared[$this->second]['hold'])->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['open']);
})->with(['it was not a reply' => false, 'it was a reply' => true]);

it('keeps a person\'s own pause a pause after the check', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    resolve(PauseRun::class)->execute($this->owner, $enrollment, $this->first, 'Customer is away', 'pause-1');
    $this->travel(1)->hours();

    ($this->out)();

    expect(($this->states)())->toBe(['match_needed']);
    ($this->decline)($enrollment)->assertHasNoErrors();
    expect(($this->states)())->toBe(['paused']);
    ($this->controls)($enrollment)->assertSeeHtml('data-attempt-date')->call('apply', 'resumed')->assertHasErrors('date');
    resolve(ResumeRun::class)->execute($this->owner, $enrollment, $this->first, now()->addDay()->toImmutable(), 'resume-1');
    expect(($this->states)())->toBe(['waiting']);
});

it('asks on a run that still waits for approval and returns it to that approval', function (): void {
    ($this->publish)(['exit_on_meeting' => true]);
    $this->account->updateQuietly(['calendar_sync_cursor' => 'cursor-1', 'last_calendar_synced_at' => now()]);
    ($this->enroll)($this->renewal);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->expansion->id => 'opportunity'])
        ->call('recipient', $this->expansion->id, $this->person->id)->set("rows.{$this->expansion->id}.address", 'lee@northwind.test')->call('start')->assertHasNoErrors();
    $pending = Enrollment::query()->where('target_id', $this->expansion->id)->sole();
    expect(($this->states)())->toBe(['waiting', 'pending']);

    ($this->meet)(['id' => 'booked']);

    expect(($this->states)())->toBe(['match_needed', 'match_needed']);
    ($this->recipients)($pending)->assertSee('Does this meeting belong to this run?');
    ($this->decline)($pending)->assertHasNoErrors();
    expect(($this->states)())->toBe(['match_needed', 'pending']);
    ($this->recipients)($pending)->call('resolve', $pending->id, true)->assertHasNoErrors();
    expect(($this->states)())->toBe(['match_needed', 'waiting']);
});

it('publishes from the editor after a chosen exit stage was deleted', function (): void {
    $won = ($this->stage)('Closed Won');
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'exit_stages' => [$won], 'steps' => [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer'],
    ]], 0);
    CustomAttributeOption::query()->whereKey($won)->delete();

    livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])->assertSeeHtml('data-exit-stage-removed')->assertSet('changed', true)
        ->call('publish')->assertHasNoErrors()->assertDontSeeHtml('data-exit-stage-removed');

    expect($this->sequence->refresh()->publishedVersion?->definition->exitStages)->toBe([])->and($this->sequence->draft->exitStages)->toBe([]);
});

it('names the deleted exit stage when a publish is refused outside the app', function (string $surface): void {
    $won = ($this->stage)('Closed Won');
    $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'exit_stages' => [$won], 'steps' => [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer'],
    ]], 0);
    CustomAttributeOption::query()->whereKey($won)->delete();
    $input = ['records' => [['sequence_id' => $sequence->id, 'revision' => 1]]];

    $refusal = $surface === 'chat'
        ? resolve(PublishSequenceTool::class)->handle(new Request($input))
        : json_encode(sequenceSurface($this, $this->owner, $surface)('PublishSequence', $input), JSON_THROW_ON_ERROR);

    expect($refusal)->toContain($won, 'no longer exists')->and($sequence->refresh()->published_version_id)->toBeNull();
})->with(['rest', 'mcp', 'chat']);

it('still ends the run when closing its reminder task fails in an unexpected way', function (): void {
    Exceptions::fake();
    ($this->publish)();
    ($this->linked)($this->renewal, 'thread-renewal');
    $this->artisan('sequences:run-due')->assertSuccessful();
    SequenceTask::updating(static fn () => throw new RuntimeException('The reminder link could not be saved'));
    $this->travel(1)->hours();

    ($this->reply)('thread-renewal');

    expect(($this->states)())->toBe(['replied'])->and(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(0)
        ->and(DB::table('sequence_tasks')->where('cancellation_pending', true)->whereNotNull('closed_at')->count())->toBe(1);
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'The reminder link could not be saved');
});

it('reads no mail for a run once email sync is switched off', function (): void {
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    $this->travel(1)->hours();
    ($this->reply)('thread-renewal', ['subject' => 'Re: Your renewal offer']);
    Feature::for(null)->deactivate(EmailIntegration::class);
    $reads = 0;
    DB::listen(static function (QueryExecuted $query) use (&$reads): void {
        $reads += preg_match('/from "(emails|meetings)"/', $query->sql);
    });

    ($this->recipients)($enrollment)->assertSee('Replied')->assertDontSee('Your renewal offer')->assertDontSeeHtml('data-linked-emails');

    expect($reads)->toBe(0);
});

it('keeps a stored reply and its inline image when the queue cannot take the signal', function (): void {
    Storage::fake(EmailAttachment::disk());
    Exceptions::fake();
    ($this->publish)();
    ($this->linked)($this->renewal, 'thread-renewal');
    $this->travel(1)->hours();
    $connection = config('queue.default');
    config(['queue.default' => 'unreachable']);

    $reply = ($this->reply)('thread-renewal', ['attachments' => [[
        'filename' => 'logo.png', 'mime_type' => 'image/png', 'size' => 4, 'content_id' => 'logo', 'is_inline' => true, 'attachment_id' => 'att-1',
        'inline_data' => base64_encode('logo'),
    ]]]);

    config(['queue.default' => $connection]);
    expect(Storage::disk(EmailAttachment::disk())->exists($reply->attachments()->sole()->storage_path))->toBeTrue()
        ->and(($this->states)())->toBe(['waiting'])->and(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(1);
    Exceptions::assertReported(InvalidArgumentException::class);
    $this->travel(2)->minutes();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['replied']);
});

it('logs the open email step when the owner sends the email from Gmail, and the answer ends the run', function (): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['open']);
    $this->travel(15)->minutes();

    $sent = ($this->sent)('thread-renewal', ['sent_at' => now()->subMinutes(5)]);

    expect(($this->states)())->toBe(['waiting'])
        ->and(DB::table('sequence_run_events')->where('reason', 'sent')->sole()->occurred_at)->toBe('2027-01-04 14:10:00')
        ->and(DB::table('sequence_run_messages')->pluck('email_id')->all())->toBe([$sent->id])
        ->and(DB::table('sequence_tasks')->whereNull('closed_at')->count())->toBe(0)
        ->and(DB::table('sequence_step_runs')->where('run_id', $enrollment->run_id)->where('step_id', $this->second)->value('planned_at'))->toBe('2027-01-06 14:10:00');

    $this->travel(1)->hours();
    ($this->reply)('thread-renewal');

    expect(($this->states)())->toBe(['replied'])->and(($this->events)('replied'))->toBe(1);
});

it('logs the open email step when the owner sends the email from the Relaticle composer', function (string $provider): void {
    $outlook = $provider === 'outlook';
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('sendMessage')->andReturnUsing(static fn (array $data): array => [
        'provider_message_id' => $outlook ? MicrosoftGraphMailService::PENDING_MESSAGE_ID_PREFIX.'1' : 'gmail-1',
        'thread_id' => $outlook ? MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'1' : 'thread-renewal',
        'rfc_message_id' => $data['rfc_message_id'],
    ]);
    $this->mock(MailServiceFactoryInterface::class)->shouldReceive('make')->andReturn($service);
    ($this->publish)();
    ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travel(15)->minutes();

    $email = resolve(SendEmailAction::class)->execute($this->owner, [
        'connected_account_id' => $this->account->id, 'subject' => 'Your renewal offer', 'body_html' => '<p>Here is the offer.</p>',
        'to' => [['email' => 'lee@northwind.test', 'name' => null]], 'creation_source' => EmailCreationSource::COMPOSE,
    ]);
    $this->travel(1)->minutes();
    $this->artisan('email:dispatch-outbox')->assertSuccessful();

    expect($email->refresh()->status)->toBe(EmailStatus::SENT)->and(($this->states)())->toBe(['waiting'])
        ->and(DB::table('sequence_run_events')->where('reason', 'sent')->sole()->detail)->toBe($email->id);
    $this->travel(5)->minutes();

    ($this->reply)('thread-renewal');
    if ($outlook) {
        expect(($this->states)())->toBe(['match_needed']);
        ($this->sent)('thread-renewal', ['rfc' => $email->rfc_message_id, 'sent_at' => $email->sent_at]);
    }

    expect(($this->states)())->toBe(['replied'])->and(($this->events)('sent'))->toBe(1)->and(($this->events)('replied'))->toBe(1);
})->with(['gmail', 'outlook']);

it('logs the step and ends the run the same way whichever of the two emails is found first', function (bool $replyFirst): void {
    ($this->publish)();
    ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travel(1)->hours();
    $sent = fn (): Email => ($this->sent)('thread-renewal', ['sent_at' => now()->subMinutes(30)]);
    $reply = fn (): Email => ($this->reply)('thread-renewal');

    foreach ($replyFirst ? [$reply, $sent] : [$sent, $reply] as $find) {
        $find();
    }

    $counts = array_column(resolve(SequenceReportQuery::class)->forUser($this->owner, $this->sequence, [])['events'], 'events', 'key');
    expect(($this->states)())->toBe(['replied'])
        ->and(DB::table('sequence_run_events')->whereIn('reason', ['sent', 'linked', 'replied'])->orderBy('id')->get(['reason', 'step_id', 'occurred_at'])->map(static fn (stdClass $event): array => (array) $event)->all())->toBe([
            ['reason' => 'sent', 'step_id' => $this->first, 'occurred_at' => '2027-01-04 14:30:00'],
            ['reason' => 'replied', 'step_id' => $this->second, 'occurred_at' => '2027-01-04 15:00:00'],
        ])
        ->and([$counts['emails_sent'], $counts['replies']])->toBe([1, 1])
        ->and(DB::table('sequence_tasks')->where('cancellation_pending', true)->count())->toBe(0);
})->with(['reply first' => true, 'sent email first' => false]);

it('goes on with the next step after an email that did not end the run, whichever email is found first', function (bool $replyFirst, string $thread, array $state, string $until, string $planned): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travel(1)->hours();
    $sent = fn (): Email => ($this->sent)('thread-renewal', ['sent_at' => now()->subMinutes(30)]);
    $reply = fn (): Email => ($this->reply)($thread, $state);

    foreach ($replyFirst ? [$reply, $sent] : [$sent, $reply] as $find) {
        $find();
    }

    expect([$enrollment->run->refresh()->state, $enrollment->run->step_id, $enrollment->run->wake_at?->toDateTimeString()])->toBe(['paused', $this->second, $until])
        ->and([($this->events)('sent'), ($this->events)('linked')])->toBe([1, 0]);
    if ($enrollment->pendingSignal() !== null) {
        ($this->decline)($enrollment)->assertHasNoErrors();
    }
    $this->travelTo("$planned 14:45:00");
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travel(2)->minutes();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect(($this->states)())->toBe(['open'])->and(($this->events)('sent'))->toBe(1)
        ->and(DB::table('sequence_step_runs')->where('run_id', $enrollment->run_id)->where('step_id', $this->second)->value('planned_at'))->toStartWith($planned)
        ->and(DB::table('sequence_tasks')->orderBy('id')->get()->map(static fn (stdClass $link): array => [$link->step_id, $link->closed_at === null])->all())
        ->toBe([[$this->first, false], [$this->second, true]]);
})->with(['reply first' => true, 'sent email first' => false])->with([
    'a new email about something else' => ['thread-invoice', [], '2027-01-18 15:00:00', '2027-01-06'],
    'an automatic reply without a date' => ['thread-renewal', ['automatic' => FetchedEmailData::AUTOMATIC_REPLY], '2027-01-18 15:00:00', '2027-01-06'],
    'an absence that is over' => ['thread-renewal', ['automatic' => FetchedEmailData::AUTOMATIC_REPLY, 'body' => 'I am out of the office until January 11.'], '2027-01-12 00:00:00', '2027-01-12'],
]);

it('finishes a run whose last step the sent email was, also while a question is open', function (string $thread, string $state): void {
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer'],
    ]], 0);
    resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
    $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    $enrollment = ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travel(1)->hours();

    ($this->reply)($thread);
    expect(($this->states)())->toBe(['match_needed']);
    ($this->sent)('thread-renewal', ['sent_at' => now()->subMinutes(30)]);

    expect(($this->states)())->toBe([$state])->and(($this->events)('sent'))->toBe(1)->and($enrollment->refresh()->ended_at)->not->toBeNull();
})->with(['an answer to it' => ['thread-renewal', 'replied'], 'an email about something else' => ['thread-invoice', 'finished']]);

it('only links a sent email to a run that a person paused', function (bool $asked): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(PauseRun::class)->execute($this->owner, $enrollment, $this->first, 'Customer is away', 'pause-1');
    $this->travel(1)->hours();
    if ($asked) {
        ($this->reply)('thread-invoice');
    }

    ($this->sent)('thread-renewal', ['sent_at' => now()->subMinutes(30)]);

    expect(($this->states)())->toBe([$asked ? 'match_needed' : 'paused'])->and($enrollment->run->refresh()->step_id)->toBe($this->first)
        ->and([($this->events)('sent'), ($this->events)('linked')])->toBe([0, 1]);
})->with(['a pause' => false, 'a question on top of the pause' => true]);

it('links both runs and completes neither when two open runs share the address', function (): void {
    ($this->publish)();
    ($this->enroll)($this->renewal);
    ($this->enroll)($this->expansion);
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['open', 'open']);
    $this->travel(10)->minutes();

    ($this->sent)('thread-shared');

    expect(($this->states)())->toBe(['open', 'open'])->and(($this->events)('sent'))->toBe(0)
        ->and(DB::table('sequence_run_messages')->distinct()->count('run_id'))->toBe(2);

    $this->travel(1)->hours();
    ($this->reply)('thread-shared');

    expect(($this->states)())->toBe(['match_needed', 'match_needed'])->and(($this->events)('replied'))->toBe(0);
});

it('changes nothing for mail sent before the enrollment or found by a first import', function (): void {
    ($this->publish)();
    ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();

    ($this->sent)('thread-before', ['sent_at' => now()->subDay()]);
    ($this->reply)('thread-before', ['sent_at' => now()->subHours(3)]);
    $this->travel(2)->hours();
    $connected = ($this->mailbox)($this->owner, ['email_address' => 'second@acme.test']);
    ($this->sent)('thread-imported', ['account' => $connected, 'from' => 'second@acme.test', 'sent_at' => now()->subHour()]);
    ($this->reply)('thread-imported', ['account' => $connected, 'to' => 'second@acme.test', 'sent_at' => now()->subMinutes(30)]);

    expect(($this->states)())->toBe(['open'])->and(DB::table('sequence_run_messages')->count())->toBe(0)
        ->and(DB::table('sequence_run_events')->whereIn('reason', ['sent', 'linked', 'match', 'replied'])->count())->toBe(0);
});

it('pauses and asks when the person writes a new email, and ignores a newsletter and a colleague\'s mailbox', function (): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $theirs = ($this->mailbox)(($this->teammate)(), ['email_address' => 'tom@acme.test']);
    $this->travel(1)->hours();

    ($this->reply)('thread-theirs', ['account' => $theirs, 'to' => 'tom@acme.test', 'subject' => 'For Tom only']);
    ($this->reply)('thread-news', ['bulk' => true, 'subject' => 'Our winter newsletter']);

    expect(($this->states)())->toBe(['open'])->and(($this->events)('match'))->toBe(0);
    ($this->recipients)($enrollment)->assertDontSee('For Tom only')->assertDontSee('Our winter newsletter');

    ($this->reply)('thread-new', ['subject' => 'A quick question']);

    expect(($this->states)())->toBe(['match_needed'])->and(DB::table('sequence_run_events')->where('reason', 'match')->sole()->detail)->toBe('new_email')
        ->and(Task::query()->listed()->count())->toBe(0);
    ($this->recipients)($enrollment)->assertSee('A quick question')->assertSeeHtml('data-confirm-match');

    ($this->command)($enrollment, ['command' => 'resumed', 'at' => now()->toIso8601String()]);

    expect(($this->states)())->toBe(['open'])->and(Task::query()->listed()->count())->toBe(1);
});

it('leaves only the menu under an open question, and shows a viewer no answer', function (): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    ($this->reply)('thread-new');

    livewire(StepControls::class, ['enrollmentId' => $enrollment->id, 'progress' => true])
        ->assertDontSeeHtml('data-resume-run')->assertDontSeeHtml('data-contact-made')->assertSeeHtml('data-stop-run');
    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($viewer);
    ($this->recipients)($enrollment)->assertSeeHtml('data-match')->assertDontSeeHtml('data-confirm-match')->assertDontSeeHtml('data-decline-match')
        ->call('declineMatch', $enrollment->id, (string) $enrollment->refresh()->pendingSignal())->assertForbidden();
});

it('lets a run owner who can only view the sequence answer :dataset', function (string $answer, string $state): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    ($this->reply)('thread-new');
    $teammate = ($this->teammate)();
    $enrollment->update(['owner_id' => $teammate->id]);
    $this->sequence->update(['access' => SequenceAccess::View]);
    $this->actingAs($teammate);

    ($this->recipients)($enrollment)->assertSeeHtml('data-confirm-match')->assertSeeHtml('data-decline-match')
        ->call($answer, $enrollment->id, (string) $enrollment->refresh()->pendingSignal())->assertHasNoErrors()->assertOk();

    expect(($this->states)())->toBe([$state]);
})->with(['Yes' => ['confirmMatch', 'replied'], 'No' => ['declineMatch', 'waiting']]);

it('asks again in a conversation the owner said was not about the sequence, and still ends on a reply to the sequence', function (): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    ($this->sent)('thread-renewal');
    $this->travel(1)->hours();
    ($this->reply)('thread-invoice');
    ($this->command)($enrollment, ['command' => 'resumed', 'at' => now()->toIso8601String()]);
    expect(($this->states)())->toBe(['waiting']);
    $this->travel(1)->hours();
    ($this->sent)('thread-invoice');
    $this->travel(1)->hours();

    ($this->reply)('thread-invoice');

    expect(($this->states)())->toBe(['match_needed'])->and(($this->events)('replied'))->toBe(0);
    ($this->command)($enrollment, ['command' => 'resumed', 'at' => now()->toIso8601String()]);
    $this->travel(1)->hours();

    ($this->reply)('thread-renewal');

    expect(($this->states)())->toBe(['replied'])->and(($this->events)('replied'))->toBe(1);
});

it('ends an unanswered question after 14 days, and never ends a run that a person paused', function (): void {
    ($this->publish)();
    ($this->enroll)($this->renewal);
    $paused = ($this->enroll)($this->expansion);
    resolve(PauseRun::class)->execute($this->owner, $paused, $this->first, 'Customer is away', 'pause-1');
    ($this->reply)('thread-new');
    expect(($this->states)())->toBe(['match_needed', 'match_needed']);

    $this->travelTo('2027-01-18 13:59:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['match_needed', 'match_needed']);
    $this->travelTo('2027-01-18 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect(($this->states)())->toBe(['finished', 'match_needed'])->and(($this->events)('unanswered'))->toBe(1);
    $this->travel(90)->days();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['finished', 'match_needed'])->and($paused->refresh()->ended_at)->toBeNull();
});

it('resumes the day after the return date in an automatic reply', function (string $body): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    ($this->sent)('thread-renewal');
    $this->travel(1)->hours();

    ($this->out)(['body' => $body]);

    expect(($this->states)())->toBe(['paused'])->and(($this->events)('match'))->toBe(0);
    $this->travelTo('2027-01-11 23:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(($this->states)())->toBe(['paused']);

    $this->travelTo('2027-01-12 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travel(1)->minutes();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect(($this->states)())->toBe(['open'])
        ->and(DB::table('sequence_step_runs')->where('run_id', $enrollment->run_id)->where('step_id', $this->first)->value('planned_at'))->toStartWith('2027-01-12');
})->with([
    'until a month and day' => 'I am out of the office until January 11 and have limited access to email.',
    'back on a day and month' => 'Thank you for your email. I will be back in the office on Monday, 11 January 2027.',
    'a range' => "I am on vacation from January 4 to\nJan 11. For urgent matters write to Bob.",
    'a quoted email with a later date' => "I return on January 11th.\n\nOn Mon, Jan 4, 2027 at 2:00 PM Olivia <olivia@acme.test> wrote:\n> The offer is valid until January 29.",
]);

it('asks about an automatic reply without a usable return date', function (string $body): void {
    ($this->publish)();
    ($this->enroll)($this->renewal);
    ($this->sent)('thread-renewal');
    $this->travel(1)->hours();

    ($this->out)(['body' => $body]);

    expect(($this->states)())->toBe(['match_needed'])
        ->and(DB::table('sequence_run_events')->where('reason', 'match')->sole()->detail)->toBe('automatic');
})->with([
    'no date' => 'I am out of the office and will answer when I return.',
    'a date in the past' => 'I am out of the office until January 3.',
    'sixty days away' => 'I am on parental leave until March 5.',
    'another language' => 'Ich bin bis 11. Januar nicht im Haus.',
    'only a start date' => 'I left the company on January 11.',
]);

it('counts a reply on day 14 after the run finished and ignores one on day 15', function (int $days, string $state): void {
    ($this->publish)();
    $enrollment = ($this->enroll)($this->renewal);
    $this->artisan('sequences:run-due')->assertSuccessful();
    ($this->sent)('thread-renewal');
    $this->travelTo('2027-01-06 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(ResolveStep::class)->execute($this->owner, $enrollment->refresh(), $this->second, new StepOutcome('completed', now()), 'done-1');
    $ended = $enrollment->refresh()->ended_at;
    expect(($this->states)())->toBe(['finished']);
    $this->travel($days)->days();

    ($this->reply)('thread-renewal');

    expect(($this->states)())->toBe([$state])->and(($this->events)('replied'))->toBe($state === 'replied' ? 1 : 0)
        ->and($enrollment->refresh()->ended_at->equalTo($ended))->toBeTrue()
        ->and(DB::table('sequence_tasks')->whereNull('closed_at')->count())->toBe(0);
})->with(['day 14' => [14, 'replied'], 'day 15' => [15, 'finished']]);

it('tells only the run owner in the Inbox that the person answered, also after the run finished', function (bool $late): void {
    $this->workspace->users()->attach(User::factory()->create(['current_workspace_id' => $this->workspace->id]), ['role' => 'admin']);
    ($this->publish)();
    $enrollment = ($this->linked)($this->renewal, 'thread-renewal');
    if ($late) {
        $enrollment->end('finished');
    }
    $this->travel(1)->hours();
    DB::table('notifications')->delete();

    ($this->reply)('thread-renewal');
    ($this->reply)('thread-renewal');

    $row = DB::table('notifications')->sole();
    expect([$row->notifiable_id, $row->workspace_id])->toBe([$this->owner->id, $this->workspace->id])->and(($this->states)())->toBe(['replied']);
    livewire(AppDatabaseNotifications::class)->assertSee('Lee Park replied')->assertSee('Renewal follow-up')->assertSeeHtml('enrollment='.$enrollment->id);
})->with(['while it runs' => false, 'after it finished' => true]);
