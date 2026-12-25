<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Models\Enrollment;

final readonly class ReviewPreparedStep
{
    public function __construct(
        private ChangeEnrollment $change,
        private PrepareStep $prepare,
        private AdvanceRun $advance,
        private RetryReminder $retry,
    ) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId, string $hold, string $requestId, ?int $revision = null): void
    {
        abort_unless($enrollment->owner_id === $user->id, 403);
        $run = $enrollment->run;
        try {
            $shown = $run->step_id === $stepId && in_array($enrollment->blockReason(), Enrollment::HOLDS, true)
                ? $this->prepare->execute($user, $enrollment, $stepId)
                : null;
            $cleared = $shown instanceof PreparedStep && ! $shown->held();
        } catch (DeliveryWaiting) {
            $cleared = true;
        }
        if ($cleared) {
            $this->retry->execute($user, $enrollment, $stepId, (string) $run->expected_event);

            return;
        }
        if (! $shown?->changes || $shown->hold() !== $hold) {
            throw ValidationException::withMessages(['stale' => __('sequences::variables.review_stale')]);
        }

        $detail = implode(', ', array_map(static fn (array $change): string => $change['label'].': '.($change['current'] ?? __('sequences::variables.empty')), $shown->changeTexts()));
        $this->change->execute($user, $enrollment, $stepId, $requestId, 'reviewed', function (Enrollment $row, User $actor) use ($stepId, $hold, $shown): void {
            $run = $row->run;
            $stored = $row->prepared ?? [];
            if ($row->owner_id !== $actor->id || $run->state !== 'failed' || ($stored[$stepId]['hold'] ?? null) !== $hold) {
                throw ValidationException::withMessages(['stale' => __('sequences::variables.review_stale')]);
            }
            $accepted = array_map(static fn (array $change): array => ['value' => $change['value'], 'text' => $change['current']], $shown->changes);
            $stored[$stepId] = [...$stored[$stepId], 'accepted' => [...$stored[$stepId]['accepted'], ...$accepted],
                'reviewed_by' => $actor->id, 'reviewed_at' => now()->toIso8601String()];
            $row->update(['prepared' => $stored]);
            $this->advance->execute($run, $stepId, (string) $run->expected_event, 'retried', now(), now());
        }, $revision, mb_strimwidth($detail, 0, 255, '…'));
    }
}
