<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\Opportunity;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

mutates(SequenceReportQuery::class, EnrollmentPreviewQuery::class, SequencesQuery::class, Recipients::class, SuppressAddress::class);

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
            foreach (['sent', 'contacted', 'opted_out'] as $reason) {
                $events[] = ['id' => (string) Str::ulid(), 'workspace_id' => $this->workspace->id, 'run_id' => $row->run_id, 'step_id' => $this->first,
                    'event_key' => "history:$reason", 'source' => 'web', 'reason' => $reason, 'occurred_at' => now()];
            }
            DB::table('sequence_runs')->where('id', $row->run_id)->update(['state' => ['waiting', 'open', 'paused', 'failed', 'stopped', 'finished', 'contacted'][$index % 7], 'expected_event' => null]);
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
        ->and($few['report'])->toBeLessThanOrEqual(13);
});

it('takes the same number of queries for a report of one step as for twelve', function (): void {
    $measure = function (int $steps): int {
        ($this->publish)(array_map(static fn (int $index): array => ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => "Email $index", 'gap' => $index === 1 ? 0 : 2], range(1, $steps)));
        [$row] = ($this->enroll)(($this->record)("Renewal over $steps", "person$steps@example.test"));
        foreach ($this->sequence->publishedVersion->definition->steps as $step) {
            foreach (['opened', 'sent'] as $reason) {
                $row->run->events()->create(['workspace_id' => $this->workspace->id, 'step_id' => $step->id, 'event_key' => "history:$reason:$step->id", 'source' => 'system', 'reason' => $reason, 'occurred_at' => now()]);
            }
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $report = ($this->report)();
        DB::disableQueryLog();
        expect(array_column($report['steps'], 'emails_sent'))->toBe(array_fill(0, $steps, 1));

        return count(DB::getQueryLog());
    };

    expect($measure(12))->toBe($measure(1));
});

it('previews twenty-five records and lists their queued emails in as many queries as two', function (): void {
    ($this->publish)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer', 'subject' => 'About {{opportunity.name}}', 'body' => '<p>For {{company.name}}, {{recipient.first_name}} and {{opportunity.amount|our offer}}</p>'],
    ]);
    $account = ConnectedAccount::factory()->for($this->owner)->for($this->workspace)->create();
    $records = array_map(function (int $index): Opportunity {
        $record = ($this->record)("Renewal $index", "person$index@example.com");
        $record->update(['company_id' => Company::factory()->for($this->workspace)->create()->id]);

        return $record;
    }, range(1, 27));
    $count = function (Closure $work): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $preview = fn (array $records): array => resolve(EnrollmentPreviewQuery::class)->previewMany($this->owner, $this->sequence->publishedVersion, collect($records)->mapWithKeys(fn (Opportunity $record): array => [
        $record->id => new EnrollmentInput(CrmEntity::Opportunity, $record->id, "opportunity:$record->id", $record->contact_id, $this->addresses[$record->id], $this->owner->id),
    ])->all());
    $rows = fn (array $records): array => array_map(fn (Opportunity $record): array => ['sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $record->id,
        'recipient_id' => $record->contact_id, 'address' => $this->addresses[$record->id], 'owner_id' => $this->owner->id], $records);
    $read = fn (array $records): array => resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::PREVIEW, ['records' => $rows($records)])['data'];
    $list = fn (): array => resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::RUNS, ['sequence_id' => $this->sequence->id, 'per_page' => 25])['data'];
    $enroll = function (array $records) use ($account): void {
        foreach (($this->enroll)(...$records) as $row) {
            DB::table('sequence_runs')->where('id', $row->run_id)->update(['expected_event' => 'wait:outbox']);
            SequenceMessage::query()->create(['workspace_id' => $this->workspace->id, 'run_id' => $row->run_id, 'step_id' => $this->first, 'revision' => 'seen', 'state' => SequenceMessage::QUEUED,
                'email_id' => Email::factory()->for($this->workspace)->for($this->owner)->create(['connected_account_id' => $account->id])->id]);
        }
    };

    $shown = $preview(array_slice($records, 2));
    expect($shown)->toHaveCount(25)
        ->and($shown[$records[2]->id]->rendered[$this->first]->subject)->toBe('About Renewal 3')
        ->and($count(fn (): array => $preview(array_slice($records, 2))))->toBe($count(fn (): array => $preview(array_slice($records, 0, 2))))
        ->and($read(array_slice($records, 2))[24]['messages'][$this->first]['subject'])->toBe('About Renewal 27')
        ->and($count(fn (): array => $read(array_slice($records, 2))))->toBe($count(fn (): array => $read(array_slice($records, 0, 2))));

    $enroll(array_slice($records, 0, 2));
    $two = $count($list);
    $enroll(array_slice($records, 2));

    expect($list())->toHaveCount(25)->each(fn ($run) => $run->delivery->sender->toBe($account->email_address))
        ->and($count($list))->toBe($two);
});

it('searches recipients without joining every run', function (): void {
    ($this->publish)();
    ($this->enroll)(($this->record)('Renewal 1'));
    DB::enableQueryLog();

    ($this->list)()->set('search', 'Renewal')->assertSee('Renewal 1');

    $searches = collect(DB::getQueryLog())->pluck('query')->filter(static fn (string $sql): bool => str_contains($sql, 'ilike') && str_contains($sql, 'sequence_enrollments'));
    expect($searches)->not->toBeEmpty()
        ->and($searches->filter(static fn (string $sql): bool => (bool) preg_match('/exists \(select \* from "sequence_runs"/', $sql))->all())->toBe([]);
});
