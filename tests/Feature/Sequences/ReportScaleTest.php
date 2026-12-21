<?php

declare(strict_types=1);

use App\Models\Opportunity;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

mutates(SequenceReportQuery::class, SequencesQuery::class, Recipients::class, SuppressAddress::class);

beforeEach(sequenceReportFixture());

it('takes the same number of queries for five runs as for two hundred', function (): void {
    ($this->publish)();
    $count = function (Closure $work): int {
        $queries = 0;
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });
        $start = $queries;
        $work();

        return $queries - $start;
    };
    $grow = function (int $to): void {
        $have = Enrollment::query()->count();
        $rows = ($this->enroll)(...array_map(fn (int $index): Opportunity => ($this->record)("Renewal $index"), range($have + 1, $to)));
        $events = [];
        foreach ($rows as $index => $row) {
            foreach (['sent', 'no_answer', 'opted_out'] as $reason) {
                $events[] = ['id' => (string) Str::ulid(), 'workspace_id' => $this->workspace->id, 'run_id' => $row->run_id, 'step_id' => $this->first,
                    'event_key' => "history:$reason", 'source' => 'web', 'reason' => $reason, 'occurred_at' => now()];
            }
            DB::table('sequence_runs')->where('id', $row->run_id)->update(['state' => ['waiting', 'open', 'paused', 'failed', 'stopped', 'finished', 'reached'][$index % 7], 'expected_event' => null]);
        }
        DB::table('sequence_run_events')->insert($events);
    };
    $measure = fn (): array => [
        'report' => $count(fn () => ($this->report)()),
        'filtered' => $count(fn () => ($this->report)(['status' => 'finished', 'outcome' => 'opt_outs', 'owner' => $this->owner->id])),
        'list' => $count(fn () => ($this->list)()),
        'runs' => $count(fn () => resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::RUNS, ['sequence_id' => $this->sequence->id, 'per_page' => 25])),
    ];

    $grow(5);
    $few = $measure();
    $grow(200);
    $many = $measure();

    expect(($this->report)()['runs'])->toBe(200)
        ->and($many)->toBe($few)
        ->and($few['report'])->toBeLessThanOrEqual(8);
});
