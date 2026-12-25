<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Actions\RecordContact;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class RunRefusalQuery
{
    /** @var list<string> the commands that end a run wherever it is */
    private const array ENDS = ['stopped', RecordContact::EVENT];

    public function __construct(private StepSchedule $schedule) {}

    /**
     * @param  array<string, mixed>  $run  the run as SequencesQuery reads it
     * @param  array<string, mixed>  $update  a checked update record
     */
    public function find(User $user, array $run, array $update): ?string
    {
        $command = (string) $update['command'];
        $state = match ($run['state']) {
            'match_needed' => 'paused',
            'approval_needed', 'queued' => 'waiting',
            'automation_held', 'review_needed' => 'failed',
            default => (string) $run['state'],
        };
        $outcomes = array_filter(is_array($run['outcomes']) ? $run['outcomes'] : [], is_string(...));
        $allowed = match ($command) {
            'paused' => ['waiting', 'open'],
            'resumed' => ['paused'],
            'reassigned' => ['waiting', 'open', 'paused'],
            RecordContact::EVENT => RecordContact::FROM,
            default => null,
        };

        return match (true) {
            ! Enrollment::query()->visibleTo($user)->findOrFail((string) $run['id'])->changeableBy($user, $command) => (string) __('sequences::work.denied'),
            $run['ended'] === true => 'This enrollment has ended, so it takes no update.',
            $run['step_id'] !== $update['step_id'] || $run['revision'] !== (int) $update['revision'] => __('sequences::work.stale').' Read the run again and copy step_id and revision from it.',
            $command === 'opted_out' => blank($run['address'] ?? null) ? (string) __('sequences::work.no_address') : null,
            $run['state'] === 'match_needed' && ! in_array($command, ['resumed', 'reassigned', ...self::ENDS], true) => $this->checkNeeded($run),
            $command === 'reassigned' && Step::from($run['step'])->isUnattended() => (string) __('sequences::authority.reassign'),
            $run['state'] === 'automation_held' && ! in_array($command, self::ENDS, true) && ! in_array($command, $outcomes, true) => "The current step is held: {$run['automation_hold']['detail']} ".$this->wayOut($run, in_array('skipped', $outcomes, true)),
            $run['state'] === 'review_needed' && ! in_array($command, self::ENDS, true) => 'The current step is held for review, because a value approved at enrollment changed or is missing. The enrollment owner reviews it in the app, on the Recipients tab of the sequence. Until then the run can only be stopped or recorded as contacted.',
            $allowed === null && $command !== 'stopped' && in_array($run['state'], ['approval_needed', 'queued'], true) && ! in_array($command, $outcomes, true) => $this->messagePending($run['state'] === 'queued', in_array('skipped', $outcomes, true)),
            $allowed !== null && ! in_array($state, $allowed, true) => "A run can be {$command} only while it is ".implode(' or ', $allowed).". This run is {$state}.",
            $command === 'reassigned' => User::query()->memberOf($user->currentWorkspace)->whereKey($update['assignee_id'])->exists() ? null : __('sequences::work.member').' Pass the id of a current member as assignee_id.',
            $command === 'resumed' && $run['state'] !== 'match_needed' => $this->resumeDate($user, (string) $run['id'], $update),
            $command === RecordContact::EVENT => SequenceOperation::at($update)?->isFuture() !== false ? (string) __('sequences::work.actual') : null,
            $allowed !== null || $command === 'stopped' => null,
            $run['state'] === 'paused' => 'This run is paused, so its step takes no outcome. Send the command resumed first.',
            $outcomes === [] => 'The current step is not open for an outcome yet. It opens when its task is created at the planned time.',
            ! in_array($command, $outcomes, true) => 'The current step accepts: '.implode(', ', $outcomes).'.',
            default => $this->attemptDate(new StepOutcome($command, SequenceOperation::at($update))),
        };
    }

    /** @param  array<string, mixed>  $update */
    private function resumeDate(User $user, string $runId, array $update): ?string
    {
        $row = Enrollment::query()->visibleTo($user)->findOrFail($runId);
        $definition = $row->definition();

        try {
            $this->schedule->rescheduled(SequenceOperation::at($update) ?? now(), $row->remaining($definition), $definition);
        } catch (ValidationException $exception) {
            return SequenceOperation::errorText($exception);
        }

        return null;
    }

    private function attemptDate(StepOutcome $outcome): ?string
    {
        return match (true) {
            ! $outcome->attempted() => $outcome->attemptedAt instanceof CarbonImmutable ? "The outcome {$outcome->result} takes no `at`. Send it without one." : null,
            $outcome->attemptedAt?->isFuture() !== false => (string) __('sequences::work.actual'),
            default => null,
        };
    }

    private function messagePending(bool $queued, bool $skippable): string
    {
        return $queued
            ? 'The email of the current step is queued and leaves at its sending time. The run moves on once the email is recorded as sent, so no outcome is logged for it. Its owner sees it in the app, on the Recipients tab of the sequence. Pausing or stopping the run cancels the email while it has not been handed to the mail provider.'
            : 'The current step is an email that waits for its sender to approve it. The enrollment owner reads the exact message, edits it if needed and approves it in the app, on the Recipients tab of the sequence. No tool can edit or approve it. '
                .($skippable ? 'Send the outcome skipped to send nothing and go on with the next step, or pause or stop the run.' : 'This step is required, so until then the run can only be paused, stopped or recorded as contacted.');
    }

    /** @param  array<string, mixed>  $run */
    private function wayOut(array $run, bool $skippable): string
    {
        return match ($run['automation_hold']['recovery'] ?? null) {
            'skip_or_stop' => $skippable
                ? 'Nothing in the app settings changes that. Send the outcome skipped to skip this step, or stop the run.'
                : 'Nothing in the app settings changes that, and this step is required, so the run can only be stopped or recorded as contacted.',
            'retry_send' => 'The reason is under `delivery.error` of the run. Once it is fixed, the enrollment owner checks again in the app, on the Recipients tab of the sequence. Until then the run can only be stopped or recorded as contacted.',
            'confirm_change' => 'The values at enrollment, now and proposed are under `change` of the run. In the app, on the Recipients tab of the sequence, the enrollment owner confirms the change. No tool can confirm it. '
                .($skippable ? 'Send the outcome skipped to keep the value as it is now, or stop the run.' : 'Until then the run can only be stopped or recorded as contacted.'),
            'confirm_sent' => 'In the app, on the Recipients tab of the sequence, the enrollment owner marks it as sent or sends it again on purpose. No tool can do either. Until then the run can only be stopped or recorded as contacted.',
            'retry_text' => 'In the app, on the Recipients tab of the sequence, the enrollment owner checks again and AI writes the text anew. '
                .($skippable ? 'Send the outcome skipped to skip this step, or stop the run.' : 'Until then the run can only be stopped or recorded as contacted.'),
            default => 'That is settled in the app, on the Settings tab of the sequence. Until then the run can only be stopped or recorded as contacted.',
        };
    }

    /** @param  array<string, mixed>  $run */
    private function checkNeeded(array $run): string
    {
        if (is_array($run['match'] ?? null) && ($run['match']['reason'] ?? null) === 'report') {
            return 'This run needs a check: a delivery report arrived for an email of this run, and it does not clearly say that the address failed for good. The enrollment owner reads the report in the app, on the Recipients tab of the sequence. Confirming it as a bounce suppresses the address and leaves the run where it was. If it was not a bounce, resume the run and it continues where it was. Without an answer the run ends after 14 days. Until then it takes no outcome and no pause.';
        }

        return 'This run needs a check: an email or a meeting arrived that may be about it, and nobody has said so. If it was, record contacted, or the enrollment owner confirms it in the app, on the Recipients tab of the sequence. Both end the run. If it was not, resume the run and it continues where it was. Without an answer the run ends after 14 days. Until then it takes no outcome and no pause.';
    }
}
