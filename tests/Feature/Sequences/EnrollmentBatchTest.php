<?php

declare(strict_types=1);

use App\Contracts\Entitlements;
use App\Enums\WorkspaceRole;
use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Actions\StartEnrollmentBatch;
use Relaticle\Sequences\Data\SendingAllowance;
use Relaticle\Sequences\Jobs\EnrollBatchJob;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Queries\SendingForecastQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(StartEnrollmentBatch::class, EnrollBatchJob::class, SendingForecastQuery::class);

beforeEach(sequenceAuthorityFixture());

beforeEach(function (): void {
    $this->people = fn (int $count, array $emails = []): array => People::factory()->count($count)->for($this->workspace)
        ->create($emails === [] ? [] : ['custom_attributes' => ['emails' => $emails]])->modelKeys();
    $this->tasks = [['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Write to them'], ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call them', 'gap' => 2]];
    $this->batch = fn (array $ids, ?string $id = null, ?string $startsOn = null): EnrollmentBatch => resolve(StartEnrollmentBatch::class)
        ->execute($this->owner, $this->sequence->publishedVersion, $id ?? (string) Str::ulid(), array_fill_keys($ids, 'people'), $startsOn);
    $this->work = function (EnrollmentBatch $batch, int $offset = 0): EnrollmentBatch {
        app()->call([new EnrollBatchJob($batch->workspace_id, $batch->id, $offset), 'handle']);

        return $batch->refresh();
    };
    $this->totals = fn (EnrollmentBatch $batch): array => [$batch->started, $batch->review, $batch->skipped, $batch->finished_at !== null];
});

it('starts a thousand people once and counts who needs a choice and who was skipped', function (): void {
    ($this->publish)($this->tasks);
    $already = ($this->people)(12);
    ($this->batch)($already);
    $ids = [
        ...$already,
        ...($this->people)(19, ['first@example.test', 'second@example.test']),
        ...($this->people)(3, ['shared@example.test']),
        ...$deleted = ($this->people)(4),
        ...($this->people)(962),
    ];
    People::query()->whereKey($deleted)->delete();

    $batch = ($this->batch)($ids)->refresh();

    expect($ids)->toHaveCount(1000)
        ->and(($this->totals)($batch))->toBe([963, 21, 16, true])
        ->and(Enrollment::query()->where('batch_id', $batch->id)->count())->toBe(963)
        ->and(Enrollment::query()->count())->toBe(975)
        ->and(Enrollment::query()->distinct()->count('target_id'))->toBe(975);

    DB::table('sequence_enrollment_batches')->where('id', $batch->id)->update(['finished_at' => null]);

    expect(($this->totals)(($this->work)($batch)))->toBe([963, 21, 16, true])
        ->and(Enrollment::query()->count())->toBe(975);
});

it('keeps one batch when the same request arrives twice, and starts nobody again from a second one', function (): void {
    ($this->publish)($this->tasks);
    $ids = ($this->people)(30);

    $first = ($this->batch)($ids, $request = (string) Str::ulid());
    $again = ($this->batch)($ids, $request);
    $second = ($this->batch)($ids);

    expect($again->id)->toBe($first->id)
        ->and(($this->totals)($first->refresh()))->toBe([30, 0, 0, true])
        ->and(($this->totals)($second->refresh()))->toBe([0, 0, 30, true])
        ->and(Enrollment::query()->count())->toBe(30);
});

it('finishes the group a killed worker left halfway without starting anyone twice', function (): void {
    Queue::fake();
    ($this->publish)($this->tasks);
    $batch = ($this->batch)(($this->people)(20));
    $left = 0;
    Enrollment::created(static function () use (&$left): void {
        throw_if(++$left === 8, new RuntimeException('The worker was killed'));
    });

    expect(fn () => ($this->work)($batch))->toThrow(RuntimeException::class)
        ->and(Enrollment::query()->count())->toBe(7)
        ->and(($this->totals)($batch->refresh()))->toBe([0, 0, 0, false])
        ->and(($this->totals)(($this->work)($batch)))->toBe([20, 0, 0, true])
        ->and(Enrollment::query()->distinct()->count('target_id'))->toBe(20);
});

it('goes on with the next group when one group cannot finish, and leaves its people for a choice', function (): void {
    ($this->publish)($this->tasks);
    Queue::fake();
    $batch = ($this->batch)(($this->people)(30));

    new EnrollBatchJob($batch->workspace_id, $batch->id)->failed();
    Queue::assertPushedOn('imports', EnrollBatchJob::class, static fn (EnrollBatchJob $job): bool => $job->offset === 25);

    expect(($this->totals)(($this->work)($batch, 25)))->toBe([5, 25, 0, true]);
});

it('starts nobody once the member who began it lost access', function (Closure $lose, int $after): void {
    ($this->publish)($this->tasks);
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    Queue::fake();
    $ids = ($this->people)(30);
    ($this->as)($member);
    $batch = resolve(StartEnrollmentBatch::class)->execute($member, $this->sequence->publishedVersion, (string) Str::ulid(), array_fill_keys($ids, 'people'));
    $started = 0;
    Enrollment::created(function () use (&$started, $after, $lose, $member): void {
        if (++$started === $after) {
            $lose->call($this, $member);
        }
    });
    ($this->work)($batch);
    ($this->work)($batch, 25);

    expect(($this->totals)($batch->refresh()))->toBe([$after, 30 - $after, 0, true])
        ->and(Enrollment::query()->count())->toBe($after);
})->with([
    'a member who was removed' => [fn (User $member) => $this->workspace->users()->detach($member)],
    'a member who may only view' => [fn (User $member) => $this->workspace->users()->updateExistingPivot($member, ['role' => WorkspaceRole::Viewer->value])],
    'a plan that ended' => [fn (User $member) => $this->mock(Entitlements::class)->shouldReceive('allowsSequences')->andReturnFalse()],
])->with(['between two groups' => 25, 'in the middle of a group' => 10]);

it('refuses a batch from a viewer, for more than a thousand records and while the sequence is off', function (): void {
    ($this->publish)($this->tasks);
    $viewer = ($this->member)(WorkspaceRole::Viewer, 'Vera Viewer');
    $ids = ($this->people)(2);
    $sources = array_fill_keys($ids, 'people');
    $start = fn (User $user, array $sources): EnrollmentBatch => resolve(StartEnrollmentBatch::class)->execute($user, $this->sequence->publishedVersion, (string) Str::ulid(), $sources);

    expect(fn () => $start($viewer, $sources))->toThrow(HttpException::class)
        ->and(fn () => $start($this->owner, array_fill_keys(array_map(static fn (): string => (string) Str::ulid(), range(1, 1001)), 'people')))->toThrow(ValidationException::class);
    $this->sequence->update(['enabled' => false]);
    expect(fn () => $start($this->owner, $sources))->toThrow(ValidationException::class, 'New enrollments are off')
        ->and(EnrollmentBatch::query()->count())->toBe(0);
});

it('plans the first step of everyone from the chosen day', function (): void {
    ($this->publish)($this->tasks);

    ($this->batch)(($this->people)(2), startsOn: '2027-01-09');

    expect(Enrollment::query()->with('run')->get()->map(static fn (Enrollment $row): string => $row->starts_on?->toDateString().' '.$row->run->wake_at?->toDateTimeString())->unique()->all())
        ->toBe(['2027-01-09 2027-01-11 09:00:00']);
});

it('says when the last first email leaves at one email every five minutes', function (int $people, array $steps, array $settings, ?string $startsOn, ?string $expected): void {
    ($this->publish)(array_map(static fn (array $step): array => ['id' => (string) Str::ulid(), 'subject' => 'Hello', 'body' => 'Hello', 'kind' => 'email', 'title' => 'Email', 'mode' => 'automatic', ...$step], $steps), $settings);

    expect(resolve(SendingForecastQuery::class)->lastFirstEmail($this->owner, $this->sequence->publishedVersion, $people, $startsOn)?->toDateTimeString())->toBe($expected);
})->with([
    'ninety-six in a day of eight hours' => [96, [[]], [], null, '2027-01-04 16:55:00'],
    'the next one on the next day' => [97, [[]], [], null, '2027-01-05 09:00:00'],
    'a thousand in eleven working days' => [1000, [[]], [], null, '2027-01-18 12:15:00'],
    'from the chosen day' => [2, [[]], [], '2027-01-09', '2027-01-11 09:05:00'],
    'after the wait before the first email' => [1, [['kind' => 'task', 'mode' => 'reminder', 'subject' => '', 'body' => ''], ['gap' => 2]], [], null, '2027-01-06 09:00:00'],
    'behind the follow-ups that come due meanwhile' => [200, [[], ['gap' => 1]], [], null, '2027-01-08 09:35:00'],
    'at most two hundred in twenty-four hours' => [201, [[]], ['days' => [1, 2, 3, 4, 5, 6, 7], 'starts_at' => '00:00', 'ends_at' => '23:59'], null, '2027-01-05 09:00:00'],
    'no date without an email that leaves by itself' => [40, [['mode' => 'reminder']], [], null, null],
]);

it('puts the last first email behind the emails that already wait in the mailbox', function (): void {
    ($this->ready)();
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    ($this->mailbox)($member);
    $forecast = fn (User $user): string => resolve(SendingForecastQuery::class)->lastFirstEmail($user, $this->sequence->publishedVersion, 1, null)->toDateTimeString();

    expect($forecast($this->owner))->toBe('2027-01-04 09:05:00')
        ->and($forecast($member))->toBe('2027-01-04 09:00:00');
});

it('counts with the limit the mailbox owner typed in, and gives no date when it leaves nothing for sequences', function (?int $daily, bool $closed, ?string $expected): void {
    ($this->publish)();
    $this->account->update(['daily_send_limit' => $daily]);
    $forecast = resolve(SendingForecastQuery::class);

    expect(SendingAllowance::of($this->account)->isEmpty())->toBe($closed)
        ->and($forecast->lastFirstEmail($this->owner, $this->sequence->publishedVersion, 40, null)?->toDateTimeString())->toBe($expected);
})->with([
    'no limit' => [null, false, '2027-01-04 12:15:00'],
    'fifty a day leaves thirty-seven' => [50, false, '2027-01-05 09:10:00'],
    'one a day leaves none' => [1, true, null],
]);

it('counts the emails a person sent today against the limits, as the sending pace does', function (?int $daily, int $sent, string $expected): void {
    ($this->publish)();
    $this->account->update(['daily_send_limit' => $daily]);
    Email::factory()->count($sent)->outbound()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'connected_account_id' => $this->account->id, 'creation_source' => EmailCreationSource::COMPOSE, 'sent_at' => now()->subMinutes(30)]);

    expect(resolve(SendingForecastQuery::class)->lastFirstEmail($this->owner, $this->sequence->publishedVersion, 2, null)?->toDateTimeString())->toBe($expected);
})->with([
    'twelve in the last hour fill the hour' => [null, 12, '2027-01-04 09:35:00'],
    'thirty-six of fifty a day leave one today' => [50, 36, '2027-01-05 09:00:00'],
]);
