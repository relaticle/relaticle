<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Support\Database\AdvisoryLock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\SendingAllowance;
use Relaticle\Sequences\Delivery\SequenceMail;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class SendingSlotQuery
{
    public const string WAIT = 'pace';

    /** Only mail that leaves this soon goes to the outbox. */
    public const int QUEUE_MINUTES = 60;

    private const int SPREAD_MINUTES = 30;

    // The outbox is emptied once a minute, so mail leaves a little after its slot.
    private const int DRIFT_MINUTES = 2;

    public function __construct(private AdvisoryLock $lock, private StepSchedule $schedule) {}

    // The mailbox stays locked until the transaction of the caller ends, so its slot is stored before another worker looks for one.
    public function next(ConnectedAccount $mailbox, Definition $definition, CarbonImmutable $from, ?string $exceptEmailId = null): CarbonImmutable
    {
        return $this->locked($mailbox->id, function () use ($mailbox, $definition, $from, $exceptEmailId): CarbonImmutable {
            [$sequence, $other] = $this->taken($mailbox->id, $exceptEmailId);
            $allowance = SendingAllowance::of($mailbox);
            $slot = $this->schedule->window($from, $definition);
            while (($free = $this->free($slot->getTimestamp(), $sequence, $other, $allowance)) > $slot->getTimestamp()) {
                $slot = $this->schedule->window($slot->setTimestamp($free), $definition);
            }

            return $slot;
        });
    }

    // Follow-ups take a slot before first emails, so a first email steps back while a follow-up of its mailbox is due or about to be.
    public function stepsBack(Enrollment $enrollment, ConnectedAccount $mailbox): bool
    {
        return ! $this->followsUp($enrollment) && $this->followUps($this->waiting($mailbox))
            ->where(static fn (Builder $run): Builder => $run->whereNull('expected_event')->orWhere('expected_event', Run::WAIT.self::WAIT))
            ->where(static fn (Builder $run): Builder => $run->where('wake_at', '<=', now())
                ->orWhere(static fn (Builder $run): Builder => $run->where('expected_event', Run::WAIT.self::WAIT)->where('wake_at', '<=', now()->addMinutes(self::SPREAD_MINUTES))))
            ->exists();
    }

    // Waiting runs look again one after another, so a thousand of them do not all ask for the same slot. The spread
    // stays shorter than the mail that is already queued, so no slot stays empty when the runs ahead are stopped.
    public function recheckAt(Enrollment $enrollment, ConnectedAccount $mailbox, CarbonImmutable $soonest): CarbonImmutable
    {
        $waiting = fn (): Builder => $this->waiting($mailbox)->whereKeyNot($enrollment->run_id)->where('expected_event', Run::WAIT.self::WAIT);
        $before = static fn (Builder $run): Builder => $run->where('id', '<', $enrollment->run_id);
        $ahead = $this->followsUp($enrollment)
            ? $before($this->followUps($waiting()))->count()
            : $waiting()->where(fn (Builder $run): Builder => $before($run)->orWhereIn('id', RunMessage::query()->select('run_id')))->count();

        return $soonest->max(now()->addMinutes(DeliveryWaiting::RECHECK_MINUTES))->addMinutes(min(self::SPREAD_MINUTES, $ahead * SequenceMail::GAP_MINUTES));
    }

    // Mail that left late, after the outbox stood still, can meet the next one. The later of the two takes a new slot.
    public function crowded(string $mailboxId, string $emailId): bool
    {
        $since = now()->subMinutes(SequenceMail::GAP_MINUTES - self::DRIFT_MINUTES);

        return $this->locked($mailboxId, static fn (): bool => Email::query()->where('connected_account_id', $mailboxId)->whereKeyNot($emailId)
            ->where(static fn (Builder $email): Builder => $email->where('status', EmailStatus::SENDING)->orWhere('sent_at', '>', $since))
            ->whereIn('id', SequenceMessage::query()->select('email_id')->where('handed_at', '>', $since))
            ->exists());
    }

    private function followsUp(Enrollment $enrollment): bool
    {
        return RunMessage::query()->where('run_id', $enrollment->run_id)->exists();
    }

    /**
     * @param  Builder<Run>  $runs
     * @return Builder<Run>
     */
    private function followUps(Builder $runs): Builder
    {
        return $runs->whereIn('id', RunMessage::query()->select('run_id'));
    }

    /** @return Builder<Run> */
    private function waiting(ConnectedAccount $mailbox): Builder
    {
        return Run::query()->where('state', 'waiting')
            ->whereIn('id', Enrollment::query()->select('run_id')->whereNull('ended_at')->where(static fn (Builder $row): Builder => $row
                ->where('connected_account_id', $mailbox->id)
                ->orWhere(static fn (Builder $row): Builder => $row->whereNull('connected_account_id')->where('owner_id', $mailbox->user_id))));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function locked(string $mailboxId, Closure $callback): mixed
    {
        return $this->lock->transactional("outreach:mailbox:$mailboxId", $callback);
    }

    /** @return array{list<int>, list<int>} when mail of sequences and other mail leaves or left the mailbox */
    private function taken(string $mailboxId, ?string $exceptEmailId): array
    {
        $now = now();
        [$sequence, $other] = Email::query()->where('connected_account_id', $mailboxId)->where('direction', EmailDirection::OUTBOUND)
            ->when($exceptEmailId !== null, static fn (Builder $email): Builder => $email->whereKeyNot($exceptEmailId))
            ->where(static fn (Builder $email): Builder => $email->whereIn('status', [EmailStatus::QUEUED, EmailStatus::SENDING])
                ->orWhere(static fn (Builder $sent): Builder => $sent->where('status', EmailStatus::SENT)->where('sent_at', '>', $now->subDay())))
            ->get(['creation_source', 'status', 'sent_at', 'scheduled_for'])
            ->partition(static fn (Email $email): bool => $email->creation_source === EmailCreationSource::SEQUENCE);
        $moment = static fn (Email $email): int => $email->status === EmailStatus::SENT
            ? (int) $email->sent_at?->getTimestamp()
            : max($now->getTimestamp(), (int) $email->scheduled_for?->getTimestamp());

        return [array_values($sequence->map($moment)->sort()->all()), array_values($other->map($moment)->all())];
    }

    /**
     * @param  list<int>  $sequence
     * @param  list<int>  $other
     */
    private function free(int $at, array $sequence, array $other, SendingAllowance $allowance): int
    {
        $gap = SequenceMail::GAP_MINUTES * 60;
        $free = $at;
        foreach ($sequence as $taken) {
            $free = abs($taken - $free) < $gap ? $taken + $gap : $free;
        }
        foreach ([[3600, $allowance->hourly], [86400, $allowance->daily]] as [$span, $limit]) {
            $near = [
                ...array_filter($other, static fn (int $taken): bool => $taken > $at - $span && $taken <= $at),
                ...array_filter($sequence, static fn (int $taken): bool => abs($taken - $at) < $span),
            ];
            sort($near);
            $free = max($free, ($near[count($near) - max(1, $limit)] ?? $at - $span) + $span);
        }

        return $free;
    }
}
