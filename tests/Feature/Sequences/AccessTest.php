<?php

declare(strict_types=1);

use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Actions\Task\CompleteTask;
use App\Actions\Task\UpdateTask;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Sequences\Actions\PauseRun;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\StartEnrollmentBatch;
use Relaticle\Sequences\Actions\StopRun;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\ExportRuns;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMember;
use Relaticle\Sequences\Notifications\DecisionNeededNotification;
use Relaticle\Sequences\Notifications\ReplyReceivedNotification;
use Relaticle\Sequences\Policies\SequencePolicy;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(Sequence::class, SequencePolicy::class, Enrollment::class, Proposal::class);

beforeEach(function (): void {
    sequenceAuthorityFixture()->call($this);
    $this->manualSteps = [
        ['id' => $this->manual, 'kind' => 'task', 'title' => 'Call about the offer'],
        ['id' => $this->auto, 'kind' => 'task', 'title' => 'Check the answer', 'gap' => 2],
    ];
    $this->grant = fn (User $user, SequenceAccess $access): SequenceMember => SequenceMember::query()->create([
        'workspace_id' => $this->workspace->id, 'sequence_id' => $this->sequence->id, 'user_id' => $user->id, 'access' => $access,
    ]);
    $this->open = function (User $runOwner): Enrollment {
        $enrollment = ($this->enroll)($this->renewal);
        $enrollment->update(['owner_id' => $runOwner->id]);
        ($this->due)();

        return $enrollment->refresh();
    };
    $this->offered = function (User $user, Enrollment $run): array {
        ($this->as)($user);
        $html = livewire(StepControls::class, ['enrollmentId' => $run->id])->html();
        $controls = ['data-outcome="completed"', 'data-outcome="skipped"', 'data-contact-made', 'data-pause-run', 'data-resume-run', 'data-reassign-step', 'data-opt-out', 'data-stop-run'];

        return array_values(array_filter($controls, static fn (string $control): bool => str_contains($html, $control)));
    };
});

it('gives a member the higher of the workspace default and their own level', function (SequenceAccess $default, ?SequenceAccess $own, SequenceAccess $expected): void {
    ($this->publish)($this->manualSteps);
    $member = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    $this->sequence->update(['access' => $default]);
    if ($own instanceof SequenceAccess) {
        ($this->grant)($member, $own);
    }

    ($this->as)($member);

    expect($this->sequence->refresh()->accessFor($member))->toBe($expected)
        ->and(Sequence::query()->visibleTo($member)->exists())->toBe($expected !== SequenceAccess::None)
        ->and($member->can('view', $this->sequence))->toBe($expected !== SequenceAccess::None)
        ->and($member->can('enroll', $this->sequence))->toBe(in_array($expected, [SequenceAccess::Edit, SequenceAccess::Enroll], true))
        ->and($member->can('update', $this->sequence))->toBe($expected === SequenceAccess::Edit)
        ->and($member->can('share', $this->sequence))->toBe($expected === SequenceAccess::Edit);
})->with([
    'open to everyone' => [SequenceAccess::Edit, null, SequenceAccess::Edit],
    'a lower row takes nothing away' => [SequenceAccess::Edit, SequenceAccess::View, SequenceAccess::Edit],
    'enroll by default' => [SequenceAccess::Enroll, null, SequenceAccess::Enroll],
    'view, raised to enroll' => [SequenceAccess::View, SequenceAccess::Enroll, SequenceAccess::Enroll],
    'hidden, raised to view' => [SequenceAccess::None, SequenceAccess::View, SequenceAccess::View],
    'hidden' => [SequenceAccess::None, null, SequenceAccess::None],
]);

it('keeps edit access for owners, admins and the author, and takes it from a demoted admin', function (): void {
    $author = ($this->member)(WorkspaceRole::Member, 'Ada Author');
    $admin = ($this->member)(WorkspaceRole::Admin, 'Adam Admin');
    ($this->as)($author);
    $this->sequence = resolve(SaveSequence::class)->execute($author, null, ['name' => 'Private follow-up'], 0);
    $this->sequence->update(['access' => SequenceAccess::None]);
    $this->sequence->refresh();

    expect($this->sequence->accessFor($this->owner))->toBe(SequenceAccess::Edit)
        ->and($this->sequence->accessFor($admin))->toBe(SequenceAccess::Edit)
        ->and($this->sequence->accessFor($author))->toBe(SequenceAccess::Edit);

    $this->workspace->users()->updateExistingPivot($admin->id, ['role' => WorkspaceRole::Member->value]);
    ($this->as)($admin = User::query()->findOrFail($admin->id));

    expect($this->sequence->accessFor($admin))->toBe(SequenceAccess::None)
        ->and(Sequence::query()->visibleTo($admin)->exists())->toBeFalse();
});

it('opens a sequence to read for someone who cannot edit it', function (SequenceAccess $access, bool $enrolls): void {
    ($this->publish)($this->manualSteps);
    $member = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    $this->sequence->update(['access' => $access]);
    ($this->as)($member);

    livewire(EditSequence::class, ['sequenceId' => $this->sequence->id])
        ->assertSee('Renewal follow-up')->assertSee('Call about the offer')->assertSee('Check the answer')
        ->assertSee(__($enrolls ? 'sequences::library.enroll_only' : 'sequences::library.view_only'))
        ->assertDontSeeLivewire(SequenceEditor::class)->assertSeeLivewire(Recipients::class)
        ->{$enrolls ? 'assertSeeHtml' : 'assertDontSeeHtml'}('data-enroll-version="'.$this->sequence->published_version_id.'"');
    livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])->assertForbidden();
})->with(['view' => [SequenceAccess::View, false], 'enroll' => [SequenceAccess::Enroll, true]]);

it('tells a reader how records enter, how long each step waits and what happens to a late one', function (): void {
    ($this->publish)([
        ['id' => $this->manual, 'kind' => 'email', 'title' => 'Send the offer', 'subject' => 'Your offer', 'body' => '<p>Here is the offer.</p>', 'notes' => 'Check the price first', 'policy' => 'ask'],
        ['id' => $this->auto, 'kind' => 'task', 'title' => 'Check the answer', 'gap' => 2, 'unit' => 'business', 'assignee_id' => $this->owner->id],
    ], ['trigger' => ['entity' => 'people', 'event' => 'created']]);
    $this->sequence->update(['access' => SequenceAccess::View]);
    ($this->as)(($this->member)(WorkspaceRole::Member, 'Mia Member'));

    $this->get(EditSequence::getUrl(['sequenceId' => $this->sequence->id]))->assertOk()->assertSeeTextInOrder([
        'When a person is created', 'Set up, off', 'Step 1 starts', 'right away',
        'Send the offer', 'Your offer', 'Here is the offer.', 'Instructions', 'Check the price first', 'Remind a person', 'Enrollment owner', 'Wait until it is done or skipped',
        'Wait', '2 business days', 'Check the answer', $this->owner->name, 'Close it after 14 days',
    ])->assertDontSeeText('Ask me');
});

it('tells a reader which parts of a draft are still empty', function (): void {
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'draft'],
        ['id' => (string) Str::ulid(), 'kind' => 'note', 'title' => 'Log the offer'],
        ['id' => (string) Str::ulid(), 'kind' => 'update', 'title' => 'Update the company', 'entity' => 'company'],
    ]], 0);
    $this->sequence->update(['access' => SequenceAccess::View]);
    ($this->as)(($this->member)(WorkspaceRole::Member, 'Mia Member'));

    $this->get(EditSequence::getUrl(['sequenceId' => $this->sequence->id]))->assertOk()
        ->assertSeeTextInOrder(['Enrolled by hand', 'No subject yet', 'No message yet', 'No text yet', 'Changes the company', 'No field to change yet']);
});

it('closes an open sequence when its reader loses access', function (): void {
    ($this->publish)($this->manualSteps);
    $member = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    $this->sequence->update(['access' => SequenceAccess::View]);
    ($this->as)($member);
    $page = livewire(EditSequence::class, ['sequenceId' => $this->sequence->id]);
    $recipients = livewire(Recipients::class, ['sequenceId' => $this->sequence->id]);

    $this->sequence->update(['access' => SequenceAccess::None, 'name' => 'Renamed in private']);

    $page->dispatch('ai-write-completed')->assertRedirect(Sequences::getUrl())->assertDontSee('Renamed in private');
    $recipients->call('$refresh')->assertForbidden();
    $this->get(EditSequence::getUrl(['sequenceId' => $this->sequence->id]))->assertNotFound();
});

it('gives a member who joins again only what everyone has', function (): void {
    ($this->publish)($this->manualSteps);
    $member = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    $this->sequence->update(['access' => SequenceAccess::None]);
    ($this->grant)($member, SequenceAccess::Edit);

    resolve(RemoveWorkspaceMember::class)->remove($this->owner, $this->workspace, $member);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member = User::query()->findOrFail($member->id);
    $member->update(['current_workspace_id' => $this->workspace->id]);
    ($this->as)($member->refresh());

    expect($this->sequence->refresh()->accessFor($member))->toBe(SequenceAccess::None);
});

it('lets a run owner without access see and stop their own run and nothing else', function (): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $stranger = ($this->member)(WorkspaceRole::Member, 'Sam Stranger');
    $run = ($this->open)($runner);
    $this->sequence->update(['access' => SequenceAccess::None]);

    ($this->as)($stranger);
    expect(Enrollment::query()->visibleTo($stranger)->exists())->toBeFalse()
        ->and(fn () => resolve(StopRun::class)->execute($stranger, $run, 'Not mine', 'stranger'))->toThrow(HttpException::class)
        ->and($run->refresh()->ended_at)->toBeNull();

    ($this->as)($runner);
    expect(Enrollment::query()->visibleTo($runner)->pluck('id')->all())->toBe([$run->id])
        ->and($runner->can('view', $this->sequence->refresh()))->toBeFalse()
        ->and(fn () => resolve(PauseRun::class)->execute($runner, $run, $run->run->step_id, 'Away', 'pause'))->toThrow(HttpException::class);

    resolve(StopRun::class)->execute($runner, $run, 'Customer said no', 'stop');

    expect($run->refresh()->ended_at)->not->toBeNull()
        ->and($run->run()->sole()->state)->toBe('stopped');
});

it('leaves a run owner who can only view the sequence the stop button and the outcome of their own step', function (): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $run = ($this->open)($runner);
    $this->sequence->update(['access' => SequenceAccess::View]);

    expect(($this->offered)($this->owner, $run))->toBe(['data-outcome="completed"', 'data-outcome="skipped"', 'data-contact-made', 'data-pause-run', 'data-reassign-step', 'data-opt-out', 'data-stop-run'])
        ->and(($this->offered)($runner, $run))->toBe(['data-outcome="completed"', 'data-outcome="skipped"', 'data-stop-run'])
        ->and(($this->offered)(($this->member)(WorkspaceRole::Member, 'Mia Member'), $run))->toBe([]);

    ($this->as)($runner);
    $page = livewire(StepControls::class, ['enrollmentId' => $run->id])->assertSeeHtml('data-stop-run');
    ($this->as)($this->owner);
    resolve(CompleteTask::class)->execute($this->owner, Task::query()->sole());
    ($this->as)($runner);
    $page->call('$refresh')->assertDontSeeHtml('data-stop-run');
});

it('offers only stop to a run owner who can only view the sequence, on a paused run', function (): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $run = ($this->open)($runner);
    ($this->as)($this->owner);
    resolve(PauseRun::class)->execute($this->owner, $run, $run->run->step_id, 'Away', 'pause');
    $this->sequence->update(['access' => SequenceAccess::View]);

    expect(($this->offered)($this->owner, $run))->toBe(['data-contact-made', 'data-resume-run', 'data-reassign-step', 'data-opt-out', 'data-stop-run'])
        ->and(($this->offered)($runner, $run))->toBe(['data-stop-run']);
});

it('offers only stop to a run owner who can only view the sequence, on a held step', function (): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'])
        ->call('recipient', $this->renewal->id, $this->person->id)->set("rows.{$this->renewal->id}.address", '')->call('start')->assertHasNoErrors();
    ($this->due)();
    $run = Enrollment::query()->sole();
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $run->update(['owner_id' => $runner->id]);
    $this->sequence->update(['access' => SequenceAccess::View]);

    expect($run->automationHold())->toBe('address')
        ->and(($this->offered)($this->owner, $run))->toContain('data-outcome="skipped"', 'data-stop-run')
        ->and(($this->offered)($runner, $run))->toBe(['data-stop-run']);
});

it('lets the person a task was given to finish it without access to the sequence', function (): void {
    $assignee = ($this->member)(WorkspaceRole::Member, 'Tess Tasker');
    $this->manualSteps[0]['assignee_id'] = $assignee->id;
    ($this->publish)($this->manualSteps);
    $run = ($this->open)($this->owner);
    $this->sequence->update(['access' => SequenceAccess::None]);

    ($this->as)($assignee);
    resolve(CompleteTask::class)->execute($assignee, Task::query()->sole());

    expect($run->run()->sole()->step_id)->toBe($this->auto)
        ->and(Enrollment::query()->visibleTo($assignee)->exists())->toBeFalse();
});

it('shows the run on the page of the record it follows and of the person it writes to', function (string $page, string $record, string $other): void {
    ($this->publish)($this->manualSteps);
    $run = ($this->open)($this->owner);

    ($this->as)($this->owner);
    livewire($page, ['record' => $this->{$record}->id])->assertSeeHtml('data-step-controls')
        ->assertSeeInOrder(['Renewal follow-up', 'Task open', 'Step 1 of 2', 'Call about the offer', $this->{$other}->name, $run->address]);
    $run->end('stopped');
    livewire($page, ['record' => $this->{$record}->id])->assertDontSeeHtml('data-step-controls');
})->with([
    'the opportunity' => [ViewOpportunity::class, 'renewal', 'person'],
    'the person' => [ViewPeople::class, 'person', 'renewal'],
]);

it('tells a member who can only read a run its state, its step and whose turn it is', function (): void {
    ($this->publish)($this->manualSteps);
    $run = ($this->open)($this->owner);
    $reader = ($this->member)(WorkspaceRole::Member, 'Rita Reader');
    $this->sequence->update(['access' => SequenceAccess::View]);
    $turn = __('sequences::report.next.open', ['assignee' => $this->owner->name]);

    ($this->as)($this->owner);
    livewire(StepControls::class, ['enrollmentId' => $run->id])->assertSee('Task open')->assertDontSee($turn);
    ($this->as)($reader);
    livewire(StepControls::class, ['enrollmentId' => $run->id])
        ->assertSeeInOrder(['Renewal follow-up', 'Task open', 'Step 1 of 2', 'Call about the offer', $turn])
        ->assertDontSeeHtml('data-outcome')->assertDontSeeHtml('data-review-run');

    ($this->as)($this->owner);
    livewire(StepControls::class, ['enrollmentId' => $run->id])->set('reason', 'On holiday until the 18th')->call('apply', 'paused')->assertHasNoErrors();
    ($this->as)($reader);
    livewire(StepControls::class, ['enrollmentId' => $run->id])->assertSeeInOrder(['Paused', 'On holiday until the 18th'])->assertDontSee($turn);
});

it('shows on a record only that it is in a hidden sequence and who runs it', function (string $page, string $record): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $stranger = ($this->member)(WorkspaceRole::Member, 'Sam Stranger');
    $run = ($this->open)($runner);
    $this->sequence->update(['access' => SequenceAccess::None]);

    ($this->as)($stranger);
    livewire($page, ['record' => $this->{$record}->id])
        ->assertSeeHtml('data-hidden-run')->assertSee(__('sequences::library.hidden_run', ['owner' => 'Rita Runner']))
        ->assertDontSee('Renewal follow-up')->assertDontSeeHtml('data-step-controls');

    ($this->as)($runner);
    livewire($page, ['record' => $this->{$record}->id])->assertDontSeeHtml('data-hidden-run')->assertDontSee('Renewal follow-up');
    livewire(StepControls::class, ['enrollmentId' => $run->id])
        ->assertSeeHtml('data-own-hidden-run')->assertDontSee('Renewal follow-up')->assertDontSee('Call about the offer')
        ->set('reason', 'Customer said no')->call('apply', 'stopped')->assertHasNoErrors()
        ->assertNotified(__('sequences::progress.stopped'));

    expect($run->run()->sole()->state)->toBe('stopped');
})->with([
    'the opportunity' => [ViewOpportunity::class, 'renewal'],
    'the person' => [ViewPeople::class, 'person'],
]);

it('hides a sequence and its texts on :dataset, and still stops an own run there', function (string $surface): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $stranger = ($this->member)(WorkspaceRole::Member, 'Sam Stranger');
    $run = ($this->open)($runner);
    $this->sequence->update(['access' => SequenceAccess::None]);
    $input = ['sequence_id' => $this->sequence->id];

    ($this->as)($stranger);
    auth()->forgetGuards();
    $call = sequenceReads($this, $stranger, $surface);
    expect([$call('ListSequences', []), $call('ListSequenceRuns', []), $call('GetSequence', $input), $call('SequenceReport', $input),
        $call('PreviewEnrollment', ['records' => [($this->record)($this->expansion)]])])->each->not->toContain('Renewal follow-up')->not->toContain('Call about the offer')->not->toContain('Check the answer');

    ($this->as)($runner);
    auth()->forgetGuards();
    $call = sequenceReads($this, $runner, $surface);
    $runs = $call('ListSequenceRuns', []);
    expect($call('ListSequences', []))->not->toContain('Renewal follow-up')
        ->and($runs)->toContain($run->id)->not->toContain('Renewal follow-up')->not->toContain('Call about the offer');

    $stop = ['enrollment_id' => $run->id, 'step_id' => $run->run->step_id, 'revision' => $run->run->events()->count(), 'request_id' => 'stop-own'];
    expect($call('UpdateSequenceRun', ['records' => [[...$stop, 'command' => 'paused', 'reason' => 'Away', 'request_id' => 'pause-own']]]))->toContain(__('sequences::work.denied'))
        ->and($call('UpdateSequenceRun', ['records' => [[...$stop, 'command' => 'stopped', 'reason' => 'Said no']]]))->not->toContain('Renewal follow-up')->not->toContain('"error"');
    if ($surface !== 'rela') {
        expect(DB::table('sequence_runs')->where('id', $run->run_id)->value('state'))->toBe('stopped');
    }
})->with(['rest', 'mcp', 'rela']);

it('leads to the record and names no sequence in an alert its reader can no longer open', function (): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $run = ($this->open)($runner);
    $run->run->transition('failed');
    $runner->notify(new DecisionNeededNotification($this->sequence, $runner->id, DecisionNeededNotification::RUNS));
    ($this->as)($runner);
    $row = $runner->notifications()->sole();

    expect($row->data)->not->toHaveKey('sequence')
        ->and(DecisionNeededNotification::present($row)->getBody())->toBe('Renewal follow-up')
        ->and(DecisionNeededNotification::present($row)->getActions())->toHaveCount(1);

    $this->sequence->update(['access' => SequenceAccess::None]);
    $row = $runner->notifications()->sole();

    expect((string) DecisionNeededNotification::present($row)->getBody())->toBe('')
        ->and(collect(DecisionNeededNotification::present($row)->getActions())->map->getUrl()->all())->toBe([OpportunityResource::getUrl('view', ['record' => $this->renewal], panel: 'app', tenant: $this->workspace)]);
});

it('offers and starts only the sequences a member may enroll in', function (): void {
    $access = ['Edit' => SequenceAccess::Edit, 'Enroll' => SequenceAccess::Enroll, 'View' => SequenceAccess::View, 'Hidden' => SequenceAccess::None, 'Archived' => SequenceAccess::Edit];
    foreach ($access as $name => $level) {
        $sequences[$name] = ($this->publish)($this->manualSteps, ['name' => "$name sequence"]);
        $sequences[$name]->update(['access' => $level, 'archived_at' => $name === 'Archived' ? now() : null]);
    }
    $member = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    ($this->as)($member);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity']);

    expect($dialog->viewData('sequences')->pluck('name')->all())->toBe(['Edit sequence', 'Enroll sequence']);
    foreach (['View', 'Hidden'] as $name) {
        $version = $sequences[$name]->publishedVersion;
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: array_fill_keys(Opportunity::factory()->count(26)->for($this->workspace)->create()->modelKeys(), 'opportunity'))
            ->call('chooseVersion', $version->id)->assertForbidden();
        expect(fn () => resolve(StartEnrollmentBatch::class)->execute($member, $version, (string) Str::ulid(), [$this->renewal->id => 'opportunity']))->toThrow(HttpException::class);
    }
    expect(EnrollmentBatch::query()->count())->toBe(0);
});

it('keeps the people, the totals and the export of a hidden sequence from someone who still owns a run in it', function (): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    ($this->open)($runner);
    $this->sequence->update(['access' => SequenceAccess::None]);
    ($this->as)($runner);

    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertForbidden();
    livewire(ExportRuns::class, ['sequenceId' => $this->sequence->id])->assertForbidden();
});

it('changes many runs only as far as the access of a member reaches', function (SequenceAccess $access, array $offered): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $own = ($this->open)($runner);
    $other = ($this->enroll)($this->expansion);
    $this->sequence->update(['access' => $access]);
    ($this->as)($runner);
    $list = livewire(Recipients::class, ['sequenceId' => $this->sequence->id]);

    foreach (['paused', 'resumed', 'stopped'] as $command) {
        $list->{in_array($command, $offered, true) ? 'assertSeeHtml' : 'assertDontSeeHtml'}("data-ask=\"$command\"");
    }
    $edits = $access === SequenceAccess::Edit;
    $list->assertSeeHtml("data-tick=\"$own->id\"")->{$edits ? 'assertSeeHtml' : 'assertDontSeeHtml'}("data-tick=\"$other->id\"")
        ->set('chosen', [$own->id, $other->id])->call('ask', 'stopped')->assertSee($edits ? 'Stop 2 people' : 'Stop 1 person')
        ->call('ask', null)->set('everyone', true)->call('ask', 'stopped')->assertSee($edits ? 'Stop 2 people' : 'Stop 1 person')
        ->set('reason', 'Wrong list')->call('change')->assertHasNoErrors();

    expect($own->run()->sole()->state)->toBe('stopped')->and($other->run()->sole()->state)->toBe($edits ? 'stopped' : 'waiting');

    ($this->as)(($this->member)(WorkspaceRole::Viewer, 'Vera Viewer'));
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertDontSeeHtml('data-select-people');
})->with([
    'edit' => [SequenceAccess::Edit, ['paused', 'resumed', 'stopped']],
    'enroll' => [SequenceAccess::Enroll, ['paused', 'resumed', 'stopped']],
    'view' => [SequenceAccess::View, ['stopped']],
]);

it('ends a task nobody did when its run owner can no longer see the sequence', function (): void {
    $this->manualSteps[0]['policy'] = 'expire';
    ($this->publish)($this->manualSteps);
    $run = ($this->open)(($this->member)(WorkspaceRole::Member, 'Rita Runner'));
    $this->sequence->update(['access' => SequenceAccess::None]);

    $this->travelTo($run->run->steps()->where('step_id', $this->auto)->sole()->planned_at);
    ($this->due)();

    expect($run->run()->sole()->only('step_id', 'state'))->toBe(['step_id' => $this->auto, 'state' => 'waiting'])
        ->and($run->run()->sole()->events()->pluck('reason')->all())->toContain('expired')->not->toContain('blocked');
});

it('lets the person a task was given to move its day without access to the sequence', function (): void {
    $assignee = ($this->member)(WorkspaceRole::Member, 'Tess Tasker');
    $this->manualSteps[0]['assignee_id'] = $assignee->id;
    ($this->publish)($this->manualSteps);
    $run = ($this->open)($this->owner);
    $this->sequence->update(['access' => SequenceAccess::None]);

    ($this->as)($assignee);
    resolve(UpdateTask::class)->execute($assignee, Task::query()->sole(), ['custom_attributes' => ['due_date' => '2027-01-06 10:00:00']]);

    expect($run->run->steps()->where('step_id', $this->manual)->sole()->planned_at->toDateTimeString())->toBe('2027-01-06 10:00:00');
});

it('leads to the record and names no sequence in the alert about a reply once its reader can no longer open it', function (): void {
    ($this->publish)($this->manualSteps);
    $runner = ($this->member)(WorkspaceRole::Member, 'Rita Runner');
    $run = ($this->open)($runner);
    $runner->notify(new ReplyReceivedNotification($run, $this->sequence));
    ($this->as)($runner);
    $row = $runner->notifications()->sole();

    expect(json_encode($row->data))->not->toContain('Renewal follow-up')
        ->and(ReplyReceivedNotification::present($row)->getBody())->toBe('Renewal follow-up')
        ->and(ReplyReceivedNotification::present($row)->getActions())->toHaveCount(1);

    $this->sequence->update(['access' => SequenceAccess::None]);
    $row = $runner->notifications()->sole();

    expect((string) ReplyReceivedNotification::present($row)->getBody())->toBe('')
        ->and(collect(ReplyReceivedNotification::present($row)->getActions())->map->getUrl()->all())->toBe([OpportunityResource::getUrl('view', ['record' => $this->renewal], panel: 'app', tenant: $this->workspace)])
        ->and(ReplyReceivedNotification::present($row)->getTitle())->toContain('Lee Park');
});
