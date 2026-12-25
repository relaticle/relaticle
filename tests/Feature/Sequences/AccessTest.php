<?php

declare(strict_types=1);

use App\Actions\Task\CompleteTask;
use App\Enums\WorkspaceRole;
use App\Models\Task;
use App\Models\User;
use Relaticle\Sequences\Actions\PauseRun;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\StopRun;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMember;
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
