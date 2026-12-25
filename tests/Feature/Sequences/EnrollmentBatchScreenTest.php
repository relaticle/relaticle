<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\People;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Sequences\Jobs\EnrollBatchJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Queries\EnrollmentBatchQuery;

mutates(EnrollRecords::class, EnrollmentBatchQuery::class);

beforeEach(sequenceAuthorityFixture());

beforeEach(function (): void {
    $this->write = fn (string $mode = 'reminder'): array => [['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Write to them', 'mode' => $mode, 'subject' => 'Hello', 'body' => 'Hello']];
    $this->people = fn (int $count, array $emails = [], array $state = []): array => array_fill_keys(People::factory()->count($count)->for($this->workspace)
        ->create([...$state, ...$emails === [] ? [] : ['custom_attributes' => ['emails' => $emails]]])->modelKeys(), 'people');
    $this->screen = fn (array $sources): Testable => livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $sources);
});

it('starts more people than fit in the preview from one screen and shows what became of them', function (): void {
    ($this->publish)(($this->write)());
    $sources = [...($this->people)(24), ...($this->people)(3, ['first@example.test', 'second@example.test'])];

    ($this->screen)($sources)->assertSee(['Enroll 27 people', 'People who are ready start in the background. The others wait for your choice.'])->assertDontSeeHtml('data-plan')
        ->call('start')->assertHasNoErrors()->assertDispatched('sequence-batch-started')
        ->assertSee(['Finished', '24 started', '3 need a choice', '0 skipped', 'Review 3']);

    expect(Enrollment::query()->count())->toBe(24);
});

it('follows the batch while it runs and starts nobody twice when the button is pressed again', function (): void {
    ($this->publish)(($this->write)());
    Queue::fake();
    $screen = ($this->screen)(($this->people)(30))->call('start')->assertSee(['Starting', '0 started', 'You can close this window.'])->call('start');
    Queue::assertPushed(EnrollBatchJob::class, 1);
    $batch = EnrollmentBatch::query()->sole();
    app()->call([new EnrollBatchJob($batch->workspace_id, $batch->id), 'handle']);

    $screen->call('$refresh')->assertSee(['Starting', '25 started'])->assertSeeHtml('aria-valuenow="25"');
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertSeeHtml('data-batch-strip')->assertSee('25 of 30 done');
});

it('opens those who need a choice in the review with the chosen day, and forgets the ones that were settled', function (): void {
    ($this->publish)(($this->write)());
    $open = array_fill_keys(Company::factory()->count(3)->for($this->workspace)->has(People::factory()->count(2)->for($this->workspace), 'people')->create()->modelKeys(), 'company');
    $screen = ($this->screen)([...($this->people)(24), ...$open])->set('startsOn', '2027-01-11')->call('start');
    $batch = EnrollmentBatch::query()->sole();
    [$first] = array_keys($open);

    $screen->call('review')->assertSet('batchId', null)->assertSet('sources', $open)->assertSet('startsOn', '2027-01-11')
        ->call('recipient', $first, People::query()->where('company_id', $first)->value('id'))->call('start')->assertSet("results.$first.disposition", 'started');

    expect(Enrollment::query()->where('target_id', $first)->sole()->run->wake_at->toDateString())->toBe('2027-01-11');
    livewire(EnrollRecords::class)->dispatch('open-batch', id: $batch->id)->assertSee(['25 started', '2 need a choice', 'Review 2']);
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertSee('2 need a choice');

    $this->travel(1)->hours();
    ($this->screen)(($this->people)(26))->call('start')->assertSee('26 started');
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertSee('2 need a choice');
});

it('names who was skipped and why', function (): void {
    ($this->publish)(($this->write)());
    $already = ($this->people)(26, state: ['name' => 'Lee Park']);
    ($this->screen)($already)->call('start');

    ($this->screen)([...$already, ...($this->people)(1)])->call('start')->assertSee(['1 started', '26 skipped', 'See why 26 were skipped'])->assertDontSee('Lee Park')
        ->set('explained', true)->assertSee(['Lee Park', 'Already in this sequence', 'Hide the skipped ones']);
});

it('says when the last first email leaves, or why no day can be given', function (?int $daily, string $text): void {
    ($this->publish)(($this->write)('automatic'));
    ($this->activate)();
    ($this->consent)($this->account);
    $this->account->update(['daily_send_limit' => $daily]);

    ($this->screen)(($this->people)(100, ['one@example.test']))->assertSee(['olivia-owner@acme.test', $text]);
})->with([
    'the default pace' => [null, 'The last first email leaves on Tue, Jan 5, 2027.'],
    'a limit of one' => [1, 'The sending limit you set on this mailbox leaves no email for sequences.'],
]);

it('says before the start what keeps everyone out', function (): void {
    ($this->publish)(($this->write)());
    $this->sequence->update(['enabled' => false]);

    ($this->screen)(($this->people)(26))->assertSee('New enrollments are off')->call('start')->assertHasErrors();

    expect(EnrollmentBatch::query()->count())->toBe(0);
});

it('calls a mixed selection records and keeps a batch to the member who began it', function (): void {
    ($this->publish)(($this->write)());
    $companies = array_fill_keys(Company::factory()->count(2)->for($this->workspace)->create()->modelKeys(), 'company');
    ($this->screen)([...($this->people)(25), ...$companies])->assertSee('Enroll 27 records')->call('start');
    $batch = EnrollmentBatch::query()->sole();
    ($this->as)(($this->member)(WorkspaceRole::Member, 'Tom Teammate'));

    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertDontSeeHtml('data-batch-strip');
    livewire(EnrollRecords::class)->dispatch('open-batch', id: $batch->id)->assertNotFound();
});
