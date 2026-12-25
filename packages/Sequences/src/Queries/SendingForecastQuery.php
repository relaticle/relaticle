<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Date;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\SendingAllowance;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Delivery\SequenceMail;
use Relaticle\Sequences\Execution\Models\StepRun;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Timing\StepSchedule;
use SplMinHeap;

final readonly class SendingForecastQuery
{
    private const int HOUR = 3600;

    private const int DAY = 86400;

    public function __construct(private PlanTermsQuery $terms, private StepSchedule $schedule) {}

    // Without a choice it is the default mailbox of whoever enrolls. A chosen one can belong to a teammate.
    public function mailbox(User $user, SequenceVersion $version, ?string $mailboxId = null): ?ConnectedAccount
    {
        if (! $version->definition->sendsMail()) {
            return null;
        }
        $holder = $mailboxId === null ? $user->id : $this->terms->holders($version->workspace_id, [$mailboxId])[$mailboxId] ?? null;

        return $holder === null ? null : $this->terms->mailbox($version->workspace_id, $holder, $mailboxId);
    }

    /**
     * When the last of these people gets their first email, or null when no email leaves on its own.
     * A follow-up that is due goes before a first email, so the follow-ups of the first people push the last ones back.
     */
    public function lastFirstEmail(User $user, SequenceVersion $version, int $people, ?string $startsOn, ?string $mailboxId = null): ?CarbonImmutable
    {
        $definition = $version->definition;
        $emails = $this->emails($definition);
        $mailbox = $this->mailbox($user, $version, $mailboxId);
        if ($people < 1 || $emails === [] || ! $mailbox instanceof ConnectedAccount || SendingAllowance::of($mailbox)->isEmpty()) {
            return null;
        }
        $now = now()->startOfMinute();
        $from = blank($startsOn) ? $now : $now->max(Date::parse($startsOn, $definition->timezone));
        $first = array_key_first($emails);
        /** @var SplMinHeap<array{int, int, int}> $firsts when each is due, the ones that already wait first, and its step */
        $firsts = new SplMinHeap;
        /** @var SplMinHeap<array{int, int, int}> $followUps */
        $followUps = new SplMinHeap;
        $this->fill($mailbox, $firsts, $followUps);
        $due = $this->due($from, $definition, 0, $first);
        for ($person = 0; $person < $people; $person++) {
            $firsts->insert([$due, 1, $first]);
        }

        $sent = $this->sent($mailbox);
        $allowance = SendingAllowance::of($mailbox);
        $free = $now->getTimestamp();
        while (true) {
            $earliest = min($firsts->top()[0], $followUps->isEmpty() ? PHP_INT_MAX : $followUps->top()[0]);
            $at = $this->slot(max($free, $earliest), $sent, $allowance, $definition);
            [, $own, $index] = ! $followUps->isEmpty() && $followUps->top()[0] <= $at ? $followUps->extract() : $firsts->extract();
            $sent[] = $at;
            $free = $at + SequenceMail::GAP_MINUTES * 60;
            if ($own === 0) {
                continue;
            }
            if ($index === $first && --$people === 0) {
                return Date::createFromTimestamp($at);
            }
            $next = $emails[$index];
            if ($next !== null) {
                $followUps->insert([$this->due(Date::createFromTimestamp($at), $definition, $index + 1, $next), 1, $next]);
            }
        }
    }

    /**
     * The first moment that fits the sending hours and both limits.
     *
     * @param  list<int>  $sent
     */
    private function slot(int $at, array $sent, SendingAllowance $allowance, Definition $definition): int
    {
        $count = count($sent);
        do {
            $before = $at;
            foreach ([[$allowance->hourly, self::HOUR], [$allowance->daily, self::DAY]] as [$limit, $period]) {
                if ($count >= $limit) {
                    $at = max($at, $sent[$count - $limit] + $period);
                }
            }
            $at = $this->schedule->window(Date::createFromTimestamp($at), $definition)->getTimestamp();
        } while ($at !== $before);

        return $at;
    }

    private function due(CarbonImmutable $from, Definition $definition, int $after, int $step): int
    {
        $dates = $this->schedule->forecast($from, array_slice($definition->steps, $after, $step - $after + 1), $definition);

        return array_last($dates)->getTimestamp();
    }

    /** @return array<int, int|null> the steps whose email leaves on its own, each with the one after it. Empty when the first email waits for an approval. */
    private function emails(Definition $definition): array
    {
        $emails = array_filter($definition->steps, static fn (Step $step): bool => $step->kind === 'email' && $step->isUnattended());
        if (array_first($emails)?->mode !== 'automatic') {
            return [];
        }
        $positions = array_keys(array_filter($emails, static fn (Step $step): bool => $step->mode === 'automatic'));

        return array_combine($positions, [...array_slice($positions, 1), null]);
    }

    /** @return list<int> when each email of the last day left. The ones a person sent take room in the limits too. */
    private function sent(ConnectedAccount $mailbox): array
    {
        $emails = Email::query()->withoutGlobalScope(ActiveAccountScope::class)->where('connected_account_id', $mailbox->id)
            ->where('direction', EmailDirection::OUTBOUND)->where('sent_at', '>', now()->subDay())->oldest('sent_at')->get(['id', 'sent_at']);

        return array_values(array_map(static fn (Email $email): int => (int) $email->sent_at?->getTimestamp(), $emails->all()));
    }

    /**
     * The emails that already wait in this mailbox: every one still ahead of an open run that goes on by itself.
     *
     * @param  SplMinHeap<array{int, int, int}>  $firsts
     * @param  SplMinHeap<array{int, int, int}>  $followUps
     */
    private function fill(ConnectedAccount $mailbox, SplMinHeap $firsts, SplMinHeap $followUps): void
    {
        $rows = StepRun::query()->withoutGlobalScope(WorkspaceScope::class)
            ->join('sequence_runs', 'sequence_runs.id', '=', 'sequence_step_runs.run_id')
            ->join('sequence_enrollments', 'sequence_enrollments.run_id', '=', 'sequence_runs.id')
            ->join('sequence_step_runs as current', static fn (JoinClause $join): JoinClause => $join
                ->on('current.run_id', '=', 'sequence_runs.id')->on('current.step_id', '=', 'sequence_runs.step_id'))
            ->where('sequence_enrollments.workspace_id', $mailbox->workspace_id)->whereNull('sequence_enrollments.ended_at')
            ->where(static fn (Builder $query): Builder => $query->where('sequence_enrollments.connected_account_id', $mailbox->id)
                ->orWhere(static fn (Builder $query): Builder => $query->whereNull('sequence_enrollments.connected_account_id')->where('sequence_enrollments.owner_id', $mailbox->user_id)))
            ->whereIn('sequence_runs.state', ['waiting', 'open'])->whereColumn('sequence_step_runs.id', '>=', 'current.id')
            ->groupBy('sequence_runs.version_id', 'sequence_step_runs.step_id', 'sequence_step_runs.planned_at')
            ->selectRaw('sequence_runs.version_id, sequence_step_runs.step_id, sequence_step_runs.planned_at, count(*) as waiting')
            ->toBase()->get();
        $versions = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->whereKey($rows->pluck('version_id')->unique()->all())->get()->keyBy('id');
        foreach ($rows as $row) {
            $definition = $versions[$row->version_id]->definition;
            $emails = $this->emails($definition);
            $step = array_search($row->step_id, array_column($definition->steps, 'id'), true);
            if ($step === false || ! array_key_exists($step, $emails)) {
                continue;
            }
            $queue = $step === array_key_first($emails) ? $firsts : $followUps;
            for ($email = 0; $email < $row->waiting; $email++) {
                $queue->insert([Date::parse($row->planned_at, 'UTC')->getTimestamp(), 0, $step]);
            }
        }
    }
}
