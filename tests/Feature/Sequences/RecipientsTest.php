<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Sequences\Actions\ChangeRuns;
use Relaticle\Sequences\Actions\StartEnrollmentBatch;
use Relaticle\Sequences\Jobs\StopRunsJob;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;

mutates(ChangeRuns::class, Recipients::class, SequenceEditor::class);

beforeEach(sequenceAuthorityFixture());

beforeEach(function (): void {
    ($this->publish)([['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call them'], ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call again', 'gap' => 2]]);
    $this->started = function (int $count, ?User $by = null, string $name = 'Lee Park'): array {
        $by ??= $this->owner;
        ($this->as)($by);
        $ids = People::factory()->count($count)->for($this->workspace)->create(['name' => $name])->modelKeys();
        $batch = resolve(StartEnrollmentBatch::class)->execute($by, $this->sequence->publishedVersion, (string) Str::ulid(), array_fill_keys($ids, 'people'));
        ($this->as)($this->owner);

        return Enrollment::query()->where('batch_id', $batch->id)->orderBy('id')->pluck('id')->all();
    };
    $this->list = fn (): Testable => livewire(Recipients::class, ['sequenceId' => $this->sequence->id]);
    $this->states = fn (): array => Enrollment::query()->with('run')->orderBy('id')->get()->mapWithKeys(static fn (Enrollment $row): array => [$row->id => $row->run->state])->all();
    $this->stopped = fn (): array => array_keys(($this->states)(), 'stopped', true);
});

it('stops the selected people and leaves everyone else running', function (): void {
    [$first, $second, $third, $fourth] = ($this->started)(4);

    ($this->list)()->set('chosen', [$second, $fourth])->call('ask', 'stopped')->assertSee('Stop 2 people')
        ->call('change')->assertHasErrors('reason')
        ->set('reason', 'They signed')->call('change')->assertHasNoErrors()->assertNotified('2 people stopped')
        ->assertSet('chosen', [])->assertSet('asking', null);

    expect(($this->states)())->toBe([$first => 'waiting', $second => 'stopped', $third => 'waiting', $fourth => 'stopped'])
        ->and(DB::table('sequence_run_events')->where('reason', 'stopped')->pluck('detail')->all())->toBe(['They signed', 'They signed']);
});

it('stops everyone under the filter, also those the list does not show, and nobody outside it', function (): void {
    $inside = ($this->started)(60);
    ($this->started)(3, name: 'Dana Fox');

    ($this->list)()->set('search', 'Lee Park')->set('everyone', true)->assertCount('chosen', 0)
        ->call('ask', 'stopped')->assertSee('Stop 60 people')->set('reason', 'Wrong list')->call('change')->assertNotified('60 people stopped');

    expect(($this->stopped)())->toBe($inside);
});

it('drops the selection when the filter changes, so nobody out of sight is changed', function (): void {
    $ids = ($this->started)(3);

    ($this->list)()->set('chosen', $ids)->set('search', 'Lee')->assertSet('chosen', [])
        ->set('everyone', true)->set('search', 'Park')->assertSet('everyone', false)
        ->set('everyone', true)->call('ask', 'stopped')
        ->update(calls: [['method' => 'change', 'params' => [], 'path' => '']], updates: ['search' => 'Lee', 'reason' => 'Wrong list']);

    expect(($this->stopped)())->toBe([]);
});

it('goes on in the background past one group', function (): void {
    ($this->started)(30);
    Bus::fake();
    ($this->list)()->set('everyone', true)->call('ask', 'stopped')->set('reason', 'Wrong list')->call('change')->assertSee('Stopping 30 people');

    Bus::assertBatched(static fn ($batch): bool => $batch->jobs->map(static fn ($job): int => count($job->ids))->all() === [25, 5] && $batch->queue() === 'imports');
    foreach (Bus::batched(static fn (): bool => true)->first()->jobs as $job) {
        app()->call([$job, 'handle']);
    }

    expect(($this->stopped)())->toHaveCount(30);
});

it('changes nobody in the background once the member lost access', function (): void {
    ($this->started)(30);
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    Bus::fake();
    ($this->as)($member);
    ($this->list)()->set('everyone', true)->call('ask', 'stopped')->set('reason', 'Wrong list')->call('change');
    $this->workspace->users()->detach($member);

    foreach (Bus::batched(static fn (): bool => true)->first()->jobs as $job) {
        app()->call([$job, 'handle']);
    }

    expect(($this->stopped)())->toBe([]);
});

it('pauses the selected people and continues them on the chosen day, except someone with an open question', function (): void {
    [$first, $second, $asks, $runs] = ($this->started)(4);
    $list = ($this->list)()->set('chosen', [$first, $second, $asks])->call('ask', 'paused')->set('reason', 'Holidays')->call('change')->assertNotified('3 people paused');
    Enrollment::query()->findOrFail($asks)->run->forceFill(['expected_event' => 'match:'.Str::ulid()])->save();

    expect(($this->states)())->toBe([$first => 'paused', $second => 'paused', $asks => 'paused', $runs => 'waiting']);

    $list->set('everyone', true)->call('ask', 'resumed')->assertSet('resumesOn', '2027-01-04')->assertSee(['Resume 2 people', '2 others stay as they are'])
        ->set('resumesOn', '')->call('change')->assertHasErrors('day')
        ->set('resumesOn', '2027-01-09')->call('change')->assertHasNoErrors()->assertNotified('2 people resumed');

    expect(($this->states)())->toBe([$first => 'waiting', $second => 'waiting', $asks => 'paused', $runs => 'waiting'])
        ->and(Enrollment::query()->findOrFail($first)->run->wake_at->toDateTimeString())->toBe('2027-01-11 09:00:00');
});

it('says who stayed as they were when someone moved on or ended meanwhile', function (): void {
    [$first, $second] = ($this->started)(2);
    $list = ($this->list)()->set('chosen', [$first, $second])->call('ask', 'stopped')->assertSee('Stop 2 people')->set('reason', 'Wrong list');
    ($this->list)()->set('chosen', [$first])->call('ask', 'stopped')->set('reason', 'They signed')->call('change');

    $list->call('change')->assertNotified('1 person stopped');

    expect(($this->stopped)())->toBe([$first, $second])
        ->and(DB::table('sequence_run_events')->where('reason', 'stopped')->orderBy('id')->pluck('detail')->all())->toBe(['They signed', 'Wrong list']);
});

it('lets a viewer select and change nobody', function (): void {
    $ids = ($this->started)(2);
    ($this->as)(($this->member)(WorkspaceRole::Viewer, 'Vera Viewer'));

    ($this->list)()->assertDontSeeHtml('data-select-people')
        ->set('chosen', $ids)->call('ask', 'stopped')->assertDontSeeHtml('data-apply-change')->set('reason', 'Wrong list')->call('change');

    expect(($this->stopped)())->toBe([]);
});

it('changes nobody of another sequence', function (): void {
    $elsewhere = ($this->started)(2);
    ($this->publish)();

    ($this->list)()->set('chosen', $elsewhere)->call('ask', 'stopped')->assertSee('Everyone you selected has already ended.')
        ->set('reason', 'Wrong list')->call('change');

    expect(($this->stopped)())->toBe([]);
});

it('turns the sequence off and stops the people in it only when asked', function (bool $stop): void {
    ($this->started)(2);

    ($this->editor)()->assertSeeHtml('data-confirm-turn-off')->call('toggleEnabled', $stop)->assertHasNoErrors()->assertDontSeeHtml('data-confirm-turn-off');

    expect($this->sequence->refresh()->enabled)->toBeFalse()->and(($this->stopped)())->toHaveCount($stop ? 2 : 0);
})->with(['with stopping' => true, 'without stopping' => false]);

it('stops nobody when the sequence is turned on', function (): void {
    ($this->started)(2);
    ($this->editor)()->call('toggleEnabled');
    Bus::fake();

    ($this->editor)()->assertDontSeeHtml('data-confirm-turn-off')->call('toggleEnabled', true)->assertHasNoErrors();

    expect($this->sequence->refresh()->enabled)->toBeTrue();
    Bus::assertNotDispatched(StopRunsJob::class);
});
