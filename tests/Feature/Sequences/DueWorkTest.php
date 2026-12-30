<?php

declare(strict_types=1);

use App\Contracts\Entitlements;
use App\Enums\CreationSource;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\CustomAttributeType;
use App\Enums\Plan;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Sequences\Actions\OpenReminder;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\RetryReminder;
use Relaticle\Sequences\Actions\RunDueStep;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Console\Commands\RunDueSequencesCommand;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Jobs\RunDueStepJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;

mutates(RunDueSequencesCommand::class, RunDueStepJob::class, RunDueStep::class, OpenReminder::class, AdvanceRun::class, RetryReminder::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 14:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->assignee = User::factory()->create();
    $this->workspace->users()->attach($this->assignee, ['role' => 'member']);
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, [
        'name' => 'Trial follow-up', 'steps' => [
            ['id' => $this->first, 'kind' => 'email', 'title' => 'Email', 'assignee_id' => $this->assignee->id, 'policy' => 'ask'],
            ['id' => $this->second, 'kind' => 'task', 'title' => 'Call', 'gap' => 2],
        ],
    ], 0);
    resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    $this->person = People::factory()->for($this->workspace)->create();
});

it('recovers a missed wake without a second task', function (): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start')->assertHasNoErrors();
    $run = Run::sole();
    expect($run->wake_at->toDateTimeString())->toBe('2027-01-04 14:00:00');
    auth()->forgetUser();
    resolve(CurrentWorkspace::class)->forget();
    Queue::fake([RunDueStepJob::class]);
    Notification::fake();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->artisan('sequences:run-due')->assertSuccessful();
    Queue::assertPushed(RunDueStepJob::class, 1);
    $this->travelTo('2027-01-06 14:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    Queue::assertPushed(RunDueStepJob::class, 2);
    $jobs = Queue::pushed(RunDueStepJob::class);
    app()->call([$jobs->last(), 'handle']);
    app()->call([$jobs->first(), 'handle']);
    expect(auth()->user())->toBeNull()->and(resolve(CurrentWorkspace::class)->get())->toBeNull();
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $taskTitles = Task::pluck('title')->all();
    expect($taskTitles)->toBe(['Email']);
    $task = Task::sole();
    expect($task->assignees->modelKeys())->toBe([$this->assignee->id])
        ->and($task->people->modelKeys())->toBe([$this->person->id])
        ->and($task->creation_source)->toBe(CreationSource::SYSTEM)
        ->and($task->creator_id)->toBe($this->owner->id)
        ->and($task->customAttributeValues()->whereNotNull('datetime_value')->sole()->datetime_value->toDateTimeString())->toBe('2027-01-04 14:00:00')
        ->and(SequenceTask::sole()->task_id)->toBe($task->getKey())
        ->and($run->refresh()->state)->toBe('open')->and($run->wake_at)->toBeNull()
        ->and($run->events()->where('reason', 'opened')->count())->toBe(1);
    Notification::assertSentToTimes($this->assignee, TaskAssignedNotification::class, 1);
    $this->assertDatabaseCount('emails', 0);
});

it('locks the enrollment and the run before it opens the task of a step', function (): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start')->assertHasNoErrors();
    Notification::fake();
    DB::enableQueryLog();
    resolve(RunDueStep::class)->execute($this->workspace->id, Run::sole()->id, $this->first);
    $queries = collect(DB::getQueryLog())->pluck('query');
    $first = static fn (string ...$parts): int|false => $queries->search(static fn (string $sql): bool => Str::containsAll($sql, $parts));

    expect(Task::query()->count())->toBe(1)
        ->and($first('from "sequence_enrollments"', 'for update'))->toBeInt()->toBeLessThan($first('insert into "tasks"'))
        ->and($first('from "sequence_runs"', 'for update'))->toBeInt()->toBeLessThan($first('insert into "tasks"'));
});

it('leaves the original wake and no assignment notice when the outer transaction rolls back', function (): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start');
    $run = Run::sole();
    Notification::fake();
    $job = new RunDueStepJob($this->workspace->id, $run->id, $this->first);
    expect(static function () use ($job): void {
        DB::transaction(static function () use ($job): never {
            app()->call([$job, 'handle']);
            expect(Run::sole()->state)->toBe('open');
            Notification::assertNothingSent();
            throw new RuntimeException('Commit interrupted');
        });
    })->toThrow(RuntimeException::class, 'Commit interrupted');
    expect($run->refresh()->state)->toBe('waiting')->and($run->wake_at->equalTo(now()))->toBeTrue()
        ->and($run->attempts)->toBe(0)->and($run->events()->count())->toBe(1)
        ->and(SequenceTask::count())->toBe(0)->and(Task::count())->toBe(0);
    Notification::assertNothingSent();
    $this->artisan('sequences:run-due')->assertSuccessful();
    Notification::assertSentToTimes($this->assignee, TaskAssignedNotification::class, 1);
});

it('waits for resolution or the overridden successor date on a reminder that can expire', function (): void {
    $steps = $this->sequence->draft->toArray()['steps'];
    $steps[0]['policy'] = 'expire';
    $draft = resolve(SaveSequence::class)->execute($this->owner, $this->sequence, ['name' => 'Renewal', 'steps' => $steps], 3);
    resolve(PublishSequence::class)->execute($this->owner, $draft, 4);
    $company = Company::factory()->for($this->workspace)->create();
    $this->person->update(['company_id' => $company->id]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$company->id => 'company'])
        ->call('recipient', $company->id, $this->person->id)->set("rows.$company->id.overrides.$this->second.gap", 3)
        ->call('start')->assertHasNoErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $run = Run::sole();
    expect($run->state)->toBe('open')->and($run->expected_event)->toBe("resolve:$this->first")
        ->and($run->wake_at->toDateTimeString())->toBe('2027-01-07 14:00:00')
        ->and(Task::sole()->companies->modelKeys())->toBe([$company->id]);
});

it('rolls back a crash after assignment and restores the worker before another workspace runs', function (): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])
        ->set("rows.{$this->person->id}.overrides.$this->first.title", 'Send pricing')->call('start');
    $run = Run::sole();
    $draft = resolve(SaveSequence::class)->execute($this->owner, $this->sequence, ['name' => 'New', 'steps' => [
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Replacement'],
    ]], 3);
    resolve(PublishSequence::class)->execute($this->owner, $draft, 4);
    $other = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $workspace = $other->currentWorkspace;
    $workspace->users()->attach($this->owner, ['role' => 'viewer']);
    $this->owner->switchWorkspace($workspace);
    $this->actingAs($other);
    Filament::setTenant($workspace);
    TenantContextService::setTenantId($workspace->id);
    CurrentSource::bind(CreationSource::IMPORT);
    $sequence = resolve(SaveSequence::class)->execute($other, null, ['name' => 'Renewal', 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Review pricing'],
    ]], 0);
    resolve(PublishSequence::class)->execute($other, $sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($other, $sequence, 2, true);
    $person = People::factory()->for($workspace)->create();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->call('start');
    $second = Run::sole();
    Notification::fake();
    $crash = true;
    SequenceTask::created(static function () use (&$crash): void {
        if ($crash) {
            $crash = false;
            throw new RuntimeException('Interrupted before commit');
        }
    });
    $firstJob = new RunDueStepJob($this->workspace->id, $run->id, $this->first);
    app()->call([$firstJob, 'handle']);
    Notification::assertNothingSent();
    $this->assertDatabaseCount('tasks', 0);
    $this->assertDatabaseCount('sequence_tasks', 0);
    expect($run->refresh()->wake_at->toDateTimeString())->toBe('2027-01-04 14:01:00')
        ->and($run->attempts)->toBe(1)->and(auth()->user())->toBe($other)
        ->and(resolve(CurrentWorkspace::class)->get())->toBe($workspace)
        ->and(Filament::getTenant())->toBe($workspace)
        ->and(TenantContextService::explicitTenantId())->toBe($workspace->id)
        ->and(CurrentSource::get())->toBe(CreationSource::IMPORT);
    app()->call([$firstJob, 'handle']);
    $this->assertDatabaseCount('tasks', 0);
    app()->call([new RunDueStepJob($workspace->id, $second->id, $second->step_id), 'handle']);
    expect(Task::sole()->people->modelKeys())->toBe([$person->id])->and(Task::sole()->assignees->modelKeys())->toBe([$other->id]);
    $this->travel(1)->minute();
    app()->call([$firstJob, 'handle']);
    expect(auth()->user())->toBe($other)->and(resolve(CurrentWorkspace::class)->get())->toBe($workspace)
        ->and(Filament::getTenant())->toBe($workspace)
        ->and(TenantContextService::explicitTenantId())->toBe($workspace->id)->and(CurrentSource::get())->toBe(CreationSource::IMPORT)
        ->and($this->owner->fresh()->current_workspace_id)->toBe($workspace->id);
    resolve(CurrentWorkspace::class)->within($this->workspace, function (): void {
        $task = Task::sole();
        expect($task->title)->toBe('Send pricing')->and($task->people->modelKeys())->toBe([$this->person->id])
            ->and($task->assignees->modelKeys())->toBe([$this->assignee->id])
            ->and($task->customAttributeValues()->whereNotNull('datetime_value')->sole()->tenant_id)->toBe($this->workspace->id);
    });
    Notification::assertSentToTimes($this->assignee, TaskAssignedNotification::class, 1);
});

it('takes only a due waiting step in its own workspace', function (): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start');
    $run = Run::sole();
    $other = User::factory()->withWorkspace()->create();
    RunDueStepJob::dispatchSync($other->current_workspace_id, $run->id, $this->first);
    RunDueStepJob::dispatchSync($this->workspace->id, $run->id, $this->second);
    $this->travel(-1)->minute();
    RunDueStepJob::dispatchSync($this->workspace->id, $run->id, $this->first);
    $this->travel(1)->minute();
    foreach (['paused', 'pending', 'dismissed', 'stopped'] as $state) {
        $run->update(['state' => $state]);
        RunDueStepJob::dispatchSync($this->workspace->id, $run->id, $this->first);
    }
    expect($run->events()->count())->toBe(1)->and(Task::count())->toBe(0);
});

it('stops retrying after three attempts and only accepts the owner’s current retry once', function (): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start');
    $row = Enrollment::sole();
    $run = $row->run;
    Notification::fake();
    $failures = 3;
    Task::creating(static function () use (&$failures): void {
        if ($failures-- > 0) {
            throw new RuntimeException('Temporary failure');
        }
    });
    foreach ([1, 2, 3] as $attempt) {
        $this->artisan('sequences:run-due')->assertSuccessful();
        expect($run->refresh()->attempts)->toBe($attempt);
        $this->travel(10)->minutes();
    }
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($run->state)->toBe('failed')->and($run->wake_at)->toBeNull()->and(Task::count())->toBe(0);
    $retry = $run->expected_event;
    $this->assignee->switchWorkspace($this->workspace);
    $this->actingAs($this->assignee);
    livewire(Recipients::class, ['sequenceId' => $row->sequence_id])->assertDontSeeHtml('data-retry-reminder')
        ->assertSee('Only the enrollment owner')
        ->call('retry', $row->id, $this->first, $retry)->assertForbidden();
    $turn = __('sequences::report.next.failed', ['owner' => $this->owner->name]);
    livewire(StepControls::class, ['enrollmentId' => $row->id])->assertSee(__('sequences::progress.exhausted'))->assertSee($turn);
    $this->actingAs($this->owner);
    livewire(StepControls::class, ['enrollmentId' => $row->id])
        ->assertSee(__('sequences::progress.exhausted'))->assertDontSee($turn)->assertSeeHtml('data-review-run');
    $panel = livewire(Recipients::class, ['sequenceId' => $row->sequence_id])->assertSee('Retry task')
        ->call('retry', $row->id, $this->first, 'retry:stale')->assertSee('Retry task')
        ->call('retry', $row->id, $this->second, $retry)->assertSee('Retry task')
        ->call('retry', $row->id, $this->first, $retry)->assertDontSee('Retry task');
    $this->artisan('sequences:run-due')->assertSuccessful();
    $panel->call('retry', $row->id, $this->first, $retry)->assertSee('Task created');
    expect($run->events()->where('reason', 'retried')->count())->toBe(1)->and(Task::count())->toBe(1);
    Notification::assertSentToTimes($this->assignee, TaskAssignedNotification::class, 1);
});

it('rechecks the selected address on retries without substituting a new recipient', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['lee@example.test']]]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])
        ->set("rows.{$this->person->id}.address", 'lee@example.test')->call('start');
    $row = Enrollment::sole();
    $this->person->update(['custom_attributes' => ['emails' => ['other@example.test']]]);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $run = $row->run;
    $event = $run->expected_event;
    $panel = livewire(Recipients::class, ['sequenceId' => $row->sequence_id])->assertSee('Check the recipient')
        ->call('retry', $row->id, $this->first, $event);
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($run->refresh()->expected_event)->not->toBe($event)->and($run->state)->toBe('failed')->and(Task::count())->toBe(0);
    $this->person->update(['custom_attributes' => ['emails' => ['lee@example.test']]]);
    $panel->call('retry', $row->id, $this->first, $event)->assertSee('Retry task')
        ->call('retry', $row->id, $this->first, $run->expected_event)->assertSee('Retry scheduled');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::sole()->people->modelKeys())->toBe([$this->person->id]);
});

it('holds work when the owner, assignee or recipient loses access', function (string $lost): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start');
    match ($lost) {
        'owner' => $this->owner->update(['email_verified_at' => null]),
        'assignee' => $this->workspace->users()->detach($this->assignee),
        'person' => $this->person->delete(),
    };
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Run::sole()->state)->toBe('failed')->and(Run::sole()->wake_at)->toBeNull()->and(Task::count())->toBe(0);
})->with(['owner', 'assignee', 'person']);

it('holds a due reminder when the hosted plan no longer includes sequences and retries after restoration', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start')->assertHasNoErrors();
    $row = Enrollment::sole();
    $this->workspace->forceFill(['trial_ends_at' => now()->addDay()])->save();
    expect(resolve(Entitlements::class)->allowsAccess($this->workspace))->toBeTrue();
    Notification::fake();

    $this->artisan('sequences:run-due')->assertSuccessful();

    $run = $row->run;
    expect([$run->state, $run->wake_at, Task::count(), SequenceTask::count()])->toBe(['failed', null, 0, 0]);
    Notification::assertNotSentTo($this->assignee, TaskAssignedNotification::class);
    $this->workspace->forceFill(['trial_ends_at' => null])->save();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::count())->toBe(0);
    livewire(Recipients::class, ['sequenceId' => $row->sequence_id])->assertSee('workspace access')
        ->call('retry', $row->id, $this->first, $run->expected_event)->assertSee('Retry scheduled');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::sole()->title)->toBe('Email')->and($run->refresh()->state)->toBe('open');
    Notification::assertSentToTimes($this->assignee, TaskAssignedNotification::class, 1);
});

it('holds a reminder until its required task attribute is restored', function (TaskField $field, array $change): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])
        ->set("rows.{$this->person->id}.overrides.$this->first.notes", 'Confirm the revised annual price')->call('start')->assertHasNoErrors();
    $row = Enrollment::sole();
    $attribute = CustomAttribute::query()->forEntity(Task::class)->where('code', $field)->sole();
    $original = $attribute->only(array_keys($change));
    $attribute->forceFill($change)->save();
    Notification::fake();

    $this->artisan('sequences:run-due')->assertSuccessful();

    $run = $row->run;
    expect([$run->state, $run->wake_at, Task::count(), SequenceTask::count()])->toBe(['failed', null, 0, 0]);
    Notification::assertNotSentTo($this->assignee, TaskAssignedNotification::class);
    $panel = livewire(Recipients::class, ['sequenceId' => $row->sequence_id])->assertSee($field->getDisplayName())->assertSee('Retry task');
    $attribute->forceFill($original)->save();
    $panel->call('retry', $row->id, $this->first, $run->expected_event)->assertSee('Retry scheduled');
    $this->artisan('sequences:run-due')->assertSuccessful();
    $task = Task::with('customAttributeValues.customAttribute')->sole();
    $description = CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::DESCRIPTION)->sole();
    expect($task->getCustomAttributeValue($description))->toContain('Confirm the revised annual price');
    expect($task->customAttributeValues()->whereNotNull('datetime_value')->sole()->datetime_value->toDateTimeString())->toBe('2027-01-04 14:00:00');
    expect(SequenceTask::sole()->task_id)->toBe($task->id);
    Notification::assertSentToTimes($this->assignee, TaskAssignedNotification::class, 1);
})->with([
    'disabled description' => [TaskField::DESCRIPTION, ['active' => false]],
    'incompatible description' => [TaskField::DESCRIPTION, ['type' => CustomAttributeType::TEXT->value]],
    'missing due date' => [TaskField::DUE_DATE, ['code' => 'old_due_date']],
    'disabled due date' => [TaskField::DUE_DATE, ['active' => false]],
    'incompatible due date' => [TaskField::DUE_DATE, ['type' => CustomAttributeType::DATE->value]],
]);

it('opens a reminder without instructions when the description is disabled', function (): void {
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start')->assertHasNoErrors();
    CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::DESCRIPTION)->sole()->forceFill(['active' => false])->save();

    $this->artisan('sequences:run-due')->assertSuccessful();

    expect(Task::sole()->title)->toBe('Email')->and(Run::sole()->state)->toBe('open');
});
