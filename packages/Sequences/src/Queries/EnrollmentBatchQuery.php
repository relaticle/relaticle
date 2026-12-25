<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Models\Sequence;

final readonly class EnrollmentBatchQuery
{
    /** @var list<string> the answers that leave a record out: it is in the sequence already, or there is nothing to follow */
    private const array SKIPPED = ['skip', 'existing'];

    public function find(User $user, string $id): EnrollmentBatch
    {
        return $this->own($user)->findOrFail($id);
    }

    /**
     * @param  list<string>|null  $ids
     * @return array<string, string> the answer each record got so far, by its id
     */
    public function answers(EnrollmentBatch $batch, ?array $ids = null): array
    {
        return DB::table('sequence_enrollment_requests')
            ->where('workspace_id', $batch->workspace_id)->where('actor_id', $batch->user_id)
            ->whereIn('request_id', array_map($batch->requestId(...), $ids ?? array_keys($batch->input->sources)))
            ->pluck('disposition', 'request_id')
            ->mapWithKeys(static fn (string $answer, string $request): array => [Str::afterLast($request, ':') => $answer])->all();
    }

    /** @return array{started: int, review: int, skipped: int} */
    public function totals(EnrollmentBatch $batch, bool $finished): array
    {
        $answers = array_count_values($this->answers($batch));
        $started = $answers['started'] ?? 0;
        $skipped = array_sum(array_intersect_key($answers, array_flip(self::SKIPPED)));

        // At the end a record without an answer counts as open too: it did not start, so a person has to look at it.
        return ['started' => $started, 'skipped' => $skipped, 'review' => ($finished ? $batch->total : array_sum($answers)) - $started - $skipped];
    }

    /** @return list<string> the records that wait for a choice and are not in the sequence since */
    public function undecided(EnrollmentBatch $batch): array
    {
        $answers = $this->answers($batch);
        $open = array_filter(array_keys($batch->input->sources), static fn (string $id): bool => ! in_array($answers[$id] ?? 'review', ['started', ...self::SKIPPED], true));
        $settled = Enrollment::query()->where('sequence_id', $batch->sequence_id)->whereIn('source_id', $open)
            ->where('created_at', '>=', $batch->created_at)->pluck('source_id')->all();

        return array_values(array_diff($open, $settled));
    }

    /** @return array<string, string> the answer of each record that was left out, by its id */
    public function skipped(EnrollmentBatch $batch): array
    {
        return array_intersect($this->answers($batch), self::SKIPPED);
    }

    /** @return array{total: int, people: bool, started: int, review: int, skipped: int, done: int, finished: bool} what became of everyone so far, with the choices made since */
    public function progress(EnrollmentBatch $batch): array
    {
        $finished = $batch->finished_at !== null;
        $review = $finished ? count($this->undecided($batch)) : $batch->review;

        return [
            'total' => $batch->total,
            'people' => $batch->input->onlyPeople(),
            'started' => $finished ? $batch->total - $batch->skipped - $review : $batch->started,
            'review' => $review,
            'skipped' => $batch->skipped,
            'done' => $finished ? $batch->total : $batch->started + $batch->review + $batch->skipped,
            'finished' => $finished,
        ];
    }

    /** The newest batch this member still has to look at: it runs, or somebody in it waits for a choice. */
    public function open(User $user, string $sequenceId): ?EnrollmentBatch
    {
        return $this->own($user)->where('sequence_id', $sequenceId)->where('created_at', '>', now()->subDays(EnrollmentBatch::REVIEW_DAYS))
            ->where(static fn (Builder $open): Builder => $open->whereNull('finished_at')->orWhere('review', '>', 0))->orderByDesc('id')->get()
            ->first(fn (EnrollmentBatch $batch): bool => $batch->finished_at === null || $this->undecided($batch) !== []);
    }

    /** @return Builder<EnrollmentBatch> */
    private function own(User $user): Builder
    {
        abort_unless($user->can('viewAny', Sequence::class), 403);

        return EnrollmentBatch::query()->where('workspace_id', $user->currentWorkspace->id)->where('user_id', $user->id);
    }
}
