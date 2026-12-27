<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\Locales;
use Dom\HTMLDocument;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Tools\Sequences\ListSequenceRunsTool;
use Relaticle\Chat\Tools\Sequences\PreviewEnrollmentTool;
use Relaticle\Chat\Tools\Sequences\SequenceReportTool;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\EmailSendingService;
use Relaticle\Sequences\Actions\AddSuppression;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

mutates(SequenceReportQuery::class, Recipients::class, SuppressAddress::class);

beforeEach(sequenceReportFixture());

it('counts a task somebody did apart from a conversation', function (): void {
    ($this->publish)();
    [$emailed, $called] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'), ($this->record)('Globex renewal', 'gil@globex.test'));
    ($this->due)();
    $sent = ($this->command)($emailed, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    $skipped = ($this->command)($called, ['command' => 'skipped']);
    ($this->store)(($this->mail)('thread-northwind', EmailDirection::OUTBOUND, 'lee@northwind.test'));
    $this->travel(1)->hours();
    $inbound = ($this->mail)('thread-northwind', EmailDirection::INBOUND, 'lee@northwind.test');
    ($this->store)($inbound);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    $completed = ($this->command)($called, ['command' => 'completed', 'at' => '2027-01-06T10:00:00Z']);

    $before = ($this->report)();
    $rows = DB::table('sequence_run_events')->count();

    ($this->store)($inbound);
    $signal = DB::table('sequence_signals')->where('kind', 'reply')->sole();
    new ProcessSignalJob($signal->workspace_id, $signal->id)->handle(resolve(ProcessSignal::class));
    foreach ([$sent, $skipped, $completed] as $record) {
        resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::COMMAND, ['records' => [$record]]);
    }
    ($this->due)();
    ($this->due)();

    expect(($this->events)($before))->toBe([
        'emails_sent' => [1, 1], 'replies' => [1, 1], 'contacts_made' => [0, 0],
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
    $names = array_flip(array_map(static fn (Enrollment $row): string => $row->id, $rows));
    $order = ($this->list)([], $member)->viewData('rows')->map(static fn (Enrollment $row): string => $names[$row->id])->values();
    expect($order->take(3)->all())->toEqualCanonicalizing(['Review', 'Held', 'Failed'])
        ->and($order[3])->toBe('Active')
        ->and($order->last())->toBe('Stopped');
    livewire(Sequences::class)->assertSee(['7 in progress', '3 need a decision'])->assertSeeHtml('tab=recipients&amp;status=decision');
    $undecided = ($this->list)(['status' => 'decision'], $member)->assertViewHas('undecided', 3)->assertSee(['Needs a decision', '3 of 8 enrollments']);
    expect($undecided->viewData('rows')->map(static fn (Enrollment $row): string => $names[$row->id])->all())->toEqualCanonicalizing(['Review', 'Held', 'Failed'])
        ->and($undecided->set('owner', $member->id)->viewData('rows'))->toBeEmpty()
        ->and($undecided->call('clearFilters')->viewData('rows'))->toHaveCount(8);
    $this->actingAs(($this->member)('Vic Viewer', WorkspaceRole::Viewer));
    livewire(Sequences::class)->assertSee('3 need a decision')->assertSeeHtml('tab=recipients&amp;status=decision');
    $stranger = User::factory()->withWorkspace()->create();

    expect(fn () => ($this->report)([], $stranger))->toThrow(NotFoundHttpException::class)
        ->and(fn () => ($this->report)([], ($this->member)('Vera Viewer', WorkspaceRole::Viewer)))->not->toThrow(Throwable::class);
});

it('opens every total as exactly the runs behind it', function (): void {
    ($this->publish)();
    $names = ['Waiting', 'Paused', 'Active', 'Contacted', 'Unanswered', 'Emailed', 'Stopped', 'Left'];
    $rows = array_combine($names, ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)("$name renewal", Str::lower($name).'@example.test'), $names)));
    ($this->due)();
    ($this->command)($rows['Paused'], ['command' => 'paused', 'reason' => 'On holiday']);
    ($this->command)($rows['Stopped'], ['command' => 'stopped', 'reason' => 'Changed plans']);
    ($this->command)($rows['Left'], ['command' => 'opted_out']);
    ($this->command)($rows['Left']->refresh(), ['command' => 'stopped', 'reason' => 'Asked us to stop']);
    foreach (['Contacted', 'Unanswered', 'Emailed'] as $name) {
        ($this->command)($rows[$name], ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    }
    ($this->states)([$rows['Waiting']->id => 'waiting']);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    ($this->command)($rows['Contacted'], ['command' => 'contacted', 'at' => '2027-01-06T10:00:00Z']);
    ($this->command)($rows['Unanswered'], ['command' => 'completed', 'at' => '2027-01-06T10:00:00Z']);
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    $report = ($this->report)();
    $opened = [];

    foreach ([...$report['statuses'], ...$report['events'], ...$report['exits']] as $total) {
        $filter = array_diff_key($total['criteria'], ['sequence_id' => true]);
        $shown = ($this->list)($filter)->viewData('rows');
        auth()->forgetGuards();
        $listed = $this->getJson('/api/v1/sequences/runs?'.http_build_query($total['criteria']))->assertOk()->json('total');
        $opened[$total['key']] = [$total['runs'], $shown->count(), $listed];
        expect(($this->report)($filter)['opened'])->toBe($total['runs']);
    }

    expect($opened)->toBe([
        'waiting' => [1, 1, 1], 'review' => [0, 0, 0], 'paused' => [1, 1, 1], 'held' => [0, 0, 0], 'failed' => [0, 0, 0], 'active' => [2, 2, 2], 'finished' => [4, 4, 4],
        'emails_sent' => [3, 3, 3], 'replies' => [0, 0, 0], 'contacts_made' => [1, 1, 1], 'meetings' => [0, 0, 0],
        'opt_outs' => [1, 1, 1], 'bounces' => [0, 0, 0],
        'completed' => [1, 1, 1], 'replied' => [0, 0, 0], 'meeting_booked' => [0, 0, 0], 'stage_reached' => [0, 0, 0], 'contacted' => [1, 1, 1],
        'stopped' => [1, 1, 1], 'opted_out' => [1, 1, 1], 'bounced' => [0, 0, 0], 'dismissed' => [0, 0, 0],
    ])
        ->and(($this->list)(['status' => 'finished', 'outcome' => 'emails_sent'])->viewData('rows')->pluck('id')->sort()->values()->all())
        ->toBe(collect([$rows['Contacted']->id, $rows['Unanswered']->id])->sort()->values()->all());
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
        $shown = ($this->list)($filter)->viewData('rows')->count();
        auth()->forgetGuards();
        $listed = $this->getJson('/api/v1/sequences/runs?'.http_build_query($owner['criteria']))->assertOk()->json('total');
        $opened[$owner['id']] = [$owner['runs'], $shown, $listed, ($this->report)($filter)['opened']];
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

    auth()->forgetGuards();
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
        ($this->store)(($this->mail)($thread, EmailDirection::OUTBOUND, $address));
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
    $names = ['Completed', 'Replied', 'Meeting', 'Stage', 'Contacted', 'Dismissed', 'Stopped', 'Left', 'Bounced', 'Bounced late', 'Left late', 'Approval'];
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
        $rows['Stage']->id => 'stage_reached', $rows['Contacted']->id => 'contacted', $rows['Dismissed']->id => 'dismissed',
    ]);
    DB::table('sequence_runs')->where('id', $rows['Approval']->run_id)->update(['state' => 'waiting', 'expected_event' => 'wait:approval']);
    $this->travel(1)->hours();
    ($this->history)($rows['Bounced late'], 'bounced');
    ($this->history)($rows['Left late'], 'opted_out');
    $report = ($this->report)();
    $expected = [
        'Completed' => 'completed', 'Replied' => 'replied', 'Meeting' => 'meeting_booked', 'Stage' => 'stage_reached', 'Contacted' => 'contacted', 'Dismissed' => 'dismissed',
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
            'completed' => 1, 'replied' => 1, 'meeting_booked' => 1, 'stage_reached' => 1, 'contacted' => 1, 'stopped' => 3, 'opted_out' => 1, 'bounced' => 1, 'dismissed' => 1,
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

it('names a run that ended on a conversation the same way in its row, its header and its exit', function (): void {
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'task', 'title' => 'First call'],
        ['id' => $this->second, 'kind' => 'task', 'title' => 'Second call', 'gap' => 2],
    ]);
    [$contacted] = ($this->enroll)(($this->record)('Northwind renewal'));
    ($this->due)();
    ($this->command)($contacted, ['command' => 'contacted', 'at' => '2027-01-04T09:00:00Z']);
    ($this->as)($this->owner);
    $label = 'Contact made';

    $detail = ($this->list)()->call('select', $contacted->id);
    $table = resolve(ListSequenceRunsTool::class)->handle(new Request(['sequence_id' => $this->sequence->id]));

    $detail->assertSeeHtml('data-run-exit="contacted"');
    $document = HTMLDocument::createFromString($detail->html(), LIBXML_NOERROR, 'UTF-8');
    expect($document->querySelector('[data-row-state]')->textContent)->toBe($label)
        ->and($document->querySelector('[data-run-state]')->textContent)->toBe($label);
    expect($table)->toContain($label);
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

    auth()->forgetGuards();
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
        'emails_sent' => [1, 1], 'replies' => [0, 0], 'contacts_made' => [0, 0], 'meetings' => [0, 0], 'opt_outs' => [0, 0], 'bounces' => [0, 0],
        'completed' => [0, 0], 'replied' => [0, 0], 'meeting_booked' => [0, 0], 'stage_reached' => [0, 0], 'contacted' => [0, 0], 'stopped' => [1, 1],
        'opted_out' => [0, 0], 'bounced' => [0, 0], 'dismissed' => [0, 0], 'owner' => [4, 4],
    ];

    expect($opened)->toBe(['rest' => $expected, 'mcp' => $expected, 'chat' => $expected]);
});

it('says how many runs hold the events of a total when the two numbers differ, and narrows every total to one owner', function (): void {
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'First email'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Second email', 'gap' => 2],
    ]);
    $member = ($this->member)();
    [$twice, $once] = ($this->enroll)(($this->record)('Northwind renewal'), ($this->record)('Globex renewal'));
    $once->update(['owner_id' => $member->id]);
    ($this->due)();
    ($this->command)($twice, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    ($this->command)($once, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    ($this->command)($twice, ['command' => 'sent', 'at' => '2027-01-06T10:00:00Z']);

    $report = ($this->report)();
    $mine = ($this->report)(['owner' => $this->owner->id]);

    expect(($this->events)($report)['emails_sent'])->toBe([3, 2])
        ->and(($this->events)($mine)['emails_sent'])->toBe([2, 1])
        ->and($mine['runs'])->toBe(1)
        ->and(array_column($report['owners'], 'runs', 'name'))->toBe(['Olivia Owner' => 1, 'Tom Teammate' => 1])
        ->and($mine['events'][0]['criteria'])->toBe(['sequence_id' => $this->sequence->id, 'outcome' => 'emails_sent', 'owner' => $this->owner->id]);
    ($this->list)(['outcome' => 'emails_sent'])->assertSeeHtml('data-active-filter="emails_sent"')
        ->assertSeeText(trans_choice('sequences::report.in_runs', 2, ['events' => 3]));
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
        ['id' => $this->second, 'kind' => 'task', 'title' => 'Call about the offer', 'gap' => 2, 'unit' => 'business'],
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

it('rejects a filter value nobody defined on every surface and drops it from a link', function (string $filter, string $value): void {
    ($this->publish)();
    ($this->enroll)(($this->record)('Northwind renewal'));
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    $input = ['sequence_id' => $this->sequence->id, $filter => $value];

    auth()->forgetGuards();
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
})->with([['status', 'successful'], ['outcome', 'conversations'], ['owner', '01jz8x0m6v1b4n7q2r5t8w9y3a'], ['from', '2027-13-01'], ['to', 'yesterday']]);

it('narrows every total and the list behind it to the days people started on, in the time zone of the member', function (): void {
    ($this->publish)();
    $this->owner->update(['timezone' => 'America/New_York']);
    $started = [];
    foreach (['Before' => '2027-01-04 04:59:59', 'First' => '2027-01-04 05:00:00', 'Last' => '2027-01-06 04:59:59', 'After' => '2027-01-06 05:00:00'] as $name => $at) {
        $this->travelTo($at);
        [$started[$name]] = ($this->enroll)(($this->record)("$name renewal"));
    }
    $this->withToken($this->owner->createToken('Reports', ['read'])->plainTextToken);
    $names = array_flip(array_map(static fn (Enrollment $row): string => $row->id, $started));
    $seen = function (array $range) use ($names): array {
        $report = ($this->report)($range);
        $panel = ($this->list)($range);
        $ids = $panel->viewData('rows')->pluck('id');
        $total = collect($report['statuses'])->firstWhere('runs', '>', 0);
        auth()->forgetGuards();
        $listed = $this->getJson('/api/v1/sequences/runs?'.http_build_query($total['criteria']))->assertOk()->json('data.*.id');
        expect([$report['runs'], $report['opened'], array_sum(array_column($report['owners'], 'runs')), $total['runs'], $listed])
            ->toBe([$ids->count(), $ids->count(), $ids->count(), $ids->count(), $ids->sort()->values()->all()])
            ->and(Arr::only($report['filters'], ['from', 'to']))->toBe([...['from' => null, 'to' => null], ...$range])
            ->and($panel->get('from').$panel->get('to'))->toBe(implode('', $range));

        return $ids->map(static fn (string $id): string => $names[$id])->sort()->values()->all();
    };

    expect($seen(['from' => '2027-01-04', 'to' => '2027-01-05']))->toBe(['First', 'Last'])
        ->and($seen(['from' => '2027-01-04']))->toBe(['After', 'First', 'Last'])
        ->and($seen(['to' => '2027-01-03']))->toBe(['Before']);
    ($this->list)(['from' => '2027-01-04', 'to' => '2027-01-05'])->call('show', $started['After']->id)->assertSet('from', '')->assertSet('to', '')->assertSet('selected', $started['After']->id);
    ($this->list)(['from' => '2027-01-04', 'to' => '2027-01-05'])->call('clearFilters')->assertViewHas('rows', static fn (Collection $rows): bool => $rows->count() === 4);
    expect(($this->list)(['from' => '2027-01-05', 'to' => '2027-01-04'])->get('to'))->toBe('')
        ->and(fn () => ($this->report)(['from' => '2027-01-05', 'to' => '2027-01-04']))->toThrow(ValidationException::class);
});

it('counts a person once in each rate, through the run that proves the result', function (): void {
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'First email'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Second email', 'gap' => 2],
    ]);
    $names = ['Answered', 'Again', 'Silent', 'Called', 'Undecided'];
    $rows = array_combine($names, ($this->enroll)(...array_map(fn (string $name): Opportunity => ($this->record)("$name renewal", Str::lower($name).'@example.test'), $names)));
    ($this->due)();
    foreach (['Answered', 'Again', 'Silent'] as $name) {
        ($this->command)($rows[$name], ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    }
    $this->travel(1)->hours();
    ($this->history)($rows['Answered'], 'replied');
    ($this->states)([$rows['Answered']->id => 'replied', $rows['Undecided']->id => 'pending']);
    ($this->command)($rows['Called'], ['command' => 'contacted', 'at' => '2027-01-04T10:00:00Z']);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    ($this->command)($rows['Silent'], ['command' => 'sent', 'at' => '2027-01-06T10:00:00Z']);
    $rows['Again']->update(['recipient_id' => $rows['Answered']->recipient_id]);

    $report = ($this->report)();

    expect($report['reply_rate'])->toBe(['count' => 1, 'of' => 2])
        ->and($report['contact_rate'])->toBe(['count' => 2, 'of' => 3])
        ->and(($this->events)($report)['emails_sent'])->toBe([4, 3])
        ->and(array_map(static fn (array $step): array => Arr::only($step, ['id', 'people', 'emails_sent', 'reply_rate']), $report['steps']))->toBe([
            ['id' => $this->first, 'people' => 3, 'emails_sent' => 3, 'reply_rate' => ['count' => 1, 'of' => 2]],
            ['id' => $this->second, 'people' => 2, 'emails_sent' => 1, 'reply_rate' => ['count' => 0, 'of' => 1]],
        ]);
});

it('gives a reply that came after the run finished to the last email sent before it', function (): void {
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'First email'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Second email', 'gap' => 2],
    ]);
    [$row] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'));
    ($this->due)();
    ($this->command)($row, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    ($this->command)($row->refresh(), ['command' => 'sent', 'at' => '2027-01-06T10:00:00Z']);
    $before = ($this->report)();
    $this->travelTo('2027-01-18 10:00:00');
    ($this->history)($row, 'replied');
    ($this->states)([$row->id => 'replied']);

    $after = ($this->report)();

    expect([$before['reply_rate'], $before['contact_rate']])->toBe([['count' => 0, 'of' => 1], ['count' => 0, 'of' => 1]])
        ->and([$after['reply_rate'], $after['contact_rate']])->toBe([['count' => 1, 'of' => 1], ['count' => 1, 'of' => 1]])
        ->and(array_column($after['steps'], 'reply_rate', 'id'))->toBe([$this->first => ['count' => 0, 'of' => 1], $this->second => ['count' => 1, 'of' => 1]])
        ->and(array_filter(($this->runs)($after, 'exits')))->toBe(['replied' => 1]);
});

it('counts a reply for the email it came after, though it was read after the next one left', function (string $key): void {
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'First email'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Second email', 'gap' => 2],
    ]);
    [$row] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'));
    ($this->due)();
    ($this->command)($row, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    $this->travelTo('2027-01-05 09:00:00');
    $signal = SequenceSignal::query()->create(['workspace_id' => $this->workspace->id, 'kind' => SequenceSignal::REPLY, 'event_id' => 'northwind-reply', 'source' => 'mailbox', 'data' => [], 'occurred_at' => now(), 'created_at' => now()]);
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();
    ($this->command)($row->refresh(), ['command' => 'sent', 'at' => '2027-01-06T10:00:00Z']);
    $this->travel(1)->hours();
    $row->run->events()->create(['workspace_id' => $this->workspace->id, 'step_id' => $this->second, 'event_key' => sprintf($key, $signal->id), 'source' => 'system', 'reason' => 'replied', 'occurred_at' => now()]);
    ($this->states)([$row->id => 'replied']);

    $report = ($this->report)();

    expect($report['reply_rate'])->toBe(['count' => 1, 'of' => 1])
        ->and(array_column($report['steps'], 'reply_rate', 'id'))->toBe([$this->first => ['count' => 1, 'of' => 1], $this->second => ['count' => 0, 'of' => 1]]);
})->with(['matched to its email' => 'signal:%s', 'read before the email it answers' => 'signal:%s:found']);

it('leaves out a reply inside the dates when the person started before them', function (): void {
    ($this->publish)();
    [$early] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'));
    ($this->due)();
    ($this->command)($early, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    $this->travelTo('2027-01-05 09:00:00');
    [$late] = ($this->enroll)(($this->record)('Globex renewal', 'gil@globex.test'));
    ($this->due)();
    ($this->command)($late, ['command' => 'sent', 'at' => '2027-01-05T09:00:00Z']);
    ($this->history)($early, 'replied');
    ($this->states)([$early->id => 'replied']);

    expect(($this->report)(['from' => '2027-01-05'])['reply_rate'])->toBe(['count' => 0, 'of' => 1])
        ->and(($this->report)()['reply_rate'])->toBe(['count' => 1, 'of' => 2]);
});

it('gives each owner their own rates and no reply rate where no mailbox could see a reply', function (): void {
    ($this->publish)();
    $tom = ($this->member)();
    [$mine, $toms] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'), ($this->record)('Globex renewal', 'gil@globex.test'));
    ($this->due)();
    foreach ([$mine, $toms] as $row) {
        ($this->command)($row, ['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']);
    }
    ($this->history)($mine, 'replied');
    ($this->states)([$mine->id => 'replied']);
    $toms->update(['owner_id' => $tom->id]);
    $rates = static fn (array $report): array => array_map(static fn (array $owner): array => [$owner['reply_rate'], $owner['contact_rate']], array_column($report['owners'], null, 'id'));

    $connected = ($this->report)();
    DB::table('connected_accounts')->update(['status' => 'disconnected']);
    $alone = ($this->report)();

    expect($connected['reply_rate'])->toBe(['count' => 1, 'of' => 2])
        ->and($rates($connected))->toBe([
            $this->owner->id => [['count' => 1, 'of' => 1], ['count' => 1, 'of' => 1]],
            $tom->id => [null, ['count' => 0, 'of' => 1]],
        ])
        ->and([$alone['reply_rate'], $alone['contact_rate']])->toBe([null, ['count' => 1, 'of' => 2]])
        ->and(array_column($alone['steps'], 'reply_rate'))->toBe([null, null]);
});

it('puts each person in the one week they started, so the weeks add up to the rates', function (): void {
    ($this->publish)();
    $this->owner->update(['timezone' => 'America/New_York']);
    $this->travelTo('2027-01-04 04:30:00');
    [$sunday] = ($this->enroll)(($this->record)('Sunday renewal', 'sue@example.test'));
    $this->travelTo('2027-01-04 15:00:00');
    [$answered] = ($this->enroll)(($this->record)('Answered renewal', 'ann@example.test'));
    ($this->due)();
    ($this->command)($answered, ['command' => 'sent', 'at' => '2027-01-04T15:00:00Z']);
    $this->travelTo('2027-01-20 15:00:00');
    [$again] = ($this->enroll)(($this->record)('Again renewal', 'again@example.test'));
    ($this->history)($answered, 'replied');
    ($this->states)([$answered->id => 'replied']);
    $again->update(['recipient_id' => $answered->recipient_id]);

    $report = ($this->report)();

    expect($report['weeks'])->toBe([
        ['week' => '2026-12-28', 'started' => 1, 'replied' => 0],
        ['week' => '2027-01-04', 'started' => 1, 'replied' => 1],
    ])
        ->and(array_sum(array_column($report['weeks'], 'started')))->toBe($report['contact_rate']['of'])
        ->and(array_sum(array_column($report['weeks'], 'replied')))->toBe($report['reply_rate']['count'])
        ->and(($this->report)(['from' => '2027-01-18'])['weeks'])->toBe([['week' => '2027-01-18', 'started' => 1, 'replied' => 0]])
        ->and($sunday->refresh()->ended_at)->toBeNull();
});

it('counts the runs of deleted records apart from the runs its totals open', function (): void {
    ($this->publish)();
    [$kept, $gone] = ($this->enroll)(($this->record)('Northwind renewal', 'lee@northwind.test'), ($this->record)('Initech buyout', 'ivy@initech.test'));
    ($this->due)();
    Opportunity::query()->whereKey($gone->target_id)->delete();

    $report = ($this->report)();

    expect([$report['runs'], $report['deleted'], $report['contact_rate']])->toBe([1, 1, ['count' => 0, 'of' => 1]])
        ->and(($this->report)(['from' => '2027-01-05'])['deleted'])->toBe(0)
        ->and(($this->list)()->viewData('rows')->pluck('id')->all())->toBe([$kept->id]);
});

it('opens the list from a link whose filters and owner are all unknown', function (): void {
    ($this->publish)();
    ($this->enroll)(($this->record)('Northwind renewal'));

    $panel = ($this->list)(['status' => 'successful', 'outcome' => 'conversations', 'owner' => '01jz8x0m6v1b4n7q2r5t8w9y3a'])->assertOk();

    expect([$panel->get('status'), $panel->get('outcome'), $panel->get('owner')])->toBe(['', '', ''])
        ->and($panel->viewData('rows'))->toHaveCount(1);
});

it('states why a run ended and what happens next on its detail', function (): void {
    ($this->publish)();
    [$waiting, $stopped] = ($this->enroll)(($this->record)('Northwind renewal'), ($this->record)('Globex renewal'));
    ($this->due)();
    $this->travelTo('2027-01-05 09:00:00');
    ($this->command)($waiting, ['command' => 'sent', 'at' => '2027-01-05T08:30:00Z']);
    ($this->command)($stopped, ['command' => 'stopped', 'reason' => 'Changed plans']);

    $ended = ($this->list)()->call('select', $stopped->id);
    $next = ($this->list)()->call('select', $waiting->id);

    $ended->assertSeeHtml('data-run-exit="stopped"')->assertSee(__('sequences::report.exit.stopped'))->assertDontSeeHtml('data-run-next')
        ->assertSee('Reason: Changed plans')->assertSee(__('sequences::progress.not_done'))->assertDontSee(__('sequences::progress.forecast'));
    $next->assertSeeHtml('data-run-next')->assertDontSeeHtml('data-run-exit')
        ->assertSee(__('sequences::report.next.waiting'))
        ->assertSeeHtml('data-step-actor')->assertSee('Olivia Owner')->assertSee('Planned · Jan 4, 2027 09:00')
        ->assertDontSee(__('sequences::progress.not_done'));
    expect($ended->viewData('progress')['exit'])->toBe('stopped')
        ->and($next->viewData('progress')['exit'])->toBeNull();
});

it('says on the card why a run is paused until it goes on', function (): void {
    ($this->publish)();
    [$run] = ($this->enroll)(($this->record)('Northwind renewal'));
    ($this->due)();
    $cause = fn (): ?string => ($this->list)()->call('select', $run->id)->viewData('progress')['cause'];

    ($this->command)($run, ['command' => 'paused', 'reason' => 'On holiday']);
    $paused = $cause();
    ($this->command)($run, ['command' => 'resumed', 'at' => '2027-01-05T09:00:00Z']);

    expect([$paused, $cause()])->toBe(['Reason: On holiday', null]);
});

it('writes every date of a run in the format of the language it is read in', function (): void {
    $this->travelTo('2026-12-13 09:00:00');
    ($this->publish)();
    [$run] = ($this->enroll)(($this->record)('Northwind renewal'));

    $german = Locales::within('de', fn (): string => ($this->list)()->call('select', $run->id)->html());

    preg_match_all('/<time[^>]*>([^<]*20\d\d[^<]*)<\/time>/', $german, $times);
    expect($times[1])->not->toBeEmpty()->each->toMatch('/\d\d\.\d\d\.20\d\d \d\d:\d\d/')
        ->and($german)->toContain('13.12.2026 09:00');
});
