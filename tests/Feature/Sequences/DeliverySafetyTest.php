<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\Sequences\EnrollRecordsTool;
use Relaticle\Chat\Tools\Sequences\ListSequenceRunsTool;
use Relaticle\EmailIntegration\Actions\ConfirmInboundCheck;
use Relaticle\EmailIntegration\Actions\ConnectAccountAction;
use Relaticle\EmailIntegration\Actions\DisconnectConnectedAccountAction;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Actions\StartMailboxHistoryImportAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Actions\UpdateConnectedAccountSettingsAction;
use Relaticle\EmailIntegration\Data\ConnectAccountData;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\MailBackfillPage;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Enums\MailboxImportPass;
use Relaticle\EmailIntegration\Exceptions\MailHistoryExpired;
use Relaticle\EmailIntegration\Exceptions\MailMessageUnresolved;
use Relaticle\EmailIntegration\Jobs\IncrementalEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\InitialEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\RelinkMailboxHistoryJob;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\Sequences\Actions\AddSuppression;
use Relaticle\Sequences\Actions\CheckDelivery;
use Relaticle\Sequences\Actions\LiftSuppression;
use Relaticle\Sequences\Actions\OptOutRun;
use Relaticle\Sequences\Actions\PrepareStep;
use Relaticle\Sequences\Actions\ProcessDeliveryReport;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Data\ReplyDetection;
use Relaticle\Sequences\Exceptions\AddressSetChanged;
use Relaticle\Sequences\Http\Controllers\UnsubscribeController;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Livewire\Suppressions;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Queries\DeliveryQuery;

mutates(CheckDelivery::class, SuppressAddress::class, AddSuppression::class, LiftSuppression::class, OptOutRun::class, ProcessDeliveryReport::class,
    DeliveryQuery::class, ReplyDetection::class, UnsubscribeController::class, UnsubscribeLink::class, InboundCoverage::class, ConfirmInboundCheck::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->as = function (User $user): User {
        auth()->forgetGuards();
        $this->actingAs($user);
        Filament::setTenant($user->currentWorkspace);

        return $user;
    };
    ($this->as)($this->owner);
    $this->member = function (WorkspaceRole $role, string $name): User {
        $member = User::factory()->create(['name' => $name, 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
        $this->workspace->users()->attach($member, ['role' => $role->value]);

        return $member;
    };
    $this->mailbox = fn (User $user, array $state = []): ConnectedAccount => ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'email_address' => Str::slug($user->name).'@acme.test',
        'sync_cursor' => 'old-cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(), ...$state,
    ])->refresh());
    $this->account = ($this->mailbox)($this->owner);
    $this->auto = (string) Str::ulid();
    $this->manual = (string) Str::ulid();
    $this->steps = fn (array $order = ['auto', 'manual'], array $auto = []): array => array_map(fn (string $key): array => [
        'auto' => ['id' => $this->auto, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => '<p>Hello, the offer is attached.</p>', ...$auto],
        'manual' => ['id' => $this->manual, 'kind' => 'email', 'title' => 'Write a personal note', 'subject' => 'A personal note', 'body' => '<p>Hello again.</p>'],
    ][$key] + ['gap' => $key === $order[0] ? 0 : 2], $order);
    $this->publish = function (?array $steps = null): Sequence {
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => $steps ?? ($this->steps)()], 0);
        resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);

        return $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    };
    $this->editor = fn (): Testable => livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id]);
    $this->activate = function (): Testable {
        $editor = ($this->editor)();

        return $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
    };
    $this->consent = fn (ConnectedAccount $mailbox): Testable => ($this->editor)()->call('consent', $mailbox->id)->assertHasNoErrors();
    $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
    $this->renewal = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $this->person->id]);
    $this->expansion = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind expansion', 'contact_id' => $this->person->id]);
    $this->dialog = fn (Opportunity $opportunity): Testable => livewire(EnrollRecords::class)
        ->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'])
        ->call('recipient', $opportunity->id, $this->person->id)->set("rows.$opportunity->id.address", 'lee@northwind.test');
    $this->preview = fn (Opportunity $opportunity): object => ($this->dialog)($opportunity)->viewData('previews')[$opportunity->id];
    $this->enroll = function (Opportunity $opportunity): Enrollment {
        ($this->dialog)($opportunity)->call('start')->assertHasNoErrors();
        $enrollment = Enrollment::query()->where('target_id', $opportunity->id)->sole();
        if ($enrollment->run->state === 'pending') {
            livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])->call('resolve', $enrollment->id, true)->assertHasNoErrors();
        }

        return $enrollment->refresh();
    };
    $this->ready = function (?array $steps = null): Enrollment {
        ($this->publish)($steps);
        ($this->activate)();
        ($this->consent)($this->account);

        return ($this->enroll)($this->renewal);
    };
    $this->due = fn () => $this->artisan('sequences:run-due')->assertSuccessful();
    $this->recipients = fn (Enrollment $row): Testable => livewire(Recipients::class, ['sequenceId' => $row->sequence_id, 'enrollment' => $row->id]);
    $this->run = function (Enrollment $row): array {
        ($this->as)($this->owner);
        $this->withoutToken();

        return ($this->recipients)($row)->viewData('progress') + [
            'row' => DB::table('sequence_runs')->where('id', $row->run_id)->first(),
            'progress' => Enrollment::query()->with('run')->findOrFail($row->id)->progressState(),
        ];
    };
    $this->held = fn (Enrollment $row): ?string => ($this->run)($row)['automation'];
    $this->progress = fn (Enrollment $row): string => ($this->run)($row)['progress'];
    $this->retry = fn (Enrollment $row): Testable => ($this->recipients)($row)
        ->call('retry', $row->id, DB::table('sequence_runs')->where('id', $row->run_id)->value('step_id'), DB::table('sequence_runs')->where('id', $row->run_id)->value('expected_event'));
    $this->again = function (Enrollment $row): ?string {
        ($this->retry)($row)->assertHasNoErrors();
        ($this->due)();

        return ($this->held)($row);
    };
    $this->effects = fn (): array => [Task::query()->count(), DB::table('emails')->count(), DB::table('sequence_tasks')->count(), DB::table('sequence_run_events')->count()];
    $this->sync = function (ConnectedAccount $account, array $ids = []): void {
        $cursor = (string) $account->refresh()->sync_cursor;
        syncDeltaOf($account, $ids, $cursor, $ids === [] ? 'cursor-'.Str::random(6) : $cursor);
    };
    $this->mail = fn (string $thread, EmailDirection $direction, array $state = []): FetchedEmailData => new FetchedEmailData(
        providerMessageId: $state['id'] ?? (string) Str::ulid(), rfcMessageId: '<'.Str::ulid().'@mail.test>', threadId: $thread, inReplyTo: null,
        subject: $state['subject'] ?? 'Your renewal offer', snippet: 'Thanks, let us talk.', sentAt: $state['sent_at'] ?? now(), direction: $direction,
        folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false,
        bodyText: 'Thanks, let us talk.', bodyHtml: null,
        participants: [
            ['email_address' => $state['from'] ?? ($direction === EmailDirection::OUTBOUND ? $this->account->email_address : 'Lee@Northwind.test'), 'name' => null, 'role' => 'from'],
            ['email_address' => $direction === EmailDirection::OUTBOUND ? 'lee@northwind.test' : $this->account->email_address, 'name' => null, 'role' => 'to'],
        ],
        attachments: [], automatic: $state['automatic'] ?? null, report: $state['report'] ?? null,
    );
    $this->store = fn (FetchedEmailData $data): Email => resolve(StoreEmailAction::class)->execute($this->account, $data);
    $this->linked = function (Enrollment $row, string $thread, array $state = []): Email {
        $sent = ($this->store)(($this->mail)($thread, EmailDirection::OUTBOUND, $state));
        ($this->recipients)($row)->call('link', $row->id, $sent->id)->assertHasNoErrors();

        return $sent;
    };
    $this->report = fn (string $thread, ?array $recipients): Email => ($this->store)(($this->mail)($thread, EmailDirection::INBOUND, [
        'from' => 'mailer-daemon@googlemail.com', 'subject' => 'Delivery Status Notification (Failure)',
        'automatic' => FetchedEmailData::AUTOMATIC_REPORT, 'report' => $recipients === null ? null : new DeliveryReport($recipients),
    ]));
    $this->suppress = fn (string $address = 'lee@northwind.test') => resolve(SuppressAddress::class)->execute($this->workspace, $address, SequenceSuppression::UNSUBSCRIBED, 'test:'.Str::ulid());
    $this->suppressions = fn (): Collection => DB::table('sequence_suppressions')->where('workspace_id', $this->workspace->id)->get();
    $this->token = fn (string $address = 'lee@northwind.test'): string => Str::afterLast(UnsubscribeLink::for($this->workspace, $address), '/');
    $this->record = fn (Opportunity $opportunity): array => [
        'sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $opportunity->id,
        'recipient_id' => $this->person->id, 'address' => 'lee@northwind.test',
    ];
    $this->command = fn (Enrollment $row, string $command, array $extra = []): array => [
        'enrollment_id' => $row->id, 'step_id' => DB::table('sequence_runs')->where('id', $row->run_id)->value('step_id'),
        'revision' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->count(), 'command' => $command, ...$extra,
    ];
    $this->surface = function (string $surface, string $tool, array $record): array {
        if ($surface === 'assistant') {
            $result = json_decode(resolve("Relaticle\\Chat\\Tools\\Sequences\\{$tool}Tool")->handle(new Request(['records' => [$record]])), true, flags: JSON_THROW_ON_ERROR);
            if (! isset($result['pending_action_id'])) {
                return $result['data'][0] ?? $result;
            }
            livewire(ProposalCard::class)->call('setActive', $result['pending_action_id'])->call('createCurrent')->assertHasNoErrors();

            return PendingAction::findOrFail($result['pending_action_id'])->result_data;
        }
        $this->withToken($this->owner->createToken('Desk agent', ['read', 'create', 'update', 'email:send'])->plainTextToken);
        auth()->forgetGuards();
        $record += $tool === 'PreviewEnrollment' ? [] : ['request_id' => (string) Str::ulid()];
        if ($surface === 'mcp') {
            return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => Str::kebab($tool).'-tool', 'arguments' => ['records' => [$record]]],
            ])->assertOk()->assertJsonMissingPath('error')->json('result.structuredContent.data.0');
        }
        [$method, $path] = match ($tool) {
            'PreviewEnrollment' => ['POST', '/preview'], 'EnrollRecords' => ['POST', '/enroll'], 'UpdateSequenceRun' => ['PATCH', '/runs'],
        };

        return $this->json($method, '/api/v1/sequences'.$path, ['records' => [$record]])->assertOk()->json('data.0');
    };
    $this->seen = fn (): ?string => collect(($this->editor)()->viewData('authority')['senders'])->firstWhere('mailbox_id', $this->account->id)['detection']['seen'];
    $this->confirm = fn (): Testable => ($this->editor)()->call('confirmMailbox', $this->account->id, ($this->seen)());
    $this->listing = function (?string $token, ?string $next, ?string $cursor, array $ids = [], MailboxImportPass $pass = MailboxImportPass::Full): void {
        $account = $this->account->refresh();
        $service = Mockery::mock(MailServiceInterface::class);
        $service->shouldReceive('initialBackfill')->once()->andReturn(new MailBackfillPage(messageIds: collect($ids), nextPageToken: $next, cursor: $cursor));
        $factory = Mockery::mock(MailServiceFactoryInterface::class);
        $factory->shouldReceive('make')->andReturn($service);
        $job = new InitialEmailSyncJob($account, $token, $token === null ? null : $account->sync_cursor, $account->history_import_batch_id);
        app()->call([$job->forPass($pass), 'handle'], ['mailFactory' => $factory]);
    };
    $this->list = function (Enrollment $row, string $surface): array {
        if ($surface === 'assistant') {
            ($this->as)($this->owner);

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
    $this->locks = function (Closure $run): array {
        $log = [];
        $listening = true;
        DB::listen(function (QueryExecuted $query) use (&$log, &$listening): void {
            if ($listening) {
                $log[] = $query->sql.' '.implode(' ', array_map(strval(...), array_filter($query->bindings, is_scalar(...))));
            }
        });
        $run();
        $listening = false;
        $first = static fn (Closure $match): ?int => array_key_first(array_filter($log, $match));

        return [
            'key' => $first(fn (string $sql): bool => str_contains($sql, 'pg_advisory_xact_lock') && str_contains($sql, "outreach:{$this->workspace->id}:address:lee@northwind.test")),
            'rows' => $first(static fn (string $sql): bool => str_contains($sql, '"sequence_enrollments"') && str_contains($sql, 'for update')),
        ];
    };
    $this->queries = function (Closure $run): Collection {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->pluck('query');
    };
});

it('holds on a fresh failed batch', function (): void {
    Bus::fake();
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $this->travel(3)->minutes();

    syncDeltaOf($this->account, ['M1', 'M2']);
    failStoringMessage($this->account, 'M2', syncs: 1);
    completeIncrementalEmailBatch(failedJobs: 1);

    $mailbox = $this->account->refresh();
    expect($mailbox->last_synced_at->equalTo(now()))->toBeTrue()
        ->and($mailbox->inbound_covered_at->toDateTimeString())->toBe('2027-01-04 09:00:00');
    $preview = ($this->preview)($this->renewal);
    expect($preview->disposition())->toBe('review')
        ->and($preview->reasons)->toBe([__('sequences::authority.sync_failed_items')]);
    ($this->dialog)($this->renewal)->call('start');
    expect(Enrollment::query()->count())->toBe(0);

    $this->travel(5)->minutes();
    syncDeltaOf($this->account, ['M3']);
    completeIncrementalEmailBatch();
    expect(($this->preview)($this->renewal)->reasons)->toBe([__('sequences::authority.sync_failed_items')]);

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchMessage')->with('M2')->andReturn(($this->mail)('thread-other', EmailDirection::INBOUND, ['id' => 'M2', 'from' => 'someone@elsewhere.test']));
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    (new StoreEmailJob($this->account->refresh(), 'M2'))->handle($factory, resolve(StoreEmailAction::class));

    $recovered = ($this->preview)($this->renewal);
    expect($recovered->reasons)->toBe([])
        ->and($recovered->disposition())->toBe('start');
    expect(($this->enroll)($this->renewal)->run->state)->toBe('waiting');
});

it('shows a reply waiting for the owner as the reason a new start needs review', function (): void {
    $first = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->linked)($first, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    ($this->store)(($this->mail)('thread-renewal', EmailDirection::INBOUND, ['automatic' => FetchedEmailData::AUTOMATIC_REPLY, 'subject' => 'Out of office']));
    expect(($this->run)($first)['progress'])->toBe('match_needed');

    $preview = ($this->preview)($this->expansion);

    expect($preview->disposition())->toBe('review')
        ->and($preview->reasons)->toBe([__('sequences::authority.reply_check')]);
    ($this->dialog)($this->expansion)->call('start');
    expect(Enrollment::query()->count())->toBe(1);
});

it('lets a step through while coverage is under ten minutes old and waits from ten minutes on', function (int $seconds, string $wait, int $queued): void {
    $enrollment = ($this->ready)();
    $before = ($this->effects)();
    $this->account->update(['inbound_covered_at' => now()->subSeconds($seconds)]);

    ($this->due)();

    $run = ($this->run)($enrollment);
    expect([$run['automation'], $run['wait'], $run['row']->state])->toBe([null, $wait, 'waiting'])
        ->and(DB::table('emails')->where('status', EmailStatus::QUEUED)->count())->toBe($queued)
        ->and(($this->effects)() === $before)->toBe($queued === 0);
})->with([
    '9 minutes 59 seconds' => [599, 'outbox', 1],
    '10 minutes' => [600, 'sync_stale', 0],
]);

it('rechecks a waiting step once a minute and writes nothing until the mailbox has synced', function (): void {
    $enrollment = ($this->ready)();
    $this->account->update(['inbound_covered_at' => now()->subMinutes(30)]);
    $before = ($this->effects)();

    ($this->due)();
    $first = ($this->run)($enrollment)['row'];
    ($this->due)();
    $this->travel(59)->seconds();
    ($this->due)();
    expect(($this->run)($enrollment)['row'])->toEqual($first)
        ->and($first->wake_at)->toBe('2027-01-04 09:01:00');

    $this->travel(1)->seconds();
    ($this->due)();
    $second = ($this->run)($enrollment);
    expect($second['row']->wake_at)->toBe('2027-01-04 09:02:00')
        ->and([$second['row']->state, $second['progress'], $second['wait']])->toBe(['waiting', 'waiting', 'sync_stale'])
        ->and(($this->effects)())->toBe($before);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.wait_sync_stale'));

    ($this->sync)($this->account);
    $this->travel(1)->minutes();
    ($this->due)();

    expect(($this->progress)($enrollment))->toBe('queued')
        ->and(DB::table('sequence_run_events')->where('reason', 'blocked')->count())->toBe(0)
        ->and(DB::table('emails')->where('status', EmailStatus::QUEUED)->count())->toBe(1);
});

it('holds an unattended step on each known gap with its own reason and releases it after recovery', function (string $gap, string $reason, string $recovery): void {
    Bus::fake([StoreEmailJob::class]);
    $enrollment = ($this->ready)();
    $before = ($this->effects)();

    match ($gap) {
        'given up' => (function (): void {
            failStoringMessage($this->account, 'POISON', syncs: 3);
            $this->travel(25)->hours();
            syncDeltaOf($this->account, ['POISON'], to: 'old-cursor');
        })->call($this),
        'incoming off' => resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account, ['sync_inbox' => false, 'sync_sent' => true]),
        'was off' => (function (): void {
            resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account, ['sync_inbox' => false, 'sync_sent' => true]);
            resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account->refresh(), ['sync_inbox' => true, 'sync_sent' => true]);
        })->call($this),
        'importing' => $this->account->update(['sync_cursor' => null]),
        'expired history' => $this->account->update(['inbound_gap_reason' => InboundCoverage::HISTORY_EXPIRED, 'inbound_gap_at' => now()]),
    };
    ($this->due)();

    expect(($this->held)($enrollment))->toBe($reason)
        ->and(($this->effects)())->toBe([0, 0, 0, $before[3] + 1])
        ->and(($this->preview)($this->expansion)->reasons)->toContain(__("sequences::authority.$reason"));
    ($this->recipients)($enrollment)->assertSee(__("sequences::authority.$reason"))->assertSeeHtml('data-recovery="'.$recovery.'"');
    expect(($this->again)($enrollment))->toBe($reason);

    match ($recovery) {
        'confirm' => ($this->confirm)()->assertHasNoErrors(),
        'sync_on' => resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account->refresh(), ['sync_inbox' => true, 'sync_sent' => true]),
        'wait' => $this->account->update(['sync_cursor' => 'old-cursor']),
    };
    if ($gap === 'incoming off') {
        expect(($this->again)($enrollment))->toBe('sync_inbound_was_off');
        ($this->confirm)()->assertHasNoErrors();
    }
    $this->account->refresh()->update(['inbound_covered_at' => now()]);

    expect(($this->again)($enrollment))->toBeNull()
        ->and(($this->progress)($enrollment))->toBe('queued');
    $checked = $this->account->refresh();
    expect($recovery === 'confirm' || $gap === 'incoming off' ? [$checked->inbound_checked_by, $checked->inbound_checked_at?->equalTo(now())] : [null, null])
        ->toBe($recovery === 'confirm' || $gap === 'incoming off' ? [$this->owner->id, true] : [null, null]);
})->with([
    'an item the sync gave up on' => ['given up', 'sync_skipped_items', 'confirm'],
    'incoming sync switched off' => ['incoming off', 'sync_inbound_off', 'sync_on'],
    'incoming sync that was off for a while' => ['was off', 'sync_inbound_was_off', 'confirm'],
    'an import still running' => ['importing', 'sync_importing', 'wait'],
    'an expired history' => ['expired history', 'sync_history_expired', 'confirm'],
]);

it('records a gap when the history expired and holds until the new import has finished and the owner has checked', function (string $provider): void {
    Queue::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class]);
    $this->account->update(['provider' => $provider]);
    $enrollment = ($this->ready)();
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->andThrow(MailHistoryExpired::forAccount($this->account->id));
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    (new IncrementalEmailSyncJob($this->account->refresh()))->handle($factory);
    ($this->due)();

    expect($this->account->refresh()->sync_cursor)->toBeNull()
        ->and(($this->held)($enrollment))->toBe('sync_importing');

    if ($provider === 'azure') {
        ($this->listing)(null, null, 'fresh-cursor', pass: MailboxImportPass::Recent);
        $this->travel(5)->minutes();
        syncDeltaOf($this->account->refresh(), [], 'fresh-cursor', 'fresh-cursor');
        expect(($this->again)($enrollment))->toBe('sync_importing');
    }
    ($this->listing)(null, null, 'fresh-cursor');
    $this->travel(5)->minutes();
    syncDeltaOf($this->account->refresh(), [], 'fresh-cursor', 'next-cursor');

    expect(($this->again)($enrollment))->toBe('sync_history_expired');
    ($this->confirm)()->assertHasNoErrors();
    expect(($this->again)($enrollment))->toBeNull()
        ->and(($this->progress)($enrollment))->toBe('queued');
})->with(['gmail', 'azure']);

it('keeps a restarted import closed until it has finished and the owner has checked the mailbox', function (string $restart): void {
    Queue::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class, StoreEmailJob::class]);
    $enrollment = ($this->ready)();
    $covered = $this->account->refresh()->inbound_covered_at->toDateTimeString();
    $connect = fn (): ConnectedAccount => resolve(ConnectAccountAction::class)->execute(new ConnectAccountData(
        userId: $this->owner->id, workspaceId: $this->workspace->id, provider: $this->account->provider->value, emailAddress: $this->account->email_address,
        displayName: null, providerAccountId: $this->account->provider_account_id, accessToken: 'fresh-token', refreshToken: null,
        tokenExpiresAt: now()->addHour(), hasCalendar: false, hasSend: true,
    ));

    if ($restart === 'a reconnect') {
        $this->account->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
        ($this->due)();
        expect(($this->held)($enrollment))->toBe('mailbox');
        $this->travel(20)->minutes();
        $connect();
        expect(($this->again)($enrollment))->toBe('sync_importing');
    } elseif ($restart === 'a restore after a disconnect') {
        Http::fake(['oauth2.googleapis.com/*' => Http::response()]);
        resolve(DisconnectConnectedAccountAction::class)->execute($this->account->refresh());
        ($this->due)();
        expect(($this->held)($enrollment))->toBe('mailbox');
        $this->travel(20)->minutes();
        expect($connect()->trashed())->toBeFalse()
            ->and(($this->again)($enrollment))->toBe('sync_importing');
    } else {
        resolve(StartMailboxHistoryImportAction::class)->execute($this->account->refresh());
        ($this->due)();
        expect(($this->held)($enrollment))->toBe('sync_importing');
    }

    ($this->listing)(null, 'page-2', 'history-1', ['OLD1']);
    expect($this->account->refresh()->sync_cursor)->toBe('history-1');
    $this->travel(5)->minutes();
    syncDeltaOf($this->account->refresh(), [], 'history-1', 'history-2');
    expect($this->account->refresh()->inbound_covered_at->toDateTimeString())->toBe($covered)
        ->and($this->account->sync_cursor)->toBe('history-2')
        ->and(($this->again)($enrollment))->toBe('sync_importing');

    ($this->listing)('page-2', null, null);
    expect(($this->again)($enrollment))->toBe('sync_importing');
    Bus::findBatch($this->account->refresh()->history_import_batch_id)->recordSuccessfulJob('old-1');
    $this->travel(5)->minutes();
    syncDeltaOf($this->account->refresh(), [], 'history-2', 'history-3');

    expect($this->account->refresh()->isEmailHistoryImportRunning())->toBeFalse()
        ->and(($this->again)($enrollment))->toBe('sync_history_expired')
        ->and(DB::table('emails')->count())->toBe(0);
    ($this->confirm)()->assertHasNoErrors();
    expect(($this->again)($enrollment))->toBeNull()
        ->and(($this->progress)($enrollment))->toBe('queued');
})->with(['a reconnect', 'a restore after a disconnect', 'a new import of the history']);

it('opens a first import by itself once it has finished, because no synced period was abandoned', function (): void {
    Queue::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class, StoreEmailJob::class]);
    $enrollment = ($this->ready)();
    $this->account->update(['sync_cursor' => null, 'inbound_covered_at' => null]);

    resolve(StartMailboxHistoryImportAction::class)->execute($this->account->refresh());
    ($this->listing)(null, 'page-2', 'history-1', ['OLD1']);
    syncDeltaOf($this->account->refresh(), [], 'history-1', 'history-2');
    ($this->due)();
    expect($this->account->refresh()->inbound_covered_at)->toBeNull()
        ->and(($this->held)($enrollment))->toBe('sync_importing');

    ($this->listing)('page-2', null, null);
    Bus::findBatch($this->account->refresh()->history_import_batch_id)->recordSuccessfulJob('old-1');
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    expect($this->account->refresh()->inbound_gap_reason)->toBeNull()
        ->and(($this->run)($enrollment)['wait'])->toBe('sync_stale');

    syncDeltaOf($this->account->refresh(), [], 'history-2', 'history-3');
    $this->travel(1)->minutes();
    ($this->due)();
    expect(($this->progress)($enrollment))->toBe('queued');
});

it('refuses a mailbox confirmation when the gap changed after the owner saw it, and shows the gap as it is now', function (): void {
    ($this->publish)();
    ($this->activate)();
    failStoringMessage($this->account, 'M2', syncs: 1);
    $editor = ($this->editor)();
    $seen = ($this->seen)();

    failStoringMessage($this->account->refresh(), 'M7', syncs: 1);
    $editor->call('confirmMailbox', $this->account->id, $seen)
        ->assertHasErrors("mailbox.{$this->account->id}")
        ->assertSee(__('sequences::authority.gap_changed'))->assertSeeHtml('data-confirm-mailbox');
    expect(substr_count($editor->html(), __('sequences::authority.gap_changed')))->toBe(1);

    $mailbox = $this->account->refresh();
    expect([$mailbox->inbound_gap_reason, $mailbox->inbound_gap_items, $mailbox->inbound_checked_by, $mailbox->inbound_checked_items])
        ->toBe([InboundCoverage::FAILED_ITEMS, ['M2', 'M7'], null, null])
        ->and(($this->seen)())->not->toBe($seen);

    ($this->confirm)()->assertHasNoErrors();
    $mailbox = $this->account->refresh();
    expect([$mailbox->inbound_gap_reason, $mailbox->inbound_checked_items])->toBe([null, ['M2', 'M7']]);
});

it('refuses a mailbox confirmation when another reason replaced the one the owner saw', function (): void {
    ($this->publish)();
    ($this->activate)();
    failStoringMessage($this->account, 'M2', syncs: 1);
    $seen = ($this->seen)();

    resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account->refresh(), ['sync_inbox' => false, 'sync_sent' => true]);
    resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account->refresh(), ['sync_inbox' => true, 'sync_sent' => true]);
    ($this->editor)()->call('confirmMailbox', $this->account->id, $seen)->assertHasErrors("mailbox.{$this->account->id}");

    expect($this->account->refresh()->inbound_gap_reason)->toBe(InboundCoverage::INBOUND_WAS_OFF);
});

it('refuses a mailbox confirmation when one more item was skipped after a full list was shown', function (): void {
    ($this->publish)();
    ($this->activate)();
    $this->account->forceFill([
        'inbound_gap_reason' => InboundCoverage::SKIPPED_ITEMS, 'inbound_gap_at' => now(),
        'inbound_gap_items' => array_map(static fn (int $number): string => "M$number", range(1, 200)),
    ])->save();
    $seen = ($this->seen)();

    failStoringMessage($this->account->refresh(), 'M201', syncs: 1);
    ($this->editor)()->call('confirmMailbox', $this->account->id, $seen)->assertHasErrors("mailbox.{$this->account->id}");

    $mailbox = $this->account->refresh();
    expect($mailbox->inbound_gap_items)->toHaveCount(200)->toContain('M201')
        ->and([$mailbox->inbound_gap_reason, $mailbox->inbound_checked_by])->toBe([InboundCoverage::SKIPPED_ITEMS, null]);
});

it('keeps an import closed, and refuses a confirmation, after the cache lost its mark while pages are still being listed', function (): void {
    Queue::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class, StoreEmailJob::class]);
    $enrollment = ($this->ready)();
    resolve(StartMailboxHistoryImportAction::class)->execute($this->account->refresh());
    ($this->due)();
    expect(($this->held)($enrollment))->toBe('sync_importing');
    ($this->listing)(null, 'page-2', 'history-1', ['OLD1']);
    $batch = $this->account->refresh()->history_import_batch_id;
    Bus::findBatch($batch)->recordSuccessfulJob('old-1');
    $mark = 'email-integration:history-import-listing-pending:'.$batch;
    expect(Cache::has($mark))->toBeTrue();

    Cache::forget($mark);
    ($this->listing)('page-2', 'page-3', null);

    expect($this->account->refresh()->isEmailHistoryImportRunning())->toBeTrue()
        ->and(($this->again)($enrollment))->toBe('sync_importing');
    ($this->confirm)()->assertHasErrors("mailbox.{$this->account->id}");
    expect($this->account->refresh()->inbound_gap_reason)->toBe(InboundCoverage::HISTORY_EXPIRED);
});

it('takes the address key before it locks a run wherever a suppression can meet it', function (string $path): void {
    $enrollment = ($this->ready)($path === 'the due step' ? null : ($this->steps)(['manual', 'auto']));
    if (in_array($path, ['a confirmed bounce', 'a delivery report'], true)) {
        ($this->due)();
        ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    }
    $match = null;
    if ($path === 'a confirmed bounce') {
        ($this->report)('thread-renewal', null);
        $match = ($this->run)($enrollment)['match']['id'];
    }

    $locks = ($this->locks)(fn () => match ($path) {
        'the due step' => ($this->due)(),
        'an opt-out command' => livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->call('apply', 'opted_out')->assertHasNoErrors(),
        'a confirmed bounce' => ($this->recipients)($enrollment)->call('confirmMatch', $enrollment->id, $match)->assertHasNoErrors(),
        'a delivery report' => ($this->report)('thread-renewal', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']]),
    });

    expect($locks['key'])->not->toBeNull()
        ->and($locks['rows'])->not->toBeNull()
        ->and($locks['key'])->toBeLessThan($locks['rows']);
    if ($path !== 'the due step') {
        expect(($this->suppressions)())->toHaveCount(1);
    }
})->with(['the due step', 'an opt-out command', 'a confirmed bounce', 'a delivery report']);

it('takes the key of every linked address in sorted order, and starts over when a run is linked while it takes them', function (): void {
    Queue::fake([ProcessSignalJob::class]);
    $this->person->update(['custom_attributes' => ['emails' => ['lee@northwind.test', 'lee.park@northwind.test']]]);
    $first = ($this->ready)(($this->steps)(['manual', 'auto']));
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->expansion->id => 'opportunity'])
        ->call('recipient', $this->expansion->id, $this->person->id)->set("rows.{$this->expansion->id}.address", 'lee.park@northwind.test')
        ->call('start')->assertHasNoErrors();
    $second = Enrollment::query()->where('target_id', $this->expansion->id)->sole();
    if ($second->run->state === 'pending') {
        ($this->recipients)($second)->call('resolve', $second->id, true)->assertHasNoErrors();
    }
    ($this->due)();
    $sent = ($this->linked)($first, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    ($this->report)('thread-renewal', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']]);
    $signal = DB::table('sequence_signals')->sole();
    $link = fn (): bool => DB::table('sequence_run_messages')->insert([
        'id' => strtolower((string) Str::ulid()), 'workspace_id' => $this->workspace->id, 'run_id' => $second->run_id, 'step_id' => $this->manual,
        'email_id' => $sent->id, 'source' => 'linked', 'actor_id' => $this->owner->id, 'created_at' => now(),
    ]);
    $log = [];
    $between = true;
    DB::listen(function (QueryExecuted $query) use (&$log, &$between, $link): void {
        $log[] = $query->sql.' '.implode(' ', array_map(strval(...), array_filter($query->bindings, is_scalar(...))));
        if ($between && str_contains($query->sql, 'select distinct "address"')) {
            $between = false;
            $link();
        }
    });

    expect(fn () => resolve(ProcessSignal::class)->execute($this->workspace->id, $signal->id))->toThrow(AddressSetChanged::class)
        ->and(($this->suppressions)())->toHaveCount(0)
        ->and(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(1)
        ->and(DB::table('sequence_run_messages')->count())->toBe(1);

    $pushed = Queue::pushed(ProcessSignalJob::class)->count();
    $between = true;
    (new ProcessSignalJob($this->workspace->id, $signal->id))->handle(resolve(ProcessSignal::class));

    expect(Queue::pushed(ProcessSignalJob::class)->count())->toBe($pushed + 1)
        ->and(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(1);

    $link();
    $log = [];
    resolve(ProcessSignal::class)->execute($this->workspace->id, $signal->id);

    $first = static fn (string ...$needles): ?int => array_key_first(array_filter($log, static fn (string $sql): bool => collect($needles)->every(static fn (string $needle): bool => str_contains($sql, $needle))));
    $keys = [$first('pg_advisory_xact_lock', ':address:lee.park@northwind.test'), $first('pg_advisory_xact_lock', ':address:lee@northwind.test'), $first('"sequence_enrollments"', 'for update')];
    expect($keys)->not->toContain(null)
        ->and($keys)->toBe(collect($keys)->sort()->values()->all())
        ->and(($this->suppressions)()->pluck('address')->all())->toBe(['lee@northwind.test'])
        ->and(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(0);
});

it('holds a step that runs without a person on a run without an address, with skip and stop as the way out', function (string $surface): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'])
        ->call('recipient', $this->renewal->id, $this->person->id)->call('start')->assertHasNoErrors();
    $enrollment = Enrollment::query()->sole();
    expect($enrollment->address)->toBeNull();
    $before = ($this->effects)();

    ($this->due)();

    expect(($this->held)($enrollment))->toBe('address')
        ->and(($this->effects)())->toBe([0, 0, 0, $before[3] + 1]);
    if ($surface === 'app') {
        ($this->recipients)($enrollment)->assertSee(__('sequences::authority.address'))
            ->assertSeeHtml('data-recovery="skip_or_stop"')->assertDontSeeHtml('data-open-settings');
        livewire(StepControls::class, ['enrollmentId' => $enrollment->id, 'progress' => true])
            ->assertSeeHtml('data-outcome="skipped"')->assertSeeHtml('data-stop-run')
            ->call('apply', 'skipped')->assertHasNoErrors();
    } else {
        $run = ($this->list)($enrollment, $surface);
        expect([$run['state'], $run['automation_hold'], $run['outcomes']])->toBe(['automation_held',
            ['reason' => 'address', 'detail' => __('sequences::authority.address'), 'recovery' => 'skip_or_stop'], ['skipped']]);
        ($this->surface)($surface, 'UpdateSequenceRun', ($this->command)($enrollment, 'skipped'));
    }

    $run = DB::table('sequence_runs')->where('id', $enrollment->run_id)->first();
    expect([$run->state, $run->step_id])->toBe(['waiting', $this->manual])
        ->and(DB::table('emails')->count())->toBe(0);
})->with(['app', 'rest', 'mcp', 'assistant']);

it('tells the assistant that a run held without an address is skipped or stopped on the run, never in Settings', function (array $auto, bool $skippable): void {
    ($this->publish)(($this->steps)(auto: $auto));
    ($this->activate)();
    ($this->consent)($this->account);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'])
        ->call('recipient', $this->renewal->id, $this->person->id)->call('start')->assertHasNoErrors();
    $enrollment = Enrollment::query()->sole();
    ($this->due)();
    expect(($this->held)($enrollment))->toBe('address');

    $error = ($this->surface)('assistant', 'UpdateSequenceRun', ($this->command)($enrollment, 'paused', ['reason' => 'Waiting for an address']))['error'];

    expect($error)->toContain(__('sequences::authority.address'))->not->toContain('Settings')
        ->and(str_contains($error, 'skipped'))->toBe($skippable);
})->with([
    'a step that may be skipped' => [[], true],
    'a required step' => [['policy' => 'required'], false],
]);

it('offers only stop on a required step whose run has no address', function (): void {
    ($this->publish)(($this->steps)(auto: ['policy' => 'required']));
    ($this->activate)();
    ($this->consent)($this->account);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'])
        ->call('recipient', $this->renewal->id, $this->person->id)->call('start')->assertHasNoErrors();
    $enrollment = Enrollment::query()->sole();
    ($this->due)();

    expect(($this->held)($enrollment))->toBe('address')
        ->and(($this->list)($enrollment, 'rest')['outcomes'])->toBe([]);
    ($this->as)($this->owner);
    $this->withoutToken();
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id, 'progress' => true])
        ->assertDontSeeHtml('data-outcome="skipped"')->assertSeeHtml('data-stop-run');
});

it('records a gap when a Microsoft message id cannot be resolved and none when the message was deleted', function (): void {
    $this->account->update(['provider' => 'azure']);
    $enrollment = ($this->ready)();
    $fetch = function (string $id, Throwable $error): void {
        $service = Mockery::mock(MailServiceInterface::class);
        $service->shouldReceive('fetchMessage')->with($id)->andThrow($error);
        $factory = Mockery::mock(MailServiceFactoryInterface::class);
        $factory->shouldReceive('make')->andReturn($service);
        (new StoreEmailJob($this->account->refresh(), $id))->handle($factory, resolve(StoreEmailAction::class));
    };

    $fetch('DELETED', new RuntimeException('Not found', 404));
    expect($this->account->refresh()->inbound_gap_reason)->toBeNull();

    $fetch('MOVED', MailMessageUnresolved::forMessage($this->account->id, new RuntimeException('Not found', 404)));
    ($this->due)();

    expect($this->account->refresh()->inbound_gap_items)->toBe(['MOVED'])
        ->and(($this->held)($enrollment))->toBe('sync_unresolved_items');
});

it('holds a run whose mailbox needs a reconnect and waits for the first sync after it', function (): void {
    $enrollment = ($this->ready)();
    $this->account->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
    ($this->due)();
    expect(($this->held)($enrollment))->toBe('mailbox')
        ->and(($this->editor)()->viewData('authority')['unavailable'])->toBe('mailbox');

    $this->travel(20)->minutes();
    $this->account->update(['status' => EmailAccountStatus::ACTIVE]);
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    expect(($this->run)($enrollment)['wait'])->toBe('sync_stale');

    ($this->sync)($this->account);
    $this->travel(1)->minutes();
    ($this->due)();
    expect(($this->progress)($enrollment))->toBe('queued');
});

it('waits while coverage is not later than the previous outgoing step of the run', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->set('date', '2027-01-04T09:00')->call('apply', 'sent')->assertHasNoErrors();
    $this->travelTo('2027-01-06 09:00:00');
    $this->account->update(['inbound_covered_at' => now()->subMinute()]);
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subSeconds(30)]);

    ($this->due)();
    expect(($this->run)($enrollment)['wait'])->toBe('sync_stale');

    ($this->sync)($this->account);
    $this->travel(1)->minutes();
    ($this->due)();
    expect(($this->progress)($enrollment))->toBe('queued');
});

it('waits for a signal that could belong to the run and holds when it never finishes', function (): void {
    Queue::fake([ProcessSignalJob::class]);
    $enrollment = ($this->ready)();
    ($this->store)(($this->mail)('thread-unlinked', EmailDirection::INBOUND));
    expect(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(1);

    ($this->due)();
    expect(($this->run)($enrollment)['wait'])->toBe('signals');

    DB::table('sequence_signals')->update(['attempts' => 6, 'attempted_at' => now()]);
    $this->travel(1)->minutes();
    ($this->due)();
    expect(($this->held)($enrollment))->toBe('signal_stalled');
});

it('sends past an entry signal, which can end no run, and still waits on a signal kind it does not know', function (string $kind, int $attempts, array $expected): void {
    Queue::fake([ProcessSignalJob::class]);
    $enrollment = ($this->ready)();
    DB::table('sequence_signals')->insert([
        'id' => (string) Str::ulid(), 'workspace_id' => $this->workspace->id, 'kind' => $kind, 'event_id' => 'created:company:1', 'source' => 'web',
        'data' => '{"entity":"company","record_id":"1","event":"created"}', 'attempts' => $attempts, 'occurred_at' => now(), 'created_at' => now(),
    ]);

    ($this->due)();

    $run = ($this->run)($enrollment);
    expect([$run['automation'], $run['wait']])->toBe($expected);
})->with([
    'an entry signal nobody tried yet' => ['entry', 0, [null, 'outbox']],
    'an entry signal out of attempts' => ['entry', 5, [null, 'outbox']],
    'an unknown kind nobody tried yet' => ['later', 0, [null, 'signals']],
    'an unknown kind out of attempts' => ['later', 5, ['signal_stalled', null]],
]);

it('reads no mailbox for a version with only reminders, where only the address key and the suppression lookup are allowed', function (): void {
    ($this->publish)(($this->steps)(['manual']));
    $this->account->update(['inbound_gap_reason' => InboundCoverage::FAILED_ITEMS, 'inbound_gap_at' => now(), 'inbound_covered_at' => null, 'sync_cursor' => null]);
    $tables = fn (Collection $queries, string ...$names): array => $queries
        ->filter(fn (string $sql): bool => Str::contains($sql, array_map(fn (string $name): string => "\"$name\"", $names)))->values()->all();

    $preview = ($this->queries)(fn () => expect(($this->preview)($this->renewal)->reasons)->toBe([]));
    $enrollment = null;
    $start = ($this->queries)(function () use (&$enrollment): void {
        $enrollment = ($this->enroll)($this->renewal);
    });
    $worker = ($this->queries)(fn () => ($this->due)());

    expect($tables($preview, 'connected_accounts', 'job_batches'))->toBe([])
        ->and($tables($start, 'connected_accounts', 'job_batches'))->toBe([])
        ->and($tables($worker, 'connected_accounts', 'job_batches'))->toBe([])
        ->and($worker->filter(fn (string $sql): bool => str_contains($sql, 'sequence_signals" where "workspace_id'))->all())->toBe([])
        ->and(($this->run)($enrollment)['row']->state)->toBe('open')
        ->and(Task::query()->count())->toBe(1);
});

it('shows a confirmation on GET and suppresses only on POST', function (): void {
    ($this->ready)();
    auth()->forgetGuards();
    $url = UnsubscribeLink::for($this->workspace, 'Lee@Northwind.test');

    $this->get($url)->assertOk()->assertSee($this->workspace->name)->assertSee('lee@northwind.test')
        ->assertSeeHtml('data-confirm-unsubscribe')->assertDontSee('Northwind renewal')->assertDontSee($this->owner->email)->assertDontSee($this->account->email_address)
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect(($this->suppressions)())->toHaveCount(0)
        ->and($url)->not->toContain('northwind')->not->toContain($this->workspace->id);

    $this->post($url)->assertOk()->assertSee(__('sequences::work.unsubscribe_done_heading'));
    $this->post($url)->assertOk();
    $this->get($url)->assertOk()->assertSee(__('sequences::work.unsubscribe_done_heading'))->assertDontSeeHtml('data-confirm-unsubscribe');

    $rows = ($this->suppressions)();
    expect($rows)->toHaveCount(1)
        ->and([$rows[0]->address, $rows[0]->reason, $rows[0]->recorded_by, $rows[0]->created_at])->toBe(['lee@northwind.test', 'unsubscribed', null, '2027-01-04 09:00:00']);
});

it('accepts a one-click POST that carries no session and no CSRF token', function (): void {
    auth()->forgetGuards();
    $route = app('router')->getRoutes()->match(request()->create(UnsubscribeLink::for($this->workspace, 'lee@northwind.test'), 'POST'));

    $response = $this->post(UnsubscribeLink::for($this->workspace, 'lee@northwind.test'), ['List-Unsubscribe' => 'One-Click']);

    $response->assertOk()->assertCookieMissing(config('session.cookie'));
    expect(($this->suppressions)())->toHaveCount(1)
        ->and($route->gatherMiddleware())->not->toContain('web')
        ->and(collect($route->gatherMiddleware())->contains(fn (string $middleware): bool => str_starts_with($middleware, 'throttle:')))->toBeTrue();
});

it('limits confirmations per link and page views per address, so a scanner cannot block a one-click request', function (): void {
    auth()->forgetGuards();
    $url = UnsubscribeLink::for($this->workspace, 'lee@northwind.test');
    $other = UnsubscribeLink::for($this->workspace, 'kim@harborline.test');

    foreach (range(1, 120) as $ignored) {
        $this->get($url)->assertOk();
    }
    $this->get($url)->assertTooManyRequests();
    $this->get($other)->assertTooManyRequests();
    $this->post($url)->assertOk();
    expect(($this->suppressions)()->pluck('address')->all())->toBe(['lee@northwind.test']);

    foreach (range(2, 10) as $ignored) {
        $this->post($url)->assertOk();
    }
    $this->post($url)->assertTooManyRequests();
    $this->post($other)->assertOk();
    expect(($this->suppressions)()->pluck('address')->all())->toBe(['lee@northwind.test', 'kim@harborline.test']);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get($url)->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post($url)->assertTooManyRequests();
});

it('changes nothing on a HEAD request, which a scanner may send in place of GET', function (): void {
    auth()->forgetGuards();

    $this->head(UnsubscribeLink::for($this->workspace, 'lee@northwind.test'))->assertOk();

    expect(($this->suppressions)())->toHaveCount(0);
});

it('reveals nothing for the link of a workspace that was deleted', function (): void {
    $stranger = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $gone = $stranger->currentWorkspace;
    $url = UnsubscribeLink::for($gone, 'lee@northwind.test');
    $name = $gone->name;
    auth()->forgetGuards();
    $this->get($url)->assertOk()->assertSee($name);

    DB::table('workspaces')->where('id', $gone->id)->delete();

    foreach (['get', 'post'] as $method) {
        $this->{$method}($url)->assertNotFound()->assertSee(__('sequences::work.unsubscribe_invalid'))->assertDontSee($name)->assertDontSee('northwind');
    }
    expect(DB::table('sequence_suppressions')->count())->toBe(0);
});

it('reveals nothing for a damaged or foreign token', function (string $damage): void {
    auth()->forgetGuards();
    $token = ($this->token)();
    $url = route('sequences.unsubscribe.show', ['token' => match ($damage) {
        'cut short' => substr($token, 0, -6),
        'altered' => substr($token, 0, 20).(substr($token, 20, 1) === 'A' ? 'B' : 'A').substr($token, 21),
        'made up' => Str::random(120),
        'encrypted for another purpose' => rtrim(strtr(Crypt::encryptString(json_encode(['p' => 'other', 'w' => $this->workspace->id, 'a' => 'lee@northwind.test'])), '+/', '-_'), '='),
        'encrypted without a purpose' => rtrim(strtr(Crypt::encrypt(['w' => $this->workspace->id, 'a' => 'lee@northwind.test']), '+/', '-_'), '='),
    }]);

    foreach (['get', 'post'] as $method) {
        $this->{$method}($url)->assertNotFound()->assertSee(__('sequences::work.unsubscribe_invalid'))
            ->assertDontSee($this->workspace->name)->assertDontSee('northwind');
    }
    expect(($this->suppressions)())->toHaveCount(0);
})->with(['cut short', 'altered', 'made up', 'encrypted for another purpose', 'encrypted without a purpose']);

it('keeps one suppression for one address in any letter case and from any source', function (): void {
    $this->post(UnsubscribeLink::for($this->workspace, 'lee@northwind.test'))->assertOk();
    livewire(Suppressions::class)->set('address', ' LEE@Northwind.TEST ')->call('add')->assertHasNoErrors();
    resolve(SuppressAddress::class)->execute($this->workspace, 'Lee@northwind.test', SequenceSuppression::BOUNCED, 'signal:1');

    expect(($this->suppressions)()->pluck('address')->all())->toBe(['lee@northwind.test']);
    livewire(Suppressions::class)->set('address', 'not an address')->call('add')->assertHasErrors('address');
});

it('blocks every sender in the workspace and leaves another workspace alone', function (): void {
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $mailbox = ($this->mailbox)($teammate);
    $first = ($this->ready)();
    ($this->as)($teammate);
    ($this->consent)($mailbox);
    $second = ($this->enroll)($this->expansion);
    expect($second->owner_id)->toBe($teammate->id);
    $stranger = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);

    ($this->suppress)();
    ($this->due)();

    expect(($this->held)($first))->toBe('suppressed')
        ->and(($this->held)($second))->toBe('suppressed')
        ->and(resolve(DeliveryQuery::class)->suppressed($stranger->currentWorkspace->id, ['lee@northwind.test']))->toBe([])
        ->and(DB::table('emails')->count())->toBe(0);
    ($this->as)($stranger);
    livewire(Suppressions::class)->assertDontSee('lee@northwind.test');
});

it('leaves an ordinary email to a suppressed address alone', function (): void {
    ($this->suppress)();

    $email = resolve(SendEmailAction::class)->execute($this->owner, [
        'connected_account_id' => $this->account->id, 'subject' => 'Invoice', 'body_html' => '<p>Attached.</p>',
        'to' => [['email' => 'lee@northwind.test', 'name' => 'Lee Park']], 'cc' => [], 'bcc' => [],
        'in_reply_to_email_id' => null, 'creation_source' => EmailCreationSource::COMPOSE, 'batch_id' => null,
    ]);

    expect($email->status)->toBe(EmailStatus::QUEUED);
});

it('never leaves a startable unattended run when a start races a suppression', function (string $surface, string $first): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $preview = ($this->surface)($surface, 'PreviewEnrollment', ($this->record)($this->renewal));
    expect($preview['disposition'])->toBe('start');

    if ($first === 'suppression') {
        ($this->suppress)();
    }
    $started = ($this->surface)($surface, 'EnrollRecords', $preview['record']);
    if ($first === 'start') {
        ($this->suppress)();
    }
    ($this->due)();
    ($this->as)($this->owner);

    expect($started['disposition'])->toBe($first === 'start' ? 'started' : 'review')
        ->and(DB::table('sequence_enrollments')->count())->toBe($first === 'start' ? 1 : 0)
        ->and(DB::table('emails')->count())->toBe(0);
    if ($first === 'start') {
        expect(($this->held)(Enrollment::query()->sole()))->toBe('suppressed');
    } else {
        expect(($this->surface)($surface, 'PreviewEnrollment', ($this->record)($this->renewal))['reasons'])->toBe([__('sequences::authority.suppressed')]);
    }
})->with(['rest', 'mcp'])->with(['suppression', 'start']);

it('records an opt-out a member received elsewhere on every surface', function (string $surface): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    $state = DB::table('sequence_runs')->where('id', $enrollment->run_id)->first();

    $result = $surface === 'app'
        ? tap([], fn () => livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->call('apply', 'opted_out')->assertHasNoErrors())
        : ($this->surface)($surface, 'UpdateSequenceRun', ($this->command)($enrollment, 'opted_out'));

    $row = ($this->suppressions)()->sole();
    expect([$row->address, $row->reason, $row->recorded_by])->toBe(['lee@northwind.test', 'opted_out', $this->owner->id])
        ->and(DB::table('sequence_runs')->where('id', $enrollment->run_id)->first())->toEqual($state)
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'opted_out')->count())->toBe(1);
    if ($surface !== 'app') {
        $read = $surface === 'assistant'
            ? json_decode(resolve(ListSequenceRunsTool::class)->handle(new Request(['enrollment_id' => $enrollment->id])), true, flags: JSON_THROW_ON_ERROR)['data'][0]
            : $result;
        expect([$read['state'], $read['suppressed'], $read['address']])->toBe(['waiting', true, 'lee@northwind.test']);
    }
    ($this->as)($this->owner);
    ($this->recipients)($enrollment)->assertSee(__('sequences::progress.opted_out'))->assertSee(__('sequences::work.suppressed_notice'));
})->with(['app', 'rest', 'mcp', 'assistant']);

it('refuses the opt-out command for a run without an address', function (string $surface): void {
    ($this->publish)(($this->steps)(['manual']));
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'])
        ->call('recipient', $this->renewal->id, $this->person->id)->call('start')->assertHasNoErrors();
    $enrollment = Enrollment::query()->sole();
    expect($enrollment->address)->toBeNull();

    $result = ($this->surface)($surface, 'UpdateSequenceRun', ($this->command)($enrollment, 'opted_out'));

    expect($result['error'])->toContain(__('sequences::work.no_address'))
        ->and(($this->suppressions)())->toHaveCount(0);
})->with(['rest', 'mcp', 'assistant']);

it('lets a reminder step open its task for a suppressed address with a notice and counts no contact', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->suppress)();

    ($this->due)();

    $run = ($this->run)($enrollment);
    $task = Task::query()->sole();
    expect([$run['row']->state, $run['progress'], $enrollment->refresh()->ended_at])->toBe(['open', 'open', null]);
    ($this->recipients)($enrollment)->assertSee(__('sequences::work.suppressed_notice'))
        ->assertDontSeeHtml('data-total="replied"')->assertDontSeeHtml('data-total="reached"');
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id, 'taskId' => $task->id])->assertSee(__('sequences::work.suppressed_notice'));
    $preview = ($this->preview)($this->expansion);
    expect($preview->reasons)->toBe([__('sequences::authority.suppressed')]);
});

it('marks a suppressed address in the preview of a reminder-only version and still starts it', function (): void {
    ($this->publish)(($this->steps)(['manual']));
    ($this->suppress)();

    $preview = ($this->preview)($this->renewal);

    expect([$preview->reasons, $preview->notices, $preview->disposition()])->toBe([[], [__('sequences::work.suppressed_notice')], 'start']);
    ($this->dialog)($this->renewal)->assertSee(__('sequences::work.suppressed_notice'));
    expect(($this->enroll)($this->renewal)->run->state)->toBe('waiting');
});

it('holds a suppressed step with skip and stop as the way out, and skipping moves on', function (): void {
    $enrollment = ($this->ready)();
    ($this->suppress)();
    ($this->due)();

    expect(($this->held)($enrollment))->toBe('suppressed');
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.suppressed'))->assertSeeHtml('data-recovery="skip_or_stop"');
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id, 'progress' => true])
        ->assertSeeHtml('data-outcome="skipped"')->assertSeeHtml('data-stop-run')->assertDontSeeHtml('data-suppressed-notice')
        ->call('apply', 'skipped')->assertHasNoErrors();

    $run = DB::table('sequence_runs')->where('id', $enrollment->run_id)->first();
    expect([$run->state, $run->step_id])->toBe(['waiting', $this->manual])
        ->and(DB::table('emails')->count())->toBe(0);
});

it('offers no skip on a suppressed step that is required', function (): void {
    $enrollment = ($this->ready)(($this->steps)(auto: ['policy' => 'required']));
    ($this->suppress)();
    ($this->due)();

    livewire(StepControls::class, ['enrollmentId' => $enrollment->id, 'progress' => true])
        ->assertDontSeeHtml('data-outcome="skipped"')->assertSeeHtml('data-stop-run')
        ->call('apply', 'skipped');

    expect(DB::table('sequence_runs')->where('id', $enrollment->run_id)->value('step_id'))->toBe($this->auto);
});

it('suppresses on a definitive hard bounce, notes a delay and asks the owner about a report it cannot read', function (string $kind, ?array $recipients, array $expected): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);

    ($this->report)('thread-renewal', $recipients);

    $run = ($this->run)($enrollment);
    expect([($this->suppressions)()->pluck('reason')->all(), $run['progress'], $enrollment->refresh()->ended_at])->toBe([$expected['suppressed'], $expected['state'], null])
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->whereIn('reason', ['bounced', 'delivery_delayed', 'match'])->pluck('detail', 'reason')->all())->toBe($expected['events'])
        ->and(DB::table('sequence_signals')->where('kind', 'reply')->count())->toBe(0);
    if ($kind === 'unreadable') {
        expect($run['match'])->toMatchArray(['kind' => 'bounce', 'doubt' => 'report']);
        ($this->recipients)($enrollment)->assertSee(__('sequences::progress.match_bounce'))->assertSee(__('sequences::progress.match_bounce_report'))
            ->call('confirmMatch', $enrollment->id, $run['match']['id'])->assertHasNoErrors();
        $row = ($this->suppressions)()->sole();
        expect([$row->reason, $row->recorded_by])->toBe(['bounced', $this->owner->id])
            ->and(($this->run)($enrollment)['progress'])->toBe('open');
    }
})->with([
    'a permanent failure for the enrolled address' => ['hard', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']],
        ['suppressed' => ['bounced'], 'state' => 'open', 'events' => ['bounced' => '5.1.1']]],
    'a null MX for the domain of the enrolled address' => ['hard', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.10']],
        ['suppressed' => ['bounced'], 'state' => 'open', 'events' => ['bounced' => '5.1.10']]],
    'a temporary failure' => ['soft', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '4.2.2']],
        ['suppressed' => [], 'state' => 'open', 'events' => ['delivery_delayed' => '4.2.2']]],
    'a delay notice' => ['soft', [['recipient' => 'lee@northwind.test', 'action' => 'delayed', 'status' => '4.4.1']],
        ['suppressed' => [], 'state' => 'open', 'events' => ['delivery_delayed' => '4.4.1']]],
    'a report without machine-readable status' => ['unreadable', null,
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a permanent failure that names another address' => ['unreadable', [['recipient' => 'someone@elsewhere.test', 'action' => 'failed', 'status' => '5.1.1']],
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a rejection because the sender failed authentication' => ['unreadable', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.7.26']],
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a full mailbox' => ['unreadable', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.2.2']],
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a rejected sender address' => ['unreadable', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.8']],
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a failure and a delay for the enrolled address in one report' => ['unreadable', [
        ['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1'], ['recipient' => 'lee@northwind.test', 'action' => 'delayed', 'status' => '4.4.1'],
    ], ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
]);

it('suppresses on a hard bounce that arrives after the run ended and changes nothing else about the run', function (?array $recipients, array $suppressed, array $events): void {
    ($this->publish)(($this->steps)(['manual']));
    $enrollment = ($this->enroll)($this->renewal);
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->set('date', '2027-01-04T09:00')->call('apply', 'sent')->assertHasNoErrors();
    $ended = [DB::table('sequence_runs')->where('id', $enrollment->run_id)->first(), $enrollment->refresh()->ended_at?->toDateTimeString()];
    expect($ended[1])->not->toBeNull();
    $this->travel(2)->minutes();

    ($this->report)('thread-renewal', $recipients);

    expect(($this->suppressions)()->pluck('reason', 'address')->all())->toBe($suppressed)
        ->and([DB::table('sequence_runs')->where('id', $enrollment->run_id)->first(), $enrollment->refresh()->ended_at?->toDateTimeString()])->toEqual($ended)
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->whereIn('reason', ['bounced', 'delivery_delayed', 'match'])->pluck('detail', 'reason')->all())->toBe($events)
        ->and(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(0);
})->with([
    'a permanent failure for the enrolled address' => [[['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']], ['lee@northwind.test' => 'bounced'], ['bounced' => '5.1.1']],
    'a delay notice' => [[['recipient' => 'lee@northwind.test', 'action' => 'delayed', 'status' => '4.4.1']], [], []],
    'a report it cannot read' => [null, [], []],
    'a rejection that is not about the address' => [[['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.7.26']], [], []],
]);

it('asks the owner about a read receipt in a linked conversation, as it does for any report it cannot read', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    $headers = ['content-type' => 'multipart/report; report-type=disposition-notification; boundary="b1"'];
    $mime = "Content-Type: {$headers['content-type']}\r\n\r\n--b1\r\nContent-Type: text/plain\r\n\r\nYour message was read.\r\n--b1\r\n"
        ."Content-Type: message/disposition-notification\r\n\r\nFinal-Recipient: rfc822;lee@northwind.test\r\nDisposition: manual-action/MDN-sent-manually; displayed\r\n\r\n--b1--\r\n";

    ($this->store)(($this->mail)('thread-renewal', EmailDirection::INBOUND, [
        'from' => 'lee@northwind.test', 'subject' => 'Read: Your renewal offer',
        'automatic' => FetchedEmailData::automaticFrom($headers, 'lee@northwind.test'), 'report' => DeliveryReport::fromMime($mime),
    ]));

    $run = ($this->run)($enrollment);
    expect([$run['progress'], $enrollment->refresh()->ended_at])->toBe(['match_needed', null])
        ->and($run['match'])->toMatchArray(['kind' => 'bounce', 'doubt' => 'report'])
        ->and(($this->suppressions)())->toHaveCount(0)
        ->and(DB::table('sequence_signals')->pluck('kind')->all())->toBe(['bounce']);
});

it('lets an unprocessed delivery report hold only the run it belongs to', function (string $named, array $expected): void {
    Queue::fake([ProcessSignalJob::class]);
    $this->person->update(['custom_attributes' => ['emails' => ['lee@northwind.test', 'lee.park@northwind.test']]]);
    $first = ($this->ready)();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->expansion->id => 'opportunity'])
        ->call('recipient', $this->expansion->id, $this->person->id)->set("rows.{$this->expansion->id}.address", 'lee.park@northwind.test')
        ->call('start')->assertHasNoErrors();
    $second = Enrollment::query()->where('target_id', $this->expansion->id)->sole();
    if ($second->run->state === 'pending') {
        ($this->recipients)($second)->call('resolve', $second->id, true)->assertHasNoErrors();
    }
    ($this->linked)($first, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    ($this->report)('thread-renewal', [['recipient' => $named, 'action' => 'failed', 'status' => '5.1.1']]);
    expect(DB::table('sequence_signals')->whereNull('processed_at')->pluck('kind')->all())->toBe(['bounce']);

    ($this->due)();
    $state = fn (Enrollment $row): ?string => ($this->run)($row)['wait'] ?? ($this->held)($row);
    expect([$state($first), $state($second)])->toBe($expected[0]);

    DB::table('sequence_signals')->update(['attempts' => 6, 'attempted_at' => now()]);
    $this->travel(1)->minutes();
    ($this->due)();
    expect([$state($first), $state($second)])->toBe($expected[1]);
})->with([
    'a report that names the address of the linked run' => ['lee@northwind.test', [['signals', 'outbox'], ['signal_stalled', 'outbox']]],
    'a report in that conversation that names the address of another run' => ['lee.park@northwind.test', [['signals', 'signals'], ['signal_stalled', 'signal_stalled']]],
]);

it('looks up suppression once for a page of runs, however many of them have an address', function (): void {
    ($this->publish)(($this->steps)(['manual']));
    $third = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind services', 'contact_id' => $this->person->id]);
    foreach ([$this->renewal, $this->expansion, $third] as $opportunity) {
        ($this->enroll)($opportunity);
    }
    ($this->suppress)();
    $list = fn (): array => json_decode(resolve(ListSequenceRunsTool::class)->handle(new Request(['sequence_id' => $this->sequence->id])), true, flags: JSON_THROW_ON_ERROR)['data'];

    $listed = [];
    $with = ($this->queries)(function () use ($list, &$listed): void {
        $listed = $list();
    })->count();
    DB::table('sequence_enrollments')->update(['address' => null]);
    $without = ($this->queries)(fn () => $list())->count();

    expect(array_column($listed, 'suppressed'))->toBe([true, true, true])
        ->and($with - $without)->toBe(1);
});

it('asks the owner when the status of a Microsoft delivery report cannot be fetched', function (Closure $failure): void {
    Sleep::fake();
    $this->account->update(['provider' => 'azure', 'access_token' => 'access', 'refresh_token' => 'refresh', 'token_expires_at' => now()->addHour()]);
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    Http::preventStrayRequests();
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/mailFolders/inbox*' => Http::response(['id' => 'inbox-folder-id', 'displayName' => 'Inbox']),
        'https://graph.microsoft.com/v1.0/me/mailFolders/drafts*' => Http::response(['id' => 'drafts-folder-id', 'displayName' => 'Drafts']),
        'https://graph.microsoft.com/v1.0/me/mailFolders/sentitems*' => Http::response(['id' => 'sent-folder-id', 'displayName' => 'Sent Items']),
        'https://graph.microsoft.com/v1.0/me/messages/DSN1/$value*' => $failure(),
        'https://graph.microsoft.com/v1.0/me/messages/DSN1*' => Http::response([
            'id' => 'DSN1', 'internetMessageId' => '<dsn-1@outlook.test>', 'conversationId' => 'thread-renewal', 'subject' => 'Undeliverable: Your renewal offer',
            'bodyPreview' => 'Delivery has failed', 'receivedDateTime' => now()->toIso8601ZuluString(), 'isRead' => false, 'hasAttachments' => false,
            'parentFolderId' => 'inbox-folder-id', 'from' => ['emailAddress' => ['address' => 'postmaster@outlook.com', 'name' => null]],
            'toRecipients' => [['emailAddress' => ['address' => $this->account->email_address, 'name' => null]]], 'ccRecipients' => [], 'bccRecipients' => [],
            'body' => ['contentType' => 'html', 'content' => '<p>Delivery has failed.</p>'],
            'internetMessageHeaders' => [['name' => 'Content-Type', 'value' => 'multipart/report; report-type=delivery-status']],
        ]),
    ]);

    (new StoreEmailJob($this->account->refresh(), 'DSN1'))->handle(resolve(MailServiceFactoryInterface::class), resolve(StoreEmailAction::class));

    $run = ($this->run)($enrollment);
    expect(DB::table('emails')->where('provider_message_id', 'DSN1')->count())->toBe(1)
        ->and([$run['progress'], $enrollment->refresh()->ended_at])->toBe(['match_needed', null])
        ->and($run['match'])->toMatchArray(['kind' => 'bounce', 'doubt' => 'report'])
        ->and(($this->suppressions)())->toHaveCount(0);
    ($this->recipients)($enrollment)->assertSee(__('sequences::progress.match_bounce_report'));
})->with([
    'a throttled request' => [fn () => Http::response('', 429)],
    'a server error' => [fn () => Http::response('', 503)],
    'a timeout' => [fn () => Http::failedConnection()],
]);

it('ignores a delivery report outside the conversation of a linked message', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);

    ($this->report)('thread-other', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']]);

    expect(($this->suppressions)())->toHaveCount(0)
        ->and(DB::table('sequence_signals')->count())->toBe(0)
        ->and(($this->run)($enrollment)['progress'])->toBe('open');
});

it('lets an owner or admin lift a suppression, refuses a member and restarts nothing', function (): void {
    $enrollment = ($this->ready)();
    ($this->suppress)();
    ($this->due)();
    $id = ($this->suppressions)()->sole()->id;
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');

    ($this->as)($member);
    livewire(Suppressions::class)->assertSee('lee@northwind.test')->assertDontSeeHtml('data-lift')->call('lift', $id)->assertForbidden();
    expect(($this->suppressions)()->sole()->lifted_at)->toBeNull();

    ($this->as)($this->owner);
    $this->travel(5)->minutes();
    livewire(Suppressions::class)->assertSeeHtml('data-lift')->call('lift', $id)->assertHasNoErrors()->assertDontSee('lee@northwind.test');

    $lifted = ($this->suppressions)()->sole();
    expect([$lifted->lifted_by, $lifted->lifted_at])->toBe([$this->owner->id, '2027-01-04 09:05:00'])
        ->and(($this->held)($enrollment))->toBe('suppressed');
    $this->account->update(['inbound_covered_at' => now()]);
    expect(($this->again)($enrollment))->toBeNull()
        ->and(($this->progress)($enrollment))->toBe('queued');
    ($this->suppress)();
    expect(($this->suppressions)())->toHaveCount(2)
        ->and(DB::table('emails')->where('status', EmailStatus::CANCELLED)->count())->toBe(1);
});

it('searches the suppressed addresses of the workspace', function (): void {
    ($this->suppress)('lee@northwind.test');
    ($this->suppress)('kim@harborline.test');

    livewire(Suppressions::class)->assertSee('lee@northwind.test')->assertSee('kim@harborline.test')
        ->set('search', 'harbor')->assertSee('kim@harborline.test')->assertDontSee('lee@northwind.test');
});

it('freezes the unsubscribe link into the message of a step that runs without a person only', function (): void {
    $enrollment = ($this->ready)();

    $prepared = resolve(PrepareStep::class)->execute($this->owner, $enrollment, $this->auto);
    $again = resolve(PrepareStep::class)->execute($this->owner, $enrollment->refresh(), $this->auto);

    preg_match('#href="([^"]+/sequences/unsubscribe/[^"]+)"#', $prepared->body, $link);
    expect($link[1] ?? null)->not->toBeNull()
        ->and($again->body)->toBe($prepared->body)
        ->and(UnsubscribeLink::read(Str::afterLast($link[1], '/')))->toBe(['workspace_id' => $this->workspace->id, 'address' => 'lee@northwind.test']);
    $this->get($link[1])->assertOk()->assertSee('lee@northwind.test');

});

it('adds the real unsubscribe link exactly once to a step whose own text mentions the marker', function (string $body): void {
    $enrollment = ($this->ready)(($this->steps)(auto: ['body' => $body]));

    $prepared = resolve(PrepareStep::class)->execute($this->owner, $enrollment, $this->auto);
    $again = resolve(PrepareStep::class)->execute($this->owner, $enrollment->refresh(), $this->auto);

    preg_match_all('#href="([^"]+/sequences/unsubscribe/[^"]+)"#', $prepared->body, $links);
    expect($links[1])->toHaveCount(1)
        ->and(UnsubscribeLink::read(Str::afterLast($links[1][0], '/')))->toBe(['workspace_id' => $this->workspace->id, 'address' => 'lee@northwind.test'])
        ->and($again->body)->toBe($prepared->body)
        ->and($again->revision)->toBe($prepared->revision);
})->with([
    'the marker as text' => ['<p>Reply data-sequence-unsubscribe to stop these emails.</p>'],
    'the marker as an attribute the author typed' => ['<p data-sequence-unsubscribe>No link here.</p>'],
]);

it('shows the assistant the notice of a suppressed address on the card of a start that only creates tasks', function (): void {
    ($this->publish)(($this->steps)(['manual']));
    ($this->suppress)();
    $preview = ($this->surface)('assistant', 'PreviewEnrollment', ($this->record)($this->renewal));
    expect($preview['notices'])->toBe([__('sequences::work.suppressed_notice')]);

    $result = json_decode(resolve(EnrollRecordsTool::class)->handle(new Request(['records' => [$preview['record']]])), true, flags: JSON_THROW_ON_ERROR);

    expect(collect(PendingAction::findOrFail($result['pending_action_id'])->display_data['fields'])->pluck('value')->all())
        ->toContain(__('sequences::work.suppressed_notice'));
});

it('tells the assistant that a run paused on a delivery report waits for its owner to read the report', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    ($this->report)('thread-renewal', null);

    $result = ($this->surface)('assistant', 'UpdateSequenceRun', ($this->command)($enrollment, 'paused', ['reason' => 'Waiting']));

    expect($result['error'])->toContain('delivery report')->not->toContain('reply or meeting')->not->toContain('ends the run');
});

it('adds no unsubscribe link to the message of a reminder step', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));

    $prepared = resolve(PrepareStep::class)->execute($this->owner, $enrollment, $this->manual);

    expect($prepared->body)->toBe('<p>Hello again.</p>');
});

it('shows on each sending mailbox whether reply detection works, since when, and how to recover', function (): void {
    ($this->publish)();
    ($this->activate)();
    $row = fn (): array => collect(($this->editor)()->viewData('authority')['senders'])->firstWhere('mailbox_id', $this->account->id)['detection'];

    expect($row())->toMatchArray(['state' => 'working', 'reason' => null, 'action' => null]);
    ($this->editor)()->assertSee(__('sequences::authority.detection_working'));

    $this->travel(10)->minutes();
    expect($row())->toMatchArray(['state' => 'waiting', 'reason' => 'sync_stale', 'action' => null]);

    $this->account->update(['inbound_gap_reason' => InboundCoverage::FAILED_ITEMS, 'inbound_gap_at' => now(), 'inbound_gap_items' => ['M2']]);
    expect($row())->toMatchArray(['state' => 'gap', 'reason' => 'sync_failed_items', 'action' => 'confirm', 'canConfirm' => true]);
    ($this->editor)()->assertSee(__('sequences::authority.sync_failed_items'))->assertSeeHtml('data-confirm-mailbox');

    $admin = ($this->member)(WorkspaceRole::Admin, 'Ada Admin');
    ($this->as)($admin);
    expect($row()['canConfirm'])->toBeFalse();
    ($this->editor)()->assertDontSeeHtml('data-confirm-mailbox')->call('confirmMailbox', $this->account->id, (string) $row()['seen'])->assertForbidden();
    expect($this->account->refresh()->inbound_gap_reason)->toBe(InboundCoverage::FAILED_ITEMS);

    ($this->as)($this->owner);
    ($this->confirm)()->assertHasNoErrors();
    $checked = $this->account->refresh();
    expect([$checked->inbound_gap_reason, $checked->inbound_checked_by, $checked->inbound_checked_items])->toBe([null, $this->owner->id, ['M2']]);
});

it('keeps the suppression rules when email is switched off for the workspace', function (): void {
    $enrollment = ($this->ready)();
    ($this->suppress)();
    Feature::for(null)->deactivate(EmailIntegration::class);

    ($this->due)();

    expect(($this->held)($enrollment))->toBe('integration')
        ->and(DB::table('emails')->count())->toBe(0);
});
