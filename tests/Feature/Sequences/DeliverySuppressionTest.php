<?php

declare(strict_types=1);

use App\Actions\Task\CompleteTask;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceRole;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Tools\Sequences\ListSequenceRunsTool;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\EmailIntegration\Actions\ConfirmInboundCheck;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Exceptions\MailMessageUnresolved;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\Sequences\Actions\AddSuppression;
use Relaticle\Sequences\Actions\CheckDelivery;
use Relaticle\Sequences\Actions\LiftSuppression;
use Relaticle\Sequences\Actions\OptOutRun;
use Relaticle\Sequences\Actions\ProcessDeliveryReport;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Data\ReplyDetection;
use Relaticle\Sequences\Exceptions\AddressSetChanged;
use Relaticle\Sequences\Http\Controllers\UnsubscribeController;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Livewire\Suppressions;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Queries\DeliveryQuery;

mutates(CheckDelivery::class, SuppressAddress::class, AddSuppression::class, LiftSuppression::class, OptOutRun::class, ProcessDeliveryReport::class,
    DeliveryQuery::class, ReplyDetection::class, UnsubscribeController::class, UnsubscribeLink::class, InboundCoverage::class, ConfirmInboundCheck::class);

beforeEach(sequenceDeliverySafetyFixture());

it('takes the address key before it locks a run wherever a suppression can meet it', function (string $path): void {
    $enrollment = ($this->ready)($path === 'the due step' ? null : ($this->steps)(['manual', 'auto']));
    if (in_array($path, ['a confirmed bounce', 'a delivery report'], true)) {
        ($this->due)();
        ($this->linked)('thread-renewal');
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

it('never takes the address key after it has locked a run', function (string $path): void {
    ($this->publish)([
        ['id' => $this->manual, 'kind' => 'task', 'title' => 'Call about the offer', 'gap' => 0],
        ['id' => $this->auto, 'kind' => 'task', 'title' => 'Prepare the renewal', 'gap' => 2],
    ]);
    $enrollment = ($this->enroll)($this->renewal);
    ($this->due)();
    $status = CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::STATUS)->sole();
    $status->options()->create(['tenant_id' => $this->workspace->id, 'name' => 'Withdrawn', 'sort_order' => 4, 'settings' => ['category' => OptionCategory::Cancelled->value]]);
    $member = ($this->member)(WorkspaceRole::Member, 'Max Member');
    $controls = fn (): Testable => livewire(StepControls::class, ['enrollmentId' => $enrollment->id]);
    if ($path === 'a reply') {
        ($this->linked)('thread-renewal');
    }
    if ($path === 'a resume') {
        $controls()->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors();
    }

    $locks = ($this->locks)(fn () => match ($path) {
        'a resolved step' => $controls()->call('apply', 'completed')->assertHasNoErrors(),
        'a pause' => $controls()->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors(),
        'a resume' => $controls()->set('date', '2027-01-05T10:00')->call('apply', 'resumed')->assertHasNoErrors(),
        'a stop' => $controls()->set('reason', 'Changed plans')->call('apply', 'stopped')->assertHasNoErrors(),
        'a reassignment' => $controls()->set('assignee', $member->id)->call('apply', 'reassigned')->assertHasNoErrors(),
        'a task closed in the task panel' => resolve(CompleteTask::class)->execute($this->owner, Task::query()->sole()),
        'a reply' => ($this->store)(($this->mail)('thread-renewal', EmailDirection::INBOUND)),
    });

    expect($locks['rows'])->not->toBeNull()
        ->and($locks['key'] ?? -1)->toBeLessThan($locks['rows']);
    if ($path === 'a reply') {
        expect(($this->run)($enrollment)['row']->state)->toBe('replied')
            ->and(DB::table('sequence_tasks')->whereNull('closed_at')->count())->toBe(0);
    } else {
        expect($locks['key'])->not->toBeNull();
    }
})->with(['a resolved step', 'a pause', 'a resume', 'a stop', 'a reassignment', 'a task closed in the task panel', 'a reply']);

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
    $sent = ($this->linked)('thread-renewal');
    resolve(ProcessSignal::class)->execute($this->workspace->id, DB::table('sequence_signals')->sole()->id);
    ($this->report)('thread-renewal', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']]);
    $signal = DB::table('sequence_signals')->where('kind', 'bounce')->sole();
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

    Queue::releaseUniqueJobLocks();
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
        ->call('recipient', $this->renewal->id, $this->person->id)->set("rows.{$this->renewal->id}.address", '')->call('start')->assertHasNoErrors();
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
        ->call('recipient', $this->renewal->id, $this->person->id)->set("rows.{$this->renewal->id}.address", '')->call('start')->assertHasNoErrors();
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
        ->call('recipient', $this->renewal->id, $this->person->id)->set("rows.{$this->renewal->id}.address", '')->call('start')->assertHasNoErrors();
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
    ($this->linked)('thread-renewal');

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

it('answers a recipient in the language of their browser', function (?string $accepts, string $locale): void {
    auth()->forgetGuards();
    $url = UnsubscribeLink::for($this->workspace, 'lee@northwind.test');

    foreach (['get' => 'unsubscribe_heading', 'post' => 'unsubscribe_done_heading'] as $method => $heading) {
        $this->{$method}($url, headers: array_filter(['Accept-Language' => $accepts]))->assertOk()
            ->assertSee(__("sequences::work.$heading", ['workspace' => $this->workspace->name], $locale))->assertSee("lang=\"$locale\"", false);
    }
})->with(['German' => ['de-AT,de;q=0.9,en;q=0.5', 'de'], 'a language it lacks' => ['ja', 'en'], 'none stated' => [null, 'en']]);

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
    livewire(Suppressions::class)->set('address', 'not an address')->call('add')->assertHasErrors('address')->assertSee('Enter a complete email address, such as name@company.com.')
        ->set('address', 'kim@harborline.test')->call('add')->assertHasNoErrors()->assertNotified('Sequences no longer email kim@harborline.test.');
});

it('says when an address is off the list, and nothing when it had to stay', function (): void {
    livewire(Suppressions::class)->set('address', 'kim@harborline.test')->call('add');
    $this->post(UnsubscribeLink::for($this->workspace, 'lee@northwind.test'))->assertOk();
    $ids = ($this->suppressions)()->pluck('id', 'address');

    livewire(Suppressions::class)->call('lift', $ids['lee@northwind.test'])->assertNotNotified('The address is off the list.')
        ->call('lift', $ids['kim@harborline.test'])->assertNotified('The address is off the list.')
        ->assertSee('lee@northwind.test')->assertDontSee('kim@harborline.test');
});

it('shows a viewer the list without the form they may not use', function (): void {
    livewire(Suppressions::class)->assertSeeHtml('data-add-suppression')->set('address', 'kim@harborline.test')->call('add');
    ($this->as)(($this->member)(WorkspaceRole::Viewer, 'Vera Viewer'));

    livewire(Suppressions::class)->assertSee('kim@harborline.test')->assertDontSeeHtml('data-add-suppression')
        ->set('address', 'lee@northwind.test')->call('add')->assertForbidden();
});

it('keeps the choice of a recipient who unsubscribes after a member recorded the opt-out', function (): void {
    livewire(Suppressions::class)->set('address', 'lee@northwind.test')->call('add')->assertHasNoErrors()->assertSeeHtml('data-lift');
    $url = UnsubscribeLink::for($this->workspace, 'lee@northwind.test');
    $this->get($url)->assertOk()->assertSeeHtml('data-confirm-unsubscribe')->assertDontSee(__('sequences::work.unsubscribe_done_heading'));
    $this->post($url)->assertOk()->assertDontSeeHtml('data-confirm-unsubscribe');
    $this->get($url)->assertOk()->assertDontSeeHtml('data-confirm-unsubscribe');

    $row = ($this->suppressions)()->sole();
    livewire(Suppressions::class)->assertSee('lee@northwind.test')->assertDontSeeHtml('data-lift')->call('lift', $row->id)->assertHasNoErrors();

    expect([$row->reason, $row->recorded_by])->toBe(['unsubscribed', null])->and(($this->suppressions)()->sole()->lifted_at)->toBeNull();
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
        ->call('recipient', $this->renewal->id, $this->person->id)->set("rows.{$this->renewal->id}.address", '')->call('start')->assertHasNoErrors();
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
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])
        ->assertSee(__('sequences::work.suppressed_notice'))->assertDontSee(__('sequences::authority.suppressed'))->assertSeeHtml('data-review-run');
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
