<?php

declare(strict_types=1);

use App\Models\People;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailPriority;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\SendingAllowance;
use Relaticle\Sequences\Jobs\RunDueStepJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\SendingSlotQuery;

mutates(SendingSlotQuery::class, SendingAllowance::class);

beforeEach(sequenceDeliveryFixture());

beforeEach(function (): void {
    $this->live = function (?array $steps = null): void {
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => $steps ?? ($this->steps)()], 0);
        resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
        $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
        $editor = ($this->editor)();
        $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
        ($this->editor)()->call('consent', $this->account->id)->assertHasNoErrors();
    };
    $this->dialog = function (int $count, string $name = 'person'): Testable {
        $people = collect(range(1, $count))->mapWithKeys(fn (int $number): array => [People::factory()->for($this->workspace)->create([
            'name' => ucfirst($name)." $number", 'custom_attributes' => ['emails' => ["$name$number@northwind.test"]],
        ])->id => 'people']);

        return livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $people->all());
    };
    $this->enroll = function (int $count, string $name = 'person'): Collection {
        ($this->dialog)($count, $name)->call('start')->assertHasNoErrors();

        return Enrollment::query()->where('address', 'like', "$name%")->orderBy('run_id')->get();
    };
    $this->mails = fn (int $count, EmailCreationSource $source, EmailStatus $status, ?string $sentAt = null): Collection => Email::factory()->count($count)->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'connected_account_id' => $this->account->id,
        'direction' => EmailDirection::OUTBOUND, 'priority' => EmailPriority::BULK, 'creation_source' => $source, 'status' => $status,
        'provider_message_id' => null, 'scheduled_for' => null, 'sent_at' => $sentAt,
    ]);
    $this->minutes = function (int $minutes): void {
        foreach (range(1, $minutes) as $ignored) {
            $this->travel(1)->minutes();
            ($this->covered)();
            ($this->due)();
            ($this->outbox)();
        }
    };
    $this->queued = fn (): array => DB::table('emails')->where('creation_source', EmailCreationSource::SEQUENCE->value)->where('status', EmailStatus::QUEUED->value)
        ->get()->map(fn (object $email): string => substr($email->scheduled_for ?? $email->created_at, 11, 5))->sort()->values()->all();
    $this->sent = fn (): array => DB::table('emails')->where('creation_source', EmailCreationSource::SEQUENCE->value)->where('status', EmailStatus::SENT->value)
        ->orderBy('sent_at')->pluck('sent_at')->map(fn (string $at): string => substr($at, 11, 5))->all();
    $this->waiting = fn (): Collection => DB::table('sequence_runs')->where('expected_event', 'wait:pace')->orderBy('id')->pluck('id');
    $this->every5 = fn (string $from, int $count): array => array_map(
        fn (int $step): string => now()->setTimeFromTimeString($from)->addMinutes($step * 5)->format('H:i'), range(0, $count - 1));
});

it('sends due emails 5 minutes apart and lets those past the next hour wait for their turn', function (): void {
    ($this->live)();
    ($this->enroll)(14);
    ($this->due)();

    expect(($this->queued)())->toBe(($this->every5)('09:00', 13))
        ->and(($this->waiting)())->toHaveCount(1);
    ($this->recipients)(Enrollment::query()->where('run_id', ($this->waiting)()->sole())->sole())
        ->assertSee(__('sequences::authority.wait_pace'))->assertDontSee('sequences::');

    ($this->outbox)();
    ($this->minutes)(66);

    expect(($this->sent)())->toBe([...($this->every5)('09:00', 12), ...($this->every5)('10:01', 2)])
        ->and(collect($this->requests)->pluck('to.0.email')->unique())->toHaveCount(14);
});

it('sends a personal email at once between the emails of a sequence', function (): void {
    ($this->live)();
    ($this->enroll)(14);
    ($this->due)();
    ($this->outbox)();
    ($this->minutes)(2);
    [$personal] = ($this->mails)(1, EmailCreationSource::COMPOSE, EmailStatus::QUEUED);

    ($this->minutes)(8);

    expect($personal->refresh()->sent_at->format('H:i'))->toBe('09:03')
        ->and(($this->sent)())->toBe(['09:00', '09:05', '09:10']);
});

it('gives a follow-up the next free slot before a first email that already waits', function (): void {
    ($this->live)([
        ['id' => $this->email, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => '<p>Hello.</p>', 'gap' => 0],
        ['id' => $this->call, 'kind' => 'email', 'title' => 'Ask again', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => '<p>Any news?</p>', 'gap' => 1],
    ]);
    $followUp = ($this->enroll)(1, 'earlier')->sole();
    ($this->due)();
    ($this->outbox)();

    $this->travelTo('2027-01-04 16:50:00');
    ($this->covered)();
    ($this->enroll)(16, 'later');
    ($this->due)();
    ($this->minutes)(6);
    $this->travelTo('2027-01-05 08:55:00');
    ($this->covered)();
    ($this->due)();
    expect(($this->queued)())->toBe(($this->every5)('09:00', 12))
        ->and($waiting = ($this->waiting)())->toHaveCount(2);

    $this->travelTo('2027-01-05 09:00:00');
    ($this->covered)();
    foreach ($waiting as $runId) {
        dispatch_sync(new RunDueStepJob($this->workspace->id, $runId, $this->email));
    }
    expect(($this->waiting)()->all())->toBe($waiting->all());
    ($this->due)();

    $mail = DB::table('sequence_messages')->where('run_id', $followUp->run_id)->where('step_id', $this->call)->value('email_id');
    expect(DB::table('emails')->where('id', $mail)->value('scheduled_for'))->toBe('2027-01-05 10:00:00')
        ->and(($this->waiting)()->all())->toBe($waiting->all());
});

it('keeps the pace after the outbox stood still', function (): void {
    ($this->live)();
    ($this->enroll)(6);
    ($this->due)();

    $this->travelTo('2027-01-04 09:39:00');
    ($this->minutes)(26);

    expect(($this->sent)())->toBe(($this->every5)('09:40', 6));
});

it('takes the mailbox lock before it reads the slots, so two workers never share one', function (): void {
    ($this->live)();
    ($this->enroll)(1);
    $log = [];
    DB::listen(function (QueryExecuted $query) use (&$log): void {
        $log[] = $query->sql.' '.implode(' ', array_filter($query->bindings, is_scalar(...)));
    });
    $first = static function (string ...$needles) use (&$log): int {
        $found = array_key_first(array_filter($log, static fn (string $sql): bool => array_all($needles, static fn (string $needle): bool => str_contains($sql, $needle))));
        expect($found)->not->toBeNull();

        return $found;
    };

    ($this->due)();
    expect($first('pg_advisory_xact_lock', "outreach:mailbox:{$this->account->id}"))->toBeLessThan($first('select', '"scheduled_for"', 'from "emails"'))
        ->and($first('select', '"scheduled_for"', 'from "emails"'))->toBeLessThan($first('insert into "emails"'));

    $log = [];
    ($this->outbox)();
    expect($first('pg_advisory_xact_lock', "outreach:mailbox:{$this->account->id}"))->toBeLessThan($first('update "sequence_messages"', 'sending'))
        ->and($this->requests)->toHaveCount(1);
});

it('leaves room for personal mail under a daily limit the owner typed in', function (int $sequence, int $personal, bool $sends): void {
    $this->account->update(['daily_send_limit' => 50]);
    ($this->live)();
    ($this->mails)($sequence, EmailCreationSource::SEQUENCE, EmailStatus::SENT, '2027-01-03 12:00:00');
    ($this->mails)($personal, EmailCreationSource::COMPOSE, EmailStatus::SENT, '2027-01-03 13:00:00');
    $run = ($this->enroll)(1)->sole()->run_id;
    ($this->due)();

    expect(($this->queued)())->toBe($sends ? ['09:00'] : [])
        ->and(DB::table('sequence_runs')->where('id', $run)->value('expected_event'))->toBe($sends ? 'wait:outbox' : 'wait:pace');

    [$mine] = ($this->mails)(1, EmailCreationSource::COMPOSE, EmailStatus::QUEUED);
    ($this->outbox)();
    expect($mine->refresh()->status)->toBe(EmailStatus::SENT);
})->with([
    '37 sequence emails fill the share' => [37, 0, false],
    '36 leave one' => [36, 0, true],
    'personal mail counts for a sequence' => [30, 7, false],
]);

it('looks again an hour before the next slot instead of every minute', function (): void {
    $this->account->update(['daily_send_limit' => 2]);
    ($this->live)();
    ($this->mails)(1, EmailCreationSource::SEQUENCE, EmailStatus::SENT, '2027-01-03 12:00:00');
    $run = ($this->enroll)(1)->sole()->run_id;
    ($this->due)();

    expect(DB::table('sequence_runs')->where('id', $run)->value('wake_at'))->toBe('2027-01-04 11:00:00');
    $this->travelTo('2027-01-04 11:00:00');
    ($this->covered)();
    ($this->due)();
    expect(($this->queued)())->toBe(['12:00']);
});

it('wakes waiting runs one after another, and a follow-up before every first email', function (): void {
    ($this->live)([
        ['id' => $this->email, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => '<p>Hello.</p>', 'gap' => 0],
        ['id' => $this->call, 'kind' => 'email', 'title' => 'Ask again', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => '<p>Any news?</p>', 'gap' => 1],
    ]);
    $followUp = ($this->enroll)(1, 'earlier')->sole();
    ($this->due)();
    ($this->outbox)();
    ($this->enroll)(23, 'later');
    ($this->due)();
    $wakes = fn (): array => DB::table('sequence_runs')->where('expected_event', 'wait:pace')->orderBy('id')->pluck('wake_at')->map(fn (string $at): string => substr($at, 11, 5))->all();

    expect(($this->queued)())->toBe(($this->every5)('09:05', 12))
        ->and($wakes())->toBe([...($this->every5)('09:05', 6), ...array_fill(0, 5, '09:35')]);

    $this->travelTo('2027-01-05 09:00:00');
    ($this->covered)();
    DB::table('sequence_runs')->where('id', $followUp->run_id)->update(['expected_event' => 'wait:pace', 'wake_at' => now()->addMinutes(10)]);
    $first = DB::table('sequence_runs')->where('expected_event', 'wait:pace')->whereNot('id', $followUp->run_id)->orderBy('id')->value('id');
    DB::table('emails')->where('status', EmailStatus::QUEUED->value)->update(['status' => EmailStatus::CANCELLED->value]);
    dispatch_sync(new RunDueStepJob($this->workspace->id, $first, $this->email));

    expect(($this->queued)())->toBe([])
        ->and(DB::table('sequence_runs')->where('id', $first)->value('wake_at'))->toBe('2027-01-05 09:06:00');
});

it('waits for the hour to clear when a person sent mail on the default limit', function (): void {
    ($this->live)();
    ($this->mails)(12, EmailCreationSource::COMPOSE, EmailStatus::SENT, '2027-01-04 08:30:00');
    ($this->enroll)(2);
    ($this->due)();

    expect(($this->queued)())->toBe(['09:30', '09:35']);
});

it('sends nothing from a mailbox whose typed limit leaves sequences no share, and says why', function (array $limit): void {
    ($this->live)();
    $enrollment = ($this->enroll)(1)->sole();
    $this->account->update($limit);
    ($this->due)();

    $run = ($this->run)($enrollment);
    expect($run['automation'])->toBe('limit')->and(($this->queued)())->toBe([]);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.limit'))->assertDontSee('sequences::')->assertDontSeeHtml('data-open-settings');

    $refused = ($this->dialog)(1, 'second');
    expect(array_first($refused->viewData('previews'))->reasons)->toBe([__('sequences::authority.limit')]);
    $refused->call('start');
    expect(Enrollment::query()->count())->toBe(1);

    $this->account->update(array_map(fn (): int => 2, $limit));
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    ($this->enroll)(2, 'third');
    ($this->due)();
    expect(($this->queued)())->toBe(array_key_first($limit) === 'daily_send_limit' ? ['09:00'] : ['09:00', '10:00']);
})->with([[['hourly_send_limit' => 1]], [['daily_send_limit' => 1]]]);

it('keeps an approved draft approved while it waits for its turn', function (): void {
    $this->account->update(['daily_send_limit' => 2]);
    ($this->live)(($this->steps)('draft'));
    ($this->mails)(1, EmailCreationSource::SEQUENCE, EmailStatus::SENT, '2027-01-03 12:00:00');
    $enrollment = ($this->enroll)(1)->sole();
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    expect(($this->run)($enrollment)['wait'])->toBe('pace');
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.wait_pace'))->assertSee('Hello, the offer is attached.')
        ->assertDontSee(__('sequences::delivery.state_review'));

    $this->travelTo('2027-01-04 12:00:00');
    ($this->covered)();
    ($this->due)();
    ($this->outbox)();

    expect(($this->sent)())->toBe(['12:00', '12:00']);
});
