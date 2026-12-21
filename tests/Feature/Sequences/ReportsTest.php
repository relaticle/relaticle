<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Relaticle\Chat\Tools\Sequences\ListSequenceRunsTool;
use Relaticle\Chat\Tools\Sequences\PreviewEnrollmentTool;
use Relaticle\Chat\Tools\Sequences\SequenceReportTool;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\EmailSendingService;
use Relaticle\Sequences\Actions\AddSuppression;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Relaticle\Sequences\Queries\SequencesQuery;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

mutates(SequenceReportQuery::class, Recipients::class, SuppressAddress::class);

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
    $this->member = function (string $name = 'Tom Teammate', WorkspaceRole $role = WorkspaceRole::Member): User {
        $member = User::factory()->create(['name' => $name, 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
        $this->workspace->users()->attach($member, ['role' => $role->value]);

        return $member;
    };
    $this->addresses = [];
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->publish = function (?array $steps = null): Sequence {
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => $steps ?? [
            ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer'],
            ['id' => $this->second, 'kind' => 'call', 'title' => 'Call about the offer', 'gap' => 2],
        ]], 0);
        resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);

        return $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    };
    $this->record = function (string $name, ?string $address = null): Opportunity {
        $person = $address === null ? null : People::factory()->for($this->workspace)->create(['name' => "Contact of $name", 'custom_attributes' => ['emails' => [$address]]]);

        $record = Opportunity::factory()->for($this->workspace)->create(['name' => $name, 'contact_id' => $person?->id]);
        $this->addresses[$record->id] = $address;

        return $record;
    };
    $this->enroll = function (Opportunity ...$records): array {
        $rows = array_map(static fn (Opportunity $record): array => [
            'sequence_id' => test()->sequence->id, 'source_type' => 'opportunity', 'source_id' => $record->id,
            ...($record->contact_id === null ? [] : ['recipient_id' => $record->contact_id, 'address' => test()->addresses[$record->id]]),
        ], $records);
        $ids = [];
        foreach (array_chunk($rows, SequenceOperation::MAX_RECORDS) as $chunk) {
            $previews = resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::PREVIEW, ['records' => $chunk])['data'];
            $started = resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::ENROLL, [
                'records' => array_map(static fn (array $preview): array => [...$preview['record'], 'request_id' => (string) Str::ulid()], $previews),
            ])['data'];
            expect(array_column($started, 'error'))->toBe([]);
            $ids = [...$ids, ...array_column($started, 'id')];
        }

        return array_map(static fn (string $id): Enrollment => Enrollment::query()->findOrFail($id), $ids);
    };
    $this->change = fn (Enrollment $row, array $change): array => [
        'enrollment_id' => $row->id, 'step_id' => $row->run()->value('step_id'), 'revision' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->count(),
        'request_id' => (string) Str::ulid(), ...$change,
    ];
    $this->send = function (array $record): array {
        $result = resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::COMMAND, ['records' => [$record]])['data'][0];
        expect($result)->not->toHaveKey('error');

        return $record;
    };
    $this->command = fn (Enrollment $row, array $change): array => ($this->send)(($this->change)($row, $change));
    $this->due = fn () => $this->artisan('sequences:run-due')->assertSuccessful();
    $this->report = fn (array $filters = [], ?User $user = null): array => resolve(SequenceReportQuery::class)->forUser($user ?? $this->owner, $this->sequence, $filters);
    $this->runs = fn (array $report, string $group): array => array_column($report[$group], 'runs', 'key');
    $this->events = fn (array $report): array => array_map(static fn (array $total): array => [$total['events'], $total['runs']], array_column($report['events'], null, 'key'));
    $this->list = fn (array $query = [], ?User $user = null): Testable => Livewire::actingAs($user ?? $this->owner)->withQueryParams($query)->test(Recipients::class, ['sequenceId' => $this->sequence->id]);
    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'email_address' => 'olivia@acme.test',
        'sync_cursor' => 'cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(),
    ])->refresh());
    $this->mail = fn (string $thread, EmailDirection $direction, string $other, ?DeliveryReport $report = null): FetchedEmailData => new FetchedEmailData(
        providerMessageId: (string) Str::ulid(), rfcMessageId: '<'.Str::ulid().'@mail.test>', threadId: $thread, inReplyTo: null,
        subject: 'Your renewal offer', snippet: 'Thanks, let us talk.', sentAt: now(), direction: $direction,
        folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false,
        bodyText: 'Thanks, let us talk.', bodyHtml: null,
        participants: [
            ['email_address' => $direction === EmailDirection::OUTBOUND ? $this->account->email_address : $other, 'name' => null, 'role' => 'from'],
            ['email_address' => $direction === EmailDirection::OUTBOUND ? $other : $this->account->email_address, 'name' => null, 'role' => 'to'],
        ],
        attachments: [], automatic: $report instanceof DeliveryReport ? FetchedEmailData::AUTOMATIC_REPORT : null, report: $report,
    );
    $this->store = fn (FetchedEmailData $data): Email => resolve(StoreEmailAction::class)->execute($this->account, $data);
    $this->unsubscribe = function (string $link): void {
        auth()->forgetGuards();
        resolve(CurrentWorkspace::class)->forget();
        $this->post($link)->assertOk();
        ($this->as)($this->owner);
    };
    $this->history = function (Enrollment $row, string $reason): void {
        $row->run->events()->create(['workspace_id' => $this->workspace->id, 'step_id' => $this->first, 'event_key' => "history:$reason", 'source' => 'system', 'reason' => $reason, 'occurred_at' => now()]);
    };
    $this->snapshot = fn (): array => DB::table('sequence_runs')->orderBy('id')->get(['id', 'state', 'step_id', 'expected_event', 'wake_at', 'attempts', 'suspended'])->map(static fn (object $run): array => (array) $run)->all();
    $this->states = function (array $states): void {
        foreach ($states as $id => $state) {
            DB::table('sequence_runs')->where('id', Enrollment::query()->findOrFail($id)->run_id)->update(['state' => $state, 'expected_event' => null]);
        }
    };
});

it('keeps a failed call distinct from a conversation', function (): void {
    ($this->publish)();
    [$emailed, $called] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'), ($this->record)('Globex renewal', 'gil@globex.test'));
    ($this->due)();
    $sent = ($this->command)($emailed, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    $skipped = ($this->command)($called, ['command' => 'skipped']);
    $outbound = ($this->store)(($this->mail)('thread-northwind', EmailDirection::OUTBOUND, 'lee@northwind.test'));
    ($this->list)()->call('select', $emailed->id)->call('link', $emailed->id, $outbound->id)->assertHasNoErrors();
    $this->travel(1)->hours();
    $inbound = ($this->mail)('thread-northwind', EmailDirection::INBOUND, 'lee@northwind.test');
    ($this->store)($inbound);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    $unanswered = ($this->command)($called, ['command' => 'no_answer', 'at' => '2027-01-06T10:00:00Z']);

    $before = ($this->report)();
    $rows = DB::table('sequence_run_events')->count();

    ($this->store)($inbound);
    $signal = DB::table('sequence_signals')->sole();
    new ProcessSignalJob($signal->workspace_id, $signal->id)->handle(resolve(ProcessSignal::class));
    foreach ([$sent, $skipped, $unanswered] as $record) {
        resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::COMMAND, ['records' => [$record]]);
    }
    ($this->due)();
    ($this->due)();

    expect(($this->events)($before))->toBe([
        'emails_sent' => [1, 1], 'replies' => [1, 1], 'calls_reached' => [0, 0], 'calls_not_reached' => [1, 1],
        'meetings' => [0, 0], 'opt_outs' => [0, 0], 'bounces' => [0, 0],
    ])
        ->and(($this->runs)($before, 'statuses'))->toBe(['waiting' => 0, 'review' => 0, 'paused' => 0, 'held' => 0, 'failed' => 0, 'active' => 0, 'finished' => 2])
        ->and(array_filter(($this->runs)($before, 'exits')))->toBe(['completed' => 1, 'replied' => 1])
        ->and(($this->report)())->toBe($before)
        ->and(DB::table('sequence_run_events')->count())->toBe($rows);
    ($this->list)()->call('select', $called->id)->assertSeeHtml('data-run-exit="completed"')->assertSee('Reached the last step')->assertDontSee('Completed every step');
});

it('counts every run a viewer may see once, in exactly one of seven statuses', function (): void {
    ($this->publish)();
    $names = ['Waiting', 'Review', 'Paused', 'Held', 'Failed', 'Active', 'Finished', 'Stopped', 'Removed'];
    $rows = array_combine($names, ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)("$name renewal"), $names)));
    ($this->due)();
    ($this->command)($rows['Paused'], ['command' => 'paused', 'reason' => 'On holiday']);
    ($this->command)($rows['Stopped'], ['command' => 'stopped', 'reason' => 'Changed plans']);
    ($this->states)([$rows['Waiting']->id => 'waiting', $rows['Review']->id => 'pending', $rows['Failed']->id => 'failed', $rows['Finished']->id => 'finished']);
    $blocked = (string) Str::ulid();
    DB::table('sequence_run_events')->insert(['id' => $blocked, 'workspace_id' => $this->workspace->id, 'run_id' => $rows['Held']->run_id, 'step_id' => $this->first,
        'event_key' => AutomationHold::eventKey('plan'), 'source' => 'system', 'reason' => 'blocked', 'occurred_at' => now()]);
    DB::table('sequence_runs')->where('id', $rows['Held']->run_id)->update(['state' => 'failed', 'expected_event' => "retry:$blocked"]);
    Opportunity::query()->whereKey($rows['Removed']->target_id)->delete();
    $member = ($this->member)();

    foreach ([$this->owner, $member] as $viewer) {
        $report = ($this->report)([], $viewer);
        $statuses = ($this->runs)($report, 'statuses');

        expect($statuses)->toBe(['waiting' => 1, 'review' => 1, 'paused' => 1, 'held' => 1, 'failed' => 1, 'active' => 1, 'finished' => 2])
            ->and($report['runs'])->toBe(8)->toBe(array_sum($statuses))->toBe(($this->list)([], $viewer)->viewData('rows')->count())
            ->and(array_sum(($this->runs)($report, 'exits')))->toBe($statuses['finished']);
    }
    $stranger = User::factory()->withWorkspace()->create();

    expect(fn () => ($this->report)([], $stranger))->toThrow(NotFoundHttpException::class)
        ->and(fn () => ($this->report)([], ($this->member)('Vera Viewer', WorkspaceRole::Viewer)))->not->toThrow(Throwable::class);
});

it('opens every total as exactly the runs behind it', function (): void {
    ($this->publish)();
    $names = ['Waiting', 'Paused', 'Active', 'Reached', 'Unanswered', 'Emailed', 'Stopped', 'Left'];
    $rows = array_combine($names, ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)("$name renewal", Str::lower($name).'@example.test'), $names)));
    ($this->due)();
    ($this->command)($rows['Paused'], ['command' => 'paused', 'reason' => 'On holiday']);
    ($this->command)($rows['Stopped'], ['command' => 'stopped', 'reason' => 'Changed plans']);
    ($this->command)($rows['Left'], ['command' => 'opted_out']);
    ($this->command)($rows['Left']->refresh(), ['command' => 'stopped', 'reason' => 'Asked us to stop']);
    foreach (['Reached', 'Unanswered', 'Emailed'] as $name) {
        ($this->command)($rows[$name], ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    }
    ($this->states)([$rows['Waiting']->id => 'waiting']);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    ($this->command)($rows['Reached'], ['command' => 'reached', 'at' => '2027-01-06T10:00:00Z']);
    ($this->command)($rows['Unanswered'], ['command' => 'no_answer', 'at' => '2027-01-06T10:00:00Z']);
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    $report = ($this->report)();
    $opened = [];

    foreach ([...$report['statuses'], ...$report['events'], ...$report['exits']] as $total) {
        $filter = array_diff_key($total['criteria'], ['sequence_id' => true]);
        $shown = ($this->list)($filter)->viewData('rows');
        $listed = $this->getJson('/api/v1/sequences/runs?'.http_build_query($total['criteria']))->assertOk()->json('total');
        $opened[$total['key']] = [$total['runs'], $shown->count(), $listed];
        expect(($this->report)($filter)['opened'])->toBe($total['runs']);
    }

    expect($opened)->toBe([
        'waiting' => [1, 1, 1], 'review' => [0, 0, 0], 'paused' => [1, 1, 1], 'held' => [0, 0, 0], 'failed' => [0, 0, 0], 'active' => [2, 2, 2], 'finished' => [4, 4, 4],
        'emails_sent' => [3, 3, 3], 'replies' => [0, 0, 0], 'calls_reached' => [1, 1, 1], 'calls_not_reached' => [1, 1, 1], 'meetings' => [0, 0, 0],
        'opt_outs' => [1, 1, 1], 'bounces' => [0, 0, 0],
        'completed' => [1, 1, 1], 'replied' => [0, 0, 0], 'meeting_booked' => [0, 0, 0], 'stage_reached' => [0, 0, 0], 'reached' => [1, 1, 1],
        'stopped' => [1, 1, 1], 'opted_out' => [1, 1, 1], 'bounced' => [0, 0, 0], 'dismissed' => [0, 0, 0],
    ])
        ->and(($this->list)(['status' => 'finished', 'outcome' => 'emails_sent'])->viewData('rows')->pluck('id')->sort()->values()->all())
        ->toBe(collect([$rows['Reached']->id, $rows['Unanswered']->id])->sort()->values()->all());
});

it('adds the seven statuses up to runs under a status filter and says how many runs the filters open', function (): void {
    ($this->publish)();
    $rows = ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)("$name renewal"), ['Waiting', 'Paused', 'Active', 'Busy']));
    ($this->due)();
    ($this->command)($rows[1], ['command' => 'paused', 'reason' => 'On holiday']);
    ($this->states)([$rows[0]->id => 'waiting']);
    ($this->as)($this->owner);

    $all = ($this->report)();
    $waiting = ($this->report)(['status' => 'waiting']);
    $card = json_decode(resolve(SequenceReportTool::class)->handle(new Request(['sequence_id' => $this->sequence->id, 'status' => 'waiting'])), true, flags: JSON_THROW_ON_ERROR);

    expect([$all['runs'], $all['opened'], array_sum(($this->runs)($all, 'statuses'))])->toBe([4, 4, 4])
        ->and([$waiting['runs'], $waiting['opened'], array_sum(($this->runs)($waiting, 'statuses'))])->toBe([4, 1, 4])
        ->and(json_encode($card, JSON_THROW_ON_ERROR))->toContain(trans_choice('sequences::report.opened', 4, ['opened' => 1, 'count' => 4]));
    ($this->list)(['status' => 'waiting'])->assertSeeHtml('data-insights-runs')->assertSee(trans_choice('sequences::report.opened', 4, ['opened' => 1, 'count' => 4]));
    ($this->list)()->assertSee(trans_choice('sequences::report.total', 4, ['count' => 4]))->assertDontSee(trans_choice('sequences::report.opened', 4, ['opened' => 4, 'count' => 4]));
});

it('gives each owner the number of runs that owner opens under the other filters, and runs with no owner a row of their own', function (): void {
    ($this->publish)();
    $tom = ($this->member)();
    $vera = ($this->member)('Vera Colleague');
    $names = ['Mine waiting', 'Mine waiting too', 'Mine active', 'Toms waiting', 'Veras active', 'Nobodys waiting', 'Nobodys active'];
    $rows = array_combine($names, ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)($name), $names)));
    ($this->due)();
    $rows['Toms waiting']->update(['owner_id' => $tom->id]);
    $rows['Veras active']->update(['owner_id' => $vera->id]);
    DB::table('sequence_enrollments')->whereIn('id', [$rows['Nobodys waiting']->id, $rows['Nobodys active']->id])->update(['owner_id' => null]);
    ($this->states)(array_fill_keys(array_map(static fn (string $name): string => $rows[$name]->id, ['Mine waiting', 'Mine waiting too', 'Toms waiting', 'Nobodys waiting']), 'waiting'));
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    $opened = [];

    foreach (($this->report)(['status' => 'waiting'])['owners'] as $owner) {
        $filter = array_diff_key($owner['criteria'], ['sequence_id' => true]);
        $opened[$owner['id']] = [
            $owner['runs'], ($this->list)($filter)->viewData('rows')->count(),
            $this->getJson('/api/v1/sequences/runs?'.http_build_query($owner['criteria']))->assertOk()->json('total'), ($this->report)($filter)['opened'],
        ];
    }
    $nobody = ($this->list)(['owner' => 'none']);

    expect($opened)->toBe([$this->owner->id => [2, 2, 2, 2], $tom->id => [1, 1, 1, 1], $vera->id => [0, 0, 0, 0], 'none' => [1, 1, 1, 1]])
        ->and(array_column(($this->report)()['owners'], 'runs', 'id'))->toBe([$this->owner->id => 3, $tom->id => 1, $vera->id => 1, 'none' => 2])
        ->and(($this->report)(['owner' => 'none'])['filters']['owner'])->toBe('none')
        ->and($nobody->viewData('rows')->pluck('id')->sort()->values()->all())->toBe(collect([$rows['Nobodys waiting']->id, $rows['Nobodys active']->id])->sort()->values()->all());
    $nobody->assertSeeHtml('data-owner-choice="none"')->assertSee(__('sequences::report.no_owner'));
});

it('lists the runs of one owner on every surface', function (): void {
    ($this->publish)();
    $tom = ($this->member)();
    [$mine, $toms] = ($this->enroll)(($this->record)('Northwind renewal'), ($this->record)('Globex renewal'));
    $toms->update(['owner_id' => $tom->id]);
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    $input = ['sequence_id' => $this->sequence->id, 'owner' => $tom->id];

    $rest = $this->getJson('/api/v1/sequences/runs?'.http_build_query($input))->assertOk()->json('data.*.id');
    $mcp = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list-sequence-runs-tool', 'arguments' => $input]])->assertOk()->json('result.structuredContent.data.*.id');
    ($this->as)($this->owner);
    $chat = array_column(json_decode(resolve(ListSequenceRunsTool::class)->handle(new Request([...$input, 'lookup' => true])), true, flags: JSON_THROW_ON_ERROR)['data'], 'id');

    expect([$rest, $mcp, $chat, ($this->list)(['owner' => $tom->id])->viewData('rows')->pluck('id')->all()])->toBe([[$toms->id], [$toms->id], [$toms->id], [$toms->id]])
        ->and($mine->owner_id)->toBe($this->owner->id);
    ($this->list)(['owner' => $tom->id])->assertSeeHtml("recipient-count', 2)");
});

it('keeps a run a person stopped under stopped when its email bounces afterwards, and still counts the bounce', function (): void {
    ($this->publish)();
    [$late, $early] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'), ($this->record)('Globex renewal', 'gil@globex.test'));
    ($this->due)();
    foreach ([[$late, 'thread-northwind', 'lee@northwind.test'], [$early, 'thread-globex', 'gil@globex.test']] as [$row, $thread, $address]) {
        ($this->command)($row, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
        ($this->list)()->call('select', $row->id)->call('link', $row->id, ($this->store)(($this->mail)($thread, EmailDirection::OUTBOUND, $address))->id)->assertHasNoErrors();
    }
    $bounce = fn (string $thread, string $address): Email => ($this->store)(($this->mail)($thread, EmailDirection::INBOUND, 'mailer-daemon@mail.test',
        new DeliveryReport([['recipient' => $address, 'action' => 'failed', 'status' => '5.1.1']])));

    $bounce('thread-globex', 'gil@globex.test');
    $this->travel(1)->hours();
    ($this->command)($early->refresh(), ['command' => 'stopped', 'reason' => 'The address is dead']);
    ($this->command)($late->refresh(), ['command' => 'stopped', 'reason' => 'Changed plans']);
    $this->travel(1)->hours();
    $bounce('thread-northwind', 'lee@northwind.test');
    $report = ($this->report)();

    expect(array_filter(($this->runs)($report, 'exits')))->toBe(['stopped' => 1, 'bounced' => 1])
        ->and(($this->events)($report)['bounces'])->toBe([2, 2])
        ->and(($this->list)(['outcome' => 'bounces'])->viewData('rows')->count())->toBe(2)
        ->and(($this->list)(['outcome' => 'bounced'])->viewData('rows')->pluck('id')->all())->toBe([$early->id]);
    ($this->list)()->call('select', $late->id)->assertSeeHtml('data-run-exit="stopped"');
    ($this->list)()->call('select', $early->id)->assertSeeHtml('data-run-exit="bounced"');
});

it('gives a finished run the same reason in the totals and on its detail, and counts every status and event it maps', function (): void {
    ($this->publish)();
    $names = ['Completed', 'Replied', 'Meeting', 'Stage', 'Reached', 'Dismissed', 'Stopped', 'Left', 'Bounced', 'Bounced late', 'Left late', 'Approval'];
    $rows = array_combine($names, ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)("$name renewal", Str::slug($name).'@example.test'), $names)));
    ($this->due)();
    ($this->history)($rows['Meeting'], 'meeting_booked');
    ($this->history)($rows['Bounced'], 'bounced');
    ($this->command)($rows['Left'], ['command' => 'opted_out']);
    foreach (['Stopped', 'Left', 'Bounced', 'Bounced late', 'Left late'] as $name) {
        ($this->command)($rows[$name]->refresh(), ['command' => 'stopped', 'reason' => 'Changed plans']);
    }
    ($this->states)([
        $rows['Completed']->id => 'finished', $rows['Replied']->id => 'replied', $rows['Meeting']->id => 'meeting_booked',
        $rows['Stage']->id => 'stage_reached', $rows['Reached']->id => 'reached', $rows['Dismissed']->id => 'dismissed',
    ]);
    DB::table('sequence_runs')->where('id', $rows['Approval']->run_id)->update(['state' => 'waiting', 'expected_event' => 'wait:approval']);
    $this->travel(1)->hours();
    ($this->history)($rows['Bounced late'], 'bounced');
    ($this->history)($rows['Left late'], 'opted_out');
    $report = ($this->report)();
    $expected = [
        'Completed' => 'completed', 'Replied' => 'replied', 'Meeting' => 'meeting_booked', 'Stage' => 'stage_reached', 'Reached' => 'reached', 'Dismissed' => 'dismissed',
        'Stopped' => 'stopped', 'Left' => 'opted_out', 'Bounced' => 'bounced', 'Bounced late' => 'stopped', 'Left late' => 'stopped', 'Approval' => null,
    ];
    $counted = $shown = array_fill_keys($names, null);
    foreach (SequenceReportQuery::EXITS as $exit) {
        foreach (($this->list)(['outcome' => $exit])->viewData('rows') as $row) {
            $counted[array_search($row->id, array_map(static fn (Enrollment $row): string => $row->id, $rows), true)] = $exit;
        }
    }
    foreach ($rows as $name => $row) {
        $shown[$name] = SequenceReportQuery::exit(Enrollment::query()->with('run.events')->findOrFail($row->id));
    }

    expect($counted)->toBe($expected)->and($shown)->toBe($expected)
        ->and(($this->runs)($report, 'exits'))->toBe([
            'completed' => 1, 'replied' => 1, 'meeting_booked' => 1, 'stage_reached' => 1, 'reached' => 1, 'stopped' => 3, 'opted_out' => 1, 'bounced' => 1, 'dismissed' => 1,
        ])
        ->and(($this->runs)($report, 'statuses'))->toBe(['waiting' => 0, 'review' => 1, 'paused' => 0, 'held' => 0, 'failed' => 0, 'active' => 0, 'finished' => 11])
        ->and(Arr::only(($this->events)($report), ['meetings', 'opt_outs', 'bounces']))->toBe(['meetings' => [1, 1], 'opt_outs' => [2, 2], 'bounces' => [2, 2]])
        ->and(($this->list)(['status' => 'review'])->viewData('rows')->pluck('id')->all())->toBe([$rows['Approval']->id])
        ->and(($this->list)(['outcome' => 'meetings'])->viewData('rows')->pluck('id')->all())->toBe([$rows['Meeting']->id]);
});

it('counts an opt-out the recipient confirmed on the unsubscribe link or a member added in settings, once for each run', function (): void {
    ($this->publish)();
    [$linked, $added, $logged, $bounced] = ($this->enroll)(
        ($this->record)('Northwind renewal', 'lee@northwind.test'), ($this->record)('Globex renewal', 'gil@globex.test'),
        ($this->record)('Initech renewal', 'ivy@initech.test'), ($this->record)('Hooli renewal', 'hal@hooli.test'),
    );
    ($this->due)();
    $before = ($this->snapshot)();
    $optOuts = fn (): array => DB::table('sequence_run_events')->where('reason', 'opted_out')->orderBy('run_id')->pluck('run_id')->all();

    ($this->unsubscribe)($link = UnsubscribeLink::for($this->workspace, 'lee@northwind.test'));
    $once = [$optOuts(), ($this->events)(($this->report)())['opt_outs']];
    ($this->unsubscribe)($link);
    ($this->unsubscribe)(UnsubscribeLink::for($this->workspace, 'Lee@Northwind.test'));
    resolve(AddSuppression::class)->execute($this->owner, 'gil@globex.test');
    ($this->command)($logged, ['command' => 'opted_out']);
    resolve(SuppressAddress::class)->execute($this->workspace, 'hal@hooli.test', SequenceSuppression::BOUNCED, 'signal:'.Str::ulid());
    resolve(AddSuppression::class)->execute($this->owner, 'ivy@initech.test');

    expect($once)->toBe([[$linked->run_id], [1, 1]])
        ->and($optOuts())->toBe(collect([$linked->run_id, $added->run_id, $logged->run_id])->sort()->values()->all())
        ->and(($this->events)(($this->report)())['opt_outs'])->toBe([3, 3])
        ->and(DB::table('sequence_run_events')->where('run_id', $bounced->run_id)->whereIn('reason', ['opted_out', 'bounced'])->count())->toBe(0)
        ->and(($this->snapshot)())->toBe($before)
        ->and(DB::table('sequence_run_events')->where('run_id', $linked->run_id)->where('reason', 'opted_out')->first(['actor_id', 'step_id']))->toEqual((object) ['actor_id' => null, 'step_id' => $this->first]);

    ($this->command)($linked->refresh(), ['command' => 'stopped', 'reason' => 'Asked us to stop']);

    expect(array_filter(($this->runs)(($this->report)(), 'exits')))->toBe(['opted_out' => 1]);
    ($this->list)()->call('select', $linked->id)->assertSeeHtml('data-run-exit="opted_out"');
});

it('records an opt-out on a paused, held or failed run without moving it or changing what it waits for', function (): void {
    ($this->publish)();
    $names = ['Waiting', 'Paused', 'Held', 'Failed'];
    $rows = array_combine($names, ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)("$name renewal", Str::lower($name).'@example.test'), $names)));
    ($this->due)();
    ($this->command)($rows['Paused'], ['command' => 'paused', 'reason' => 'On holiday']);
    ($this->states)([$rows['Waiting']->id => 'waiting']);
    foreach (['Held' => AutomationHold::eventKey('plan'), 'Failed' => 'blocked:workspace:'.Str::ulid()] as $name => $key) {
        $blocked = $rows[$name]->run->events()->create(['workspace_id' => $this->workspace->id, 'step_id' => $this->first, 'event_key' => $key, 'source' => 'system', 'reason' => 'blocked', 'occurred_at' => now()]);
        DB::table('sequence_runs')->where('id', $rows[$name]->run_id)->update(['state' => 'failed', 'expected_event' => "retry:$blocked->id"]);
    }
    $seen = fn (): array => [
        ($this->snapshot)(), ($this->runs)(($this->report)(), 'statuses'),
        array_map(fn (Enrollment $row): array => Arr::only(($this->list)()->call('select', $row->id)->viewData('progress'), ['state', 'hold', 'automation']), $rows),
        ($this->list)()->call('select', $rows['Failed']->id)->viewData('recovery'),
    ];
    $before = $seen();
    $this->travel(1)->minutes();

    foreach ($names as $name) {
        ($this->unsubscribe)(UnsubscribeLink::for($this->workspace, Str::lower($name).'@example.test'));
    }

    expect(DB::table('sequence_run_events')->where('reason', 'opted_out')->count())->toBe(4)
        ->and($seen())->toBe($before)
        ->and($before[3])->toBe(__('sequences::progress.restore_workspace'))
        ->and($before[1])->toBe(['waiting' => 1, 'review' => 0, 'paused' => 1, 'held' => 1, 'failed' => 1, 'active' => 0, 'finished' => 0]);
});

it('counts one opt-out for a run whose recipient used the link before a member logged it', function (): void {
    ($this->publish)();
    [$row] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'));
    ($this->due)();

    ($this->unsubscribe)(UnsubscribeLink::for($this->workspace, 'lee@northwind.test'));
    ($this->command)($row->refresh(), ['command' => 'opted_out']);

    expect(($this->events)(($this->report)())['opt_outs'])->toBe([1, 1]);
});

it('keeps saying when a failed step is tried again after the recipient opts out', function (): void {
    ($this->publish)();
    [$row] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'));
    ($this->due)();
    $row->run->events()->create(['workspace_id' => $this->workspace->id, 'step_id' => $this->first, 'event_key' => 'retrying:'.Str::ulid(), 'source' => 'system', 'reason' => 'retrying', 'occurred_at' => now()]);
    DB::table('sequence_runs')->where('id', $row->run_id)->update(['state' => 'waiting', 'expected_event' => null, 'wake_at' => now()->addMinutes(5)]);
    $detail = fn (): Testable => ($this->list)()->call('select', $row->id);

    $detail()->assertSee('Next attempt:');
    ($this->unsubscribe)(UnsubscribeLink::for($this->workspace, 'lee@northwind.test'));

    $detail()->assertSee('Next attempt:');
});

it('calls a run that ended on a reached call reached by phone in its row, its header and its exit', function (): void {
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'call', 'title' => 'First call'],
        ['id' => $this->second, 'kind' => 'call', 'title' => 'Second call', 'gap' => 2],
    ]);
    [$reached] = ($this->enroll)(($this->record)('Northwind renewal'));
    ($this->due)();
    ($this->command)($reached, ['command' => 'reached', 'at' => '2027-01-04T09:00:00Z']);
    ($this->as)($this->owner);
    $label = __('sequences::report.exit.reached');

    $detail = ($this->list)()->call('select', $reached->id);
    $table = resolve(ListSequenceRunsTool::class)->handle(new Request(['sequence_id' => $this->sequence->id]));

    $detail->assertSeeHtml(["data-row-state>$label<", "data-run-state>$label<", 'data-run-exit="reached"'])->assertSee(__('sequences::progress.reached'));
    expect([$label, __('sequences::progress.reached')])->toBe(['Reached by phone', 'Conversation'])
        ->and($table)->toContain($label)->not->toContain('"state":"'.__('sequences::progress.reached').'"');
});

it('opens each total through its url as the runs behind it', function (): void {
    ($this->publish)();
    $rows = ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)("$name renewal"), ['Waiting', 'Paused', 'Active', 'Stopped']));
    ($this->due)();
    ($this->command)($rows[1], ['command' => 'paused', 'reason' => 'On holiday']);
    ($this->command)($rows[2], ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    ($this->command)($rows[3], ['command' => 'stopped', 'reason' => 'Changed plans']);
    ($this->states)([$rows[0]->id => 'waiting', $rows[2]->id => 'open']);
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    $input = ['sequence_id' => $this->sequence->id];

    $rest = $this->getJson("/api/v1/sequences/{$this->sequence->id}/report")->assertOk()->json('data');
    $mcp = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'sequence-report-tool', 'arguments' => $input]])->assertOk()->json('result.structuredContent.data.0');
    ($this->as)($this->owner);
    $chat = json_decode(resolve(SequenceReportTool::class)->handle(new Request([...$input, 'lookup' => true])), true, flags: JSON_THROW_ON_ERROR)['data'][0];
    $opened = [];

    foreach (['rest' => $rest, 'mcp' => $mcp, 'chat' => $chat] as $surface => $report) {
        foreach ([...$report['statuses'], ...$report['events'], ...$report['exits'], ...$report['owners']] as $total) {
            parse_str((string) parse_url((string) $total['url'], PHP_URL_QUERY), $query);
            $shown = ($this->list)(Arr::only($query, ['status', 'outcome', 'owner']))->viewData('rows');
            $opened[$surface][$total['key'] ?? 'owner'] = [$total['runs'], $shown->count()];
            expect(parse_url((string) $total['url'], PHP_URL_PATH))->toEndWith("/sequences/{$this->sequence->id}")->and($query['tab'] ?? null)->toBe('recipients');
        }
    }
    $expected = [
        'waiting' => [1, 1], 'review' => [0, 0], 'paused' => [1, 1], 'held' => [0, 0], 'failed' => [0, 0], 'active' => [1, 1], 'finished' => [1, 1],
        'emails_sent' => [1, 1], 'replies' => [0, 0], 'calls_reached' => [0, 0], 'calls_not_reached' => [0, 0], 'meetings' => [0, 0], 'opt_outs' => [0, 0], 'bounces' => [0, 0],
        'completed' => [0, 0], 'replied' => [0, 0], 'meeting_booked' => [0, 0], 'stage_reached' => [0, 0], 'reached' => [0, 0], 'stopped' => [1, 1],
        'opted_out' => [0, 0], 'bounced' => [0, 0], 'dismissed' => [0, 0], 'owner' => [4, 4],
    ];

    expect($opened)->toBe(['rest' => $expected, 'mcp' => $expected, 'chat' => $expected]);
});

it('says how many runs hold the events of a total when the two numbers differ, and narrows every total to one owner', function (): void {
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'call', 'title' => 'First call'],
        ['id' => $this->second, 'kind' => 'call', 'title' => 'Second call', 'gap' => 2],
    ]);
    $member = ($this->member)();
    [$twice, $once] = ($this->enroll)(($this->record)('Northwind renewal'), ($this->record)('Globex renewal'));
    $once->update(['owner_id' => $member->id]);
    ($this->due)();
    ($this->command)($twice, ['command' => 'no_answer', 'at' => '2027-01-04T09:00:00Z']);
    ($this->command)($once, ['command' => 'no_answer', 'at' => '2027-01-04T09:00:00Z']);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    ($this->command)($twice, ['command' => 'no_answer', 'at' => '2027-01-06T10:00:00Z']);

    $report = ($this->report)();
    $mine = ($this->report)(['owner' => $this->owner->id]);

    expect(($this->events)($report)['calls_not_reached'])->toBe([3, 2])
        ->and(($this->events)($mine)['calls_not_reached'])->toBe([2, 1])
        ->and($mine['runs'])->toBe(1)
        ->and(array_column($report['owners'], 'runs', 'name'))->toBe(['Olivia Owner' => 1, 'Tom Teammate' => 1])
        ->and($mine['events'][3]['criteria'])->toBe(['sequence_id' => $this->sequence->id, 'outcome' => 'calls_not_reached', 'owner' => $this->owner->id]);
    ($this->list)(['outcome' => 'calls_not_reached'])->assertSeeHtml('data-active-filter="calls_not_reached"')
        ->assertSee(trans_choice('sequences::report.in_runs', 2, ['events' => 3]));
});

it('counts a real send once and keeps an uncertain one under held until its owner settles it', function (): void {
    Bus::fake([SendEmailJob::class]);
    $requests = 0;
    $fails = true;
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('sendMessage')->andReturnUsing(function (array $data) use (&$requests, &$fails): array {
        $requests++;
        throw_if($fails, new RuntimeException('Connection reset by peer'));

        return ['provider_message_id' => "provider-$requests", 'thread_id' => 'thread-offer', 'rfc_message_id' => $data['rfc_message_id']];
    });
    $service->shouldReceive('findSentMessage')->andReturn(null);
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => '<p>Hello, the offer is attached.</p>'],
        ['id' => $this->second, 'kind' => 'call', 'title' => 'Call about the offer', 'gap' => 2, 'unit' => 'business'],
    ]);
    $editor = fn (): Testable => livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id]);
    $editor()->call('activate', $editor()->viewData('authority')['digest'])->assertHasNoErrors();
    $editor()->call('consent', $this->account->id)->assertHasNoErrors();
    $work = function (Email $email): void {
        try {
            new SendEmailJob($email->id)->handle(resolve(EmailSendingService::class), resolve(LinkEmailAction::class));
        } catch (RuntimeException) {
        }
    };
    $mailOf = fn (Enrollment $row): Email => Email::query()->where('workspace_id', $this->workspace->id)->where('creation_source', EmailCreationSource::SEQUENCE)
        ->whereNot('status', EmailStatus::DRAFT)->whereIn('id', DB::table('sequence_messages')->where('run_id', $row->run_id)->pluck('email_id'))->sole();
    $start = function (string $name, string $address) use ($mailOf): array {
        $record = ($this->record)($name, $address);
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$record->id => 'opportunity'])
            ->call('recipient', $record->id, $record->contact_id)->set("rows.{$record->id}.address", $address)->call('start')->assertHasNoErrors();
        $row = Enrollment::query()->where('target_id', $record->id)->sole();
        ($this->due)();
        $this->artisan('email:dispatch-outbox')->assertSuccessful();

        return [$row, $mailOf($row)];
    };

    [$doubtful, $unsure] = $start('Northwind renewal', 'lee@northwind.test');
    $work($unsure);
    $work($unsure);
    $held = ($this->report)();
    $fails = false;
    [$delivered, $mail] = $start('Globex renewal', 'gil@globex.test');
    $work($mail);
    $work($mail);
    ($this->due)();
    $sent = ($this->report)();
    ($this->list)()->call('select', $doubtful->id)
        ->call('settle', $doubtful->id, DB::table('sequence_messages')->where('run_id', $doubtful->run_id)->value('id'), 'sent', '2027-01-04T09:00')->assertHasNoErrors();

    expect([($this->events)($held)['emails_sent'], ($this->runs)($held, 'statuses')['held'], ($this->runs)($held, 'statuses')['failed']])->toBe([[0, 0], 1, 0])
        ->and([($this->events)($sent)['emails_sent'], ($this->runs)($sent, 'statuses')['held'], $mail->refresh()->status])->toBe([[1, 1], 1, EmailStatus::SENT])
        ->and($requests)->toBe(2)
        ->and([($this->events)(($this->report)())['emails_sent'], ($this->runs)(($this->report)(), 'statuses')['held']])->toBe([[2, 2], 0])
        ->and(DB::table('sequence_run_events')->where('run_id', $delivered->run_id)->where('reason', 'message_sent')->count())->toBe(1);
});

it('tells a viewer nothing about a run it may not see', function (): void {
    ($this->publish)();
    [$kept, $gone] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'), ($this->record)('Initech buyout', 'ivy@initech.test'));
    ($this->due)();
    ($this->command)($gone, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    Opportunity::query()->whereKey($gone->target_id)->delete();
    $member = ($this->member)();
    ($this->as)($member);
    $secrets = ['Initech', 'ivy@initech.test', $gone->id, $gone->target_id];

    $report = ($this->report)([], $member);
    $tool = resolve(SequenceReportTool::class)->handle(new Request(['sequence_id' => $this->sequence->id]));
    $refused = resolve(SequenceReportTool::class)->handle(new Request(['sequence_id' => $this->sequence->id, 'owner' => (string) Str::ulid()]));
    $list = ($this->list)(['outcome' => 'emails_sent'], $member);
    $search = ($this->list)([], $member)->set('search', 'Initech');
    $runs = resolve(ListSequenceRunsTool::class)->handle(new Request(['sequence_id' => $this->sequence->id, 'outcome' => 'emails_sent']));
    $preview = resolve(PreviewEnrollmentTool::class)->handle(new Request(['records' => [['sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $gone->target_id]]]));
    expect($report['runs'])->toBe(1)
        ->and(($this->events)($report)['emails_sent'])->toBe([0, 0])
        ->and($list->viewData('rows')->count())->toBe(0)
        ->and($search->viewData('rows')->count())->toBe(0)
        ->and(json_decode($refused, true))->toHaveKey('error')
        ->and(Arr::only(json_decode($preview, true)['data'][0], ['name', 'disposition', 'targets', 'people', 'addresses']))
        ->toBe(['name' => 'Record unavailable', 'disposition' => 'skip', 'targets' => [], 'people' => [], 'addresses' => []]);
    foreach ($secrets as $secret) {
        expect(json_encode($report, JSON_THROW_ON_ERROR).$tool.$refused.$runs.$list->html().$search->html())->not->toContain($secret);
    }
    foreach (['Initech', 'ivy@initech.test', $gone->id] as $secret) {
        expect($preview)->not->toContain($secret);
    }
    expect($kept->refresh()->protected_values['target'])->toBe('Northwind renewal');
});

it('takes the same number of queries for five runs as for two hundred', function (): void {
    ($this->publish)();
    $count = function (Closure $work): int {
        $queries = 0;
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });
        $start = $queries;
        $work();

        return $queries - $start;
    };
    $grow = function (int $to): void {
        $have = Enrollment::query()->count();
        $rows = ($this->enroll)(...array_map(fn (int $index): Opportunity => ($this->record)("Renewal $index"), range($have + 1, $to)));
        $events = [];
        foreach ($rows as $index => $row) {
            foreach (['sent', 'no_answer', 'opted_out'] as $reason) {
                $events[] = ['id' => (string) Str::ulid(), 'workspace_id' => $this->workspace->id, 'run_id' => $row->run_id, 'step_id' => $this->first,
                    'event_key' => "history:$reason", 'source' => 'web', 'reason' => $reason, 'occurred_at' => now()];
            }
            DB::table('sequence_runs')->where('id', $row->run_id)->update(['state' => ['waiting', 'open', 'paused', 'failed', 'stopped', 'finished', 'reached'][$index % 7], 'expected_event' => null]);
        }
        DB::table('sequence_run_events')->insert($events);
    };
    $measure = fn (): array => [
        'report' => $count(fn () => ($this->report)()),
        'filtered' => $count(fn () => ($this->report)(['status' => 'finished', 'outcome' => 'opt_outs', 'owner' => $this->owner->id])),
        'list' => $count(fn () => ($this->list)()),
    ];

    $grow(5);
    $few = $measure();
    $grow(200);
    $many = $measure();

    expect(($this->report)()['runs'])->toBe(200)
        ->and($many)->toBe($few)
        ->and($few['report'])->toBeLessThanOrEqual(8);
});

it('rejects a filter value nobody defined on every surface and drops it from a link', function (string $filter, string $value): void {
    ($this->publish)();
    ($this->enroll)(($this->record)('Northwind renewal'));
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    $input = ['sequence_id' => $this->sequence->id, $filter => $value];

    $rest = $this->getJson("/api/v1/sequences/{$this->sequence->id}/report?".http_build_query([$filter => $value]));
    $runs = $this->getJson('/api/v1/sequences/runs?'.http_build_query($input));
    $mcp = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'sequence-report-tool', 'arguments' => $input]]);
    ($this->as)($this->owner);
    $chat = json_decode(resolve(SequenceReportTool::class)->handle(new Request($input)), true, flags: JSON_THROW_ON_ERROR);
    $panel = ($this->list)([$filter => $value]);

    $rest->assertUnprocessable()->assertJsonValidationErrors($filter)->assertJsonMissingValidationErrors("row.$filter");
    $runs->assertUnprocessable()->assertJsonValidationErrors($filter)->assertJsonMissingValidationErrors("row.$filter");
    $mcp->assertOk()->assertJsonPath('result.isError', true);
    expect($chat)->toHaveKey('error')->not->toHaveKey('data')
        ->and(fn () => ($this->report)([$filter => $value]))->toThrow(ValidationException::class)
        ->and($panel->get($filter))->toBe('')
        ->and($panel->viewData('rows')->count())->toBe(1);
})->with([['status', 'successful'], ['outcome', 'conversations'], ['owner', '01jz8x0m6v1b4n7q2r5t8w9y3a']]);

it('states why a run ended and what happens next on its detail', function (): void {
    ($this->publish)();
    [$waiting, $stopped] = ($this->enroll)(($this->record)('Northwind renewal'), ($this->record)('Globex renewal'));
    ($this->due)();
    ($this->command)($waiting, ['command' => 'sent', 'at' => '2027-01-04T08:30:00Z']);
    ($this->command)($stopped, ['command' => 'stopped', 'reason' => 'Changed plans']);

    $ended = ($this->list)()->call('select', $stopped->id);
    $next = ($this->list)()->call('select', $waiting->id);

    $ended->assertSeeHtml('data-run-exit="stopped"')->assertSee(__('sequences::report.exit.stopped'))->assertDontSeeHtml('data-run-next');
    $next->assertSeeHtml('data-run-next')->assertDontSeeHtml('data-run-exit')
        ->assertSee(__('sequences::report.next.waiting', ['step' => 'Call about the offer', 'time' => 'Wed 6 Jan 2027, 09:00']))
        ->assertSeeHtml('data-step-actor')->assertSee('Olivia Owner');
    expect($ended->viewData('progress')['exit'])->toBe('stopped')
        ->and($next->viewData('progress')['exit'])->toBeNull();
});
