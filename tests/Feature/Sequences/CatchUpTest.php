<?php

declare(strict_types=1);

use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\Plan;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Contracts\DeletesUsers;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\Sequences\Actions\PauseRun;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\ReassignStep;
use Relaticle\Sequences\Actions\ResolveStep;
use Relaticle\Sequences\Actions\ResumeRun;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\StopRun;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;
use Relaticle\Sequences\Timing\StepSchedule;

mutates(ResolveStep::class, StopRun::class, PauseRun::class, ResumeRun::class, ReassignStep::class, StepSchedule::class, StepControls::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 14:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->third = (string) Str::ulid();
    $this->start = function (array $first = [], array $second = [], int $count = 1): void {
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, [
            'name' => 'Trial follow-up', 'steps' => [
                $first + ['id' => $this->first, 'kind' => 'email', 'title' => 'Send pricing'],
                $second + ['id' => $this->second, 'kind' => 'task', 'title' => 'Discuss pricing', 'gap' => 2],
                ['id' => $this->third, 'kind' => 'task', 'title' => 'Close trial', 'gap' => 2],
            ],
        ], 0);
        resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
        resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
        $people = People::factory()->for($this->workspace)->count($count)->create();
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: array_fill_keys($people->modelKeys(), 'people'))
            ->call('start')->assertHasNoErrors();
        $this->artisan('sequences:run-due')->assertSuccessful();
        expect(Enrollment::count())->toBe($count);
    };
});

it('resolves Monday on Wednesday', function (): void {
    ($this->start)(['policy' => 'ask'], count: 4);
    $this->travelTo('2027-01-06 15:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    [$logged, $sent, $skip, $waiting] = Enrollment::orderBy('id')->get();
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $waiting->id])
        ->assertSee('Forecast')->assertSee('Discuss pricing')->assertSee('Jan 6, 2027');
    expect($waiting->load('run')->run->state)->toBe('open')->and($waiting->run->wake_at)->toBeNull()
        ->and(Task::where('title', 'Discuss pricing')->count())->toBe(0);

    foreach ([[$logged, 'sent', '2027-01-04T09:00'], [$sent, 'sent', '2027-01-06T09:00'], [$skip, 'skipped', '']] as [$row, $result, $time]) {
        livewire(StepControls::class, ['enrollmentId' => $row->id])->set('date', $time)->call('apply', $result)->assertHasNoErrors();
        $row->load('run');
    }
    $loggedMonday = $logged->run->wake_at->toDateString();
    $sentWednesday = $sent->run->wake_at->toDateString();
    $skipped = $skip->run->wake_at->toDateString();
    expect([$loggedMonday, $sentWednesday, $skipped])->toBe(['2027-01-06', '2027-01-08', '2027-01-06']);
    expect($sent->run->steps()->where('step_id', $this->second)->sole()->original_at->toDateString())->toBe('2027-01-06')
        ->and($sent->run->steps()->where('step_id', $this->third)->sole()->planned_at->toDateString())->toBe('2027-01-11')
        ->and($skip->run->events()->where('reason', 'sent')->count())->toBe(0);
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::where('title', 'Discuss pricing')->count())->toBe(2)
        ->and(SequenceTask::where('run_id', $waiting->run_id)->whereNull('closed_at')->sole()->step_id)->toBe($this->first);
    $this->assertDatabaseCount('emails', 0);
});

it('uses local hours across clock changes and weekends', function (string $attempt, string $unit, string $due): void {
    $this->travelTo($attempt);
    ($this->start)(second: ['gap' => 1, 'unit' => $unit]);
    $row = Enrollment::sole();
    $logged = now()->setTimezone('America/New_York')->format('Y-m-d\TH:i');
    $this->travel(3)->days();
    livewire(StepControls::class, ['enrollmentId' => $row->id])->set('date', $logged)->call('apply', 'sent')->assertHasNoErrors();
    expect($row->run->wake_at->toDateTimeString())->toBe($due);
})->with([
    'spring' => ['2027-03-12 14:00:00', 'business', '2027-03-15 13:00:00'],
    'autumn' => ['2027-11-05 13:00:00', 'business', '2027-11-08 14:00:00'],
    'weekend' => ['2027-01-08 20:00:00', 'calendar', '2027-01-11 14:00:00'],
]);

it('requires a real attempt at a required step and finishes without recording a conversation', function (): void {
    ($this->start)(['policy' => 'required'], ['policy' => 'required']);
    $row = Enrollment::sole();
    $this->travelTo('2027-01-06 15:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    $stale = livewire(StepControls::class, ['enrollmentId' => $row->id]);
    livewire(StepControls::class, ['enrollmentId' => $row->id])->assertDontSee('Skip step')
        ->call('apply', 'skipped')->assertHasErrors('outcome')
        ->call('apply', 'completed')->assertHasErrors('outcome')
        ->set('date', '2027-01-07T09:00')->call('apply', 'sent')->assertHasErrors('date')
        ->set('date', '2027-01-04T09:00')->call('apply', 'sent')->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $stale->call('apply', 'sent')->assertNotified(__('sequences::work.stale'));
    $oldCall = livewire(StepControls::class, ['enrollmentId' => $row->id]);
    livewire(StepControls::class, ['enrollmentId' => $row->id])->call('apply', 'completed')->assertHasNoErrors();
    $oldCall->call('apply', 'contacted')->assertNotified(__('sequences::work.stale'));
    $this->travelTo('2027-01-08 16:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    livewire(StepControls::class, ['enrollmentId' => $row->id])->call('apply', 'completed')->assertHasNoErrors();
    expect($row->run->events()->where('reason', 'completed')->count())->toBe(2)
        ->and($row->run->events()->where('reason', 'contacted')->exists())->toBeFalse()
        ->and($row->run->state)->toBe('finished')->and($row->run->wake_at)->toBeNull()
        ->and($row->refresh()->ended_at)->not->toBeNull()->and(SequenceTask::whereNull('closed_at')->count())->toBe(0);
});

it('expires the optional reminder only at its next plan and never repeats the delay', function (): void {
    ($this->start)(['policy' => 'expire']);
    $row = Enrollment::sole();
    $this->travelTo('2027-01-06 13:59:59');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($row->run->state)->toBe('open');
    $this->travel(1)->second();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($row->run->refresh()->state)->toBe('waiting')->and($row->run->step_id)->toBe($this->second)
        ->and($row->run->wake_at->equalTo(now()))->toBeTrue()->and($row->run->events()->where('reason', 'expired')->count())->toBe(1);
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::count())->toBe(2)->and(SequenceTask::whereNull('closed_at')->sole()->step_id)->toBe($this->second);
    expect(Task::query()->listed()->pluck('title')->all())->toBe(['Discuss pricing']);
    $this->assertDatabaseCount('emails', 0);
});

it('ends the run when nobody did its last task fourteen days after its date', function (): void {
    ($this->start)();
    $row = Enrollment::sole();
    foreach (['2027-01-06 14:00:00', '2027-01-08 14:00:00'] as $due) {
        $this->travelTo($due);
        $this->artisan('sequences:run-due')->assertSuccessful();
        $this->artisan('sequences:run-due')->assertSuccessful();
    }
    expect([$row->run->refresh()->state, $row->run->step_id])->toBe(['open', $this->third]);

    $this->travelTo('2027-01-22 13:59:59');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($row->run->refresh()->state)->toBe('open');
    $this->travel(1)->second();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect($row->run->refresh()->state)->toBe('finished')->and($row->run->wake_at)->toBeNull()
        ->and($row->refresh()->ended_at)->not->toBeNull()
        ->and($row->run->events()->where('reason', 'expired')->count())->toBe(3)
        ->and(Task::query()->listed()->count())->toBe(0);
});

it('tries to expire an open reminder three times before it pauses the run', function (int $failures, array $expected): void {
    ($this->start)(['policy' => 'expire']);
    $row = Enrollment::sole();
    RunEvent::creating(function (RunEvent $event) use (&$failures): void {
        throw_if($event->reason === 'expired' && $failures-- > 0, RuntimeException::class, 'The database connection was lost.');
    });
    $this->travelTo('2027-01-06 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect([$row->run->state, $row->run->step_id, $row->run->expected_event])->toBe(['open', $this->first, "resolve:$this->first"])
        ->and($row->run->wake_at->toDateTimeString())->toBe('2027-01-06 14:01:00');

    $this->travel(1)->minute();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travel(5)->minutes();
    $this->artisan('sequences:run-due')->assertSuccessful();

    $run = $row->run->refresh();
    $step = $run->step_id === $this->first ? 'first' : 'second';
    expect([$run->state, $step, $run->events()->where('reason', 'retrying')->count(), $run->events()->where('reason', 'expired')->count()])->toBe($expected);
})->with([
    'one failure' => [1, ['open', 'second', 1, 1]],
    'two failures' => [2, ['waiting', 'second', 2, 1]],
    'three failures' => [3, ['paused', 'first', 2, 0]],
]);

it('expires a missed step before creating a task or notifying its assignee', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    ($this->start)(second: ['policy' => 'expire', 'assignee_id' => $member->id]);
    $row = Enrollment::sole();
    $this->travelTo('2027-01-08 16:00:00');
    Notification::fake();
    livewire(StepControls::class, ['enrollmentId' => $row->id])->set('date', '2027-01-04T09:00')->call('apply', 'sent')->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::where('title', 'Discuss pricing')->count())->toBe(0)
        ->and($row->run->events()->where('step_id', $this->second)->pluck('reason')->all())->toBe(['expired'])
        ->and($row->run->step_id)->toBe($this->third)->and($row->run->wake_at->toDateTimeString())->toBe('2027-01-08 14:00:00');
    Notification::assertNothingSent();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::orderBy('id')->pluck('title')->all())->toBe(['Send pricing', 'Close trial'])
        ->and(SequenceTask::whereNull('closed_at')->sole()->step_id)->toBe($this->third);
});

it('pauses at a future step whose assignee left and resumes it only on a confirmed date', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    ($this->start)(second: ['assignee_id' => $member->id]);
    $row = Enrollment::sole();
    resolve(RemoveWorkspaceMember::class)->remove($this->owner, $this->workspace, $member);
    expect($row->run->state)->toBe('open');
    livewire(StepControls::class, ['enrollmentId' => $row->id])->call('apply', 'sent')->assertHasNoErrors();
    $this->travelTo('2027-01-06 15:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($row->run->refresh()->state)->toBe('paused')->and($row->run->step_id)->toBe($this->second)
        ->and($row->run->wake_at)->toBeNull()->and(Task::count())->toBe(1);
    livewire(StepControls::class, ['enrollmentId' => $row->id])->assertSee('Reassign')->assertSee('Resume')
        ->set('date', '2027-01-07T11:00')->call('apply', 'resumed')->assertHasErrors('hold')
        ->set('assignee', $this->owner->id)->call('apply', 'reassigned')->assertHasNoErrors()
        ->call('apply', 'resumed')->assertHasErrors('date')
        ->set('date', '2027-01-07T11:00')->call('apply', 'resumed')->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::count())->toBe(1);
    $this->travelTo('2027-01-07 16:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::where('title', 'Discuss pricing')->sole()->assignees->modelKeys())->toBe([$this->owner->id]);
});

it('pauses an open ask me reminder when the assignee purges their account', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    ($this->start)(['assignee_id' => $member->id]);
    $row = Enrollment::sole();
    resolve(DeletesUsers::class)->delete($member);
    expect($row->run->state)->toBe('paused')->and($row->run->wake_at)->toBeNull()
        ->and($row->run->events()->where('reason', 'departed')->count())->toBe(1)
        ->and(livewire(Recipients::class, ['sequenceId' => $row->sequence_id])->viewData('progress')['cause'])->toBe(__('sequences::progress.departed'));
    livewire(StepControls::class, ['enrollmentId' => $row->id])->set('assignee', $this->owner->id)->call('apply', 'reassigned')
        ->set('date', '2027-01-05T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    expect(Task::sole()->assignees->modelKeys())->toBe([$this->owner->id]);
});

it('reads the runs of a departing member only, and takes back their automatic start first', function (): void {
    ($this->start)(count: 2);
    $removal = function (): Collection {
        $member = User::factory()->create();
        $this->workspace->users()->attach($member, ['role' => 'member']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        resolve(RemoveWorkspaceMember::class)->remove($this->owner, $this->workspace, $member);
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->pluck('query');
    };
    $removal();
    $few = $removal();
    $people = People::factory()->for($this->workspace)->count(10)->create();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: array_fill_keys($people->modelKeys(), 'people'))
        ->call('start')->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $many = $removal();

    expect(Enrollment::query()->whereNull('ended_at')->count())->toBe(12)
        ->and($many->count())->toBe($few->count())
        ->and($many->filter(static fn (string $sql): bool => str_contains($sql, 'for update') && Str::contains($sql, ['"sequence_enrollments"', '"sequence_runs"']))->all())->toBe([])
        ->and($many->search(static fn (string $sql): bool => str_starts_with($sql, 'update "sequence_trigger_switches"')))
        ->toBeLessThan($many->search(static fn (string $sql): bool => str_starts_with($sql, 'select * from "sequence_enrollments"')));
});

it('pauses every run a departing member owns, is assigned by the plan or was handed, and no other', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    ($this->start)(count: 3);
    [$owned, $handed, $other] = Enrollment::orderBy('id')->get();
    $owned->update(['owner_id' => $member->id]);
    livewire(StepControls::class, ['enrollmentId' => $handed->id])->set('assignee', $member->id)->call('apply', 'reassigned')->assertHasNoErrors();
    $planned = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Handover', 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Say hello', 'assignee_id' => $member->id],
    ]], 0);
    resolve(PublishSequence::class)->execute($this->owner, $planned, 1);
    resolve(SetSequenceEnabled::class)->execute($this->owner, $planned, 2, true);
    $person = People::factory()->for($this->workspace)->create();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'], versionId: $planned->refresh()->published_version_id)
        ->call('start')->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $assigned = Enrollment::query()->where('sequence_id', $planned->id)->sole();

    resolve(RemoveWorkspaceMember::class)->remove($this->owner, $this->workspace, $member);

    expect(array_map(static fn (Enrollment $row): string => $row->run()->sole()->state, [$owned, $handed, $assigned, $other]))->toBe(['paused', 'paused', 'paused', 'open']);
});

it('rejects new commands from the closed task without blocking an in-flight stop', function (): void {
    ($this->start)();
    $row = Enrollment::sole();
    $task = ['enrollmentId' => $row->id, 'taskId' => Task::sole()->getKey()];
    $stop = livewire(StepControls::class, $task)->set('reason', 'Do not call');
    livewire(StepControls::class, $task)->call('apply', 'skipped')->assertHasNoErrors();
    $this->travel(2)->days();
    $this->artisan('sequences:run-due')->assertSuccessful();
    livewire(StepControls::class, $task)->assertDontSeeHtml('data-stop-run')
        ->call('apply', 'contacted')->assertHasErrors('stale')
        ->set('reason', 'Wrong step')->call('apply', 'stopped')->assertHasErrors('stale');
    expect($row->run->state)->toBe('open')->and($row->run->step_id)->toBe($this->second);
    $stop->call('apply', 'stopped')->assertHasNoErrors();
    expect($row->run->refresh()->state)->toBe('stopped')->and(SequenceTask::whereNull('closed_at')->count())->toBe(0);
});

it('stops only this run and withdraws only outstanding work', function (bool $completeFirst): void {
    ($this->start)(['policy' => 'ask'], count: 2);
    [$row, $other] = Enrollment::orderBy('id')->get();
    $status = CustomAttribute::forEntity(Task::class)->where('code', TaskField::STATUS)->sole();
    $stop = livewire(StepControls::class, ['enrollmentId' => $row->id]);
    $log = livewire(StepControls::class, ['enrollmentId' => $row->id]);
    if ($completeFirst) {
        $log->call('apply', 'sent')->assertHasNoErrors();
        $this->travel(2)->days();
        $this->artisan('sequences:run-due')->assertSuccessful();
    }
    $stop->set('reason', '  ')->call('apply', 'stopped')->assertHasErrors('reason')
        ->set('reason', 'Requested by Lee')->call('apply', 'stopped')->assertHasNoErrors();
    if (! $completeFirst) {
        $log->call('apply', 'sent')->assertNotified(__('sequences::work.stale'));
    }
    $this->travel(7)->days();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $tasks = SequenceTask::where('run_id', $row->run_id)->orderBy('id')->pluck('task_id');
    expect($row->load('run')->run->state)->toBe('stopped')->and($row->run->wake_at)->toBeNull()->and($row->refresh()->ended_at)->not->toBeNull()
        ->and(SequenceTask::whereNull('closed_at')->sole()->run_id)->toBe($other->run_id)
        ->and(Task::query()->listed()->whereKey($tasks->last())->exists())->toBeFalse()
        ->and(Task::with('customAttributeValues.customAttribute')->findOrFail($tasks->last())->getCustomAttributeValue($status))->toBeNull();
    if ($completeFirst) {
        expect(Task::with('customAttributeValues.customAttribute')->findOrFail($tasks->first())->getCustomAttributeValue($status))->toBe($status->optionIdsIn(OptionCategory::Completed)[0]);
    }
})->with([true, false]);

it('pauses a departing assignee and requires reassignment and a confirmed future date before resuming', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    ($this->start)(['assignee_id' => $member->id, 'policy' => 'expire']);
    $row = Enrollment::sole();
    resolve(RemoveWorkspaceMember::class)->remove($this->owner, $this->workspace, $member);
    expect($row->run->state)->toBe('paused')->and($row->run->wake_at)->toBeNull();
    $this->travel(3)->days();
    $this->artisan('sequences:run-due')->assertSuccessful();
    livewire(StepControls::class, ['enrollmentId' => $row->id])->set('date', '2027-01-08T10:00')->call('apply', 'resumed')->assertHasErrors('hold')
        ->set('assignee', $member->id)->call('apply', 'reassigned')->assertHasErrors('assignee')
        ->set('assignee', $this->owner->id)->call('apply', 'reassigned')->assertHasNoErrors()
        ->set('date', '2027-01-02T10:00')->call('apply', 'resumed')->assertHasErrors('date')
        ->set('date', '2027-01-08T18:00')->call('apply', 'resumed')->assertHasErrors('date')
        ->set('date', '2027-01-08T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    expect($row->refresh()->owner_id)->toBe($this->owner->id)->and($row->run->state)->toBe('open')
        ->and($row->run->wake_at->toDateTimeString())->toBe('2027-01-11 14:00:00')
        ->and(Task::sole()->assignees->modelKeys())->toBe([$this->owner->id])
        ->and(Task::sole()->customAttributeValues()->whereNotNull('datetime_value')->sole()->datetime_value->toDateTimeString())->toBe('2027-01-08 15:00:00');
});

it('holds expiry on lost access and keeps the same task until a new date is confirmed', function (): void {
    ($this->start)(['policy' => 'expire']);
    $row = Enrollment::sole();
    $taskId = Task::sole()->id;
    $this->owner->update(['email_verified_at' => null]);
    $this->travel(3)->days();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($row->run->state)->toBe('paused')->and($row->run->wake_at)->toBeNull()
        ->and($row->run->events()->where('reason', 'held')->count())->toBe(1);
    $this->owner->update(['email_verified_at' => now()]);
    $this->artisan('sequences:run-due')->assertSuccessful();
    livewire(StepControls::class, ['enrollmentId' => $row->id])->call('apply', 'resumed')->assertHasErrors('date')
        ->set('date', '2027-01-08T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    expect($row->run->refresh()->state)->toBe('open')->and($row->run->events()->where('reason', 'expired')->count())->toBe(0)
        ->and(SequenceTask::whereNull('closed_at')->sole()->task_id)->toBe($taskId);
});

it('checks current permissions and membership before changing the same step', function (): void {
    ($this->start)();
    $row = Enrollment::sole();
    $outsider = User::factory()->withWorkspace()->create();
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);
    $controls = livewire(StepControls::class, ['enrollmentId' => $row->id])
        ->set('assignee', $outsider->id)->call('apply', 'reassigned')->assertHasErrors('assignee');
    $this->workspace->users()->updateExistingPivot($member, ['role' => 'viewer']);
    $controls->call('apply', 'sent')->assertForbidden();
    $this->actingAs($member->fresh());
    livewire(StepControls::class, ['enrollmentId' => $row->id])->assertDontSeeHtml('data-stop-run');
    $this->actingAs($outsider);
    Filament::setTenant($outsider->currentWorkspace);
    livewire(StepControls::class, ['enrollmentId' => $row->id])->assertNotFound();
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    expect($row->run->state)->toBe('open')->and($row->run->events()->count())->toBe(2)
        ->and(Task::sole()->assignees->modelKeys())->toBe([$this->owner->id]);
});

it('applies an exact replay of a request once and refuses the same request id for a different change', function (): void {
    ($this->start)();
    $row = Enrollment::sole();
    $request = (string) Str::ulid();
    resolve(PauseRun::class)->execute($this->owner, $row, $this->first, 'Away this week', $request);
    resolve(PauseRun::class)->execute($this->owner, $row->refresh(), $this->first, 'Away this week', $request);

    expect(fn () => resolve(PauseRun::class)->execute($this->owner, $row->refresh(), $this->first, 'Out sick', $request))
        ->toThrow(ValidationException::class, __('sequences::work.stale'))
        ->and($row->run->refresh()->state)->toBe('paused')
        ->and($row->run->events()->where('reason', 'paused')->count())->toBe(1);
});

it('keeps a paused run paused while the hosted plan does not include sequences and resumes it once it does', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();
    ($this->start)();
    $row = Enrollment::sole();
    livewire(StepControls::class, ['enrollmentId' => $row->id])->set('reason', 'Away this week')->call('apply', 'paused')->assertHasNoErrors();
    $controls = livewire(StepControls::class, ['enrollmentId' => $row->id])->set('date', '2027-01-07T11:00');
    $this->workspace->forceFill(['trial_ends_at' => now()->addDay()])->save();

    $controls->call('apply', 'resumed')->assertForbidden();
    expect($row->run->refresh()->state)->toBe('paused');

    $this->workspace->forceFill(['trial_ends_at' => null])->save();
    livewire(StepControls::class, ['enrollmentId' => $row->id])->set('date', '2027-01-07T11:00')->call('apply', 'resumed')->assertHasNoErrors();
    expect($row->run->refresh()->state)->not->toBe('paused');
});
