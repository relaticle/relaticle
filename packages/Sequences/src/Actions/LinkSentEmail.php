<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class LinkSentEmail
{
    public function __construct(private LockAddress $address, private LogSentEmail $log) {}

    public function execute(Workspace $workspace, SequenceSignal $signal): void
    {
        $email = Email::query()->where('workspace_id', $workspace->id)->find($signal->data['email_id']);
        if ($email instanceof Email) {
            $this->address->execute($workspace->id, $signal->data['to'], fn () => $this->link($workspace, $signal, $email));
        }
    }

    private function link(Workspace $workspace, SequenceSignal $signal, Email $email): void
    {
        $sender = $signal->data['user_id'];
        $steps = [];
        $rows = Enrollment::query()->listeningAt($signal->occurred_at, days: 0)->where('address', $signal->data['to'])
            ->orderBy('id')->lockForUpdate()->get()
            ->each(static fn (Enrollment $row): Enrollment => $row->setRelation('run', $row->run()->lockForUpdate()->firstOrFail()))
            ->reject(static fn (Enrollment $row): bool => $row->run->state === 'pending')
            ->filter(function (Enrollment $row) use ($signal, $sender, &$steps): bool {
                $steps[$row->id] = $this->stepWhenSent($row, $signal);

                return $row->owner_id === $sender || $this->assignee($row, $steps[$row->id]) === $sender;
            });

        $new = $rows->filter(static fn (Enrollment $row): bool => RunMessage::query()->firstOrCreate(['run_id' => $row->run_id, 'email_id' => $email->id], [
            'workspace_id' => $workspace->id, 'step_id' => $steps[$row->id], 'source' => RunMessage::LINKED, 'actor_id' => $sender, 'created_at' => now(),
        ])->wasRecentlyCreated);
        // With two runs nobody knows which step the email was for, so the person ticks it.
        $logged = $rows->count() === 1 && $new->isNotEmpty() && $this->log->execute($workspace, $rows->sole(), $email);
        foreach ($rows as $row) {
            if (! $logged && $new->contains($row)) {
                $row->run->events()->firstOrCreate(['event_key' => "link:$email->id"], [
                    'workspace_id' => $workspace->id, 'step_id' => $steps[$row->id], 'actor_id' => $sender,
                    'source' => $signal->source, 'reason' => 'linked', 'detail' => $email->id, 'occurred_at' => now(),
                ]);
            }
            $this->reopenReplies($row, $email);
        }
    }

    // The mailbox is read minutes after the email left, and the run may have moved on since.
    private function stepWhenSent(Enrollment $row, SequenceSignal $signal): string
    {
        return $row->reminders()->where('created_at', '<=', $signal->occurred_at)
            ->where(static fn (Builder $open): Builder => $open->whereNull('closed_at')->orWhere('closed_at', '>=', $signal->occurred_at))
            ->orderBy('id')->value('step_id') ?? $row->run->step_id;
    }

    private function assignee(Enrollment $row, string $stepId): ?string
    {
        foreach ($row->input()->steps($row->definition()) as $step) {
            if ($step->id === $stepId) {
                return $row->assignee($step);
            }
        }

        return null;
    }

    // A worker locks this run before it reads links, so each reply it finished without this link is visible by now.
    private function reopenReplies(Enrollment $row, Email $email): void
    {
        if (blank($email->thread_id) || str_starts_with($email->thread_id, MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX)) {
            return;
        }

        $replies = SequenceSignal::query()->where('workspace_id', $row->workspace_id)->where('kind', SequenceSignal::REPLY)->whereNotNull('processed_at');
        $ids = (clone $replies)->where('data->thread_id', $email->thread_id)->where('data->account_id', $email->connected_account_id)
            ->where('data->from', $row->address)->where('occurred_at', '>', $email->sent_at)->where('occurred_at', '>=', $row->created_at)->pluck('id')->all();
        $replies->whereKey($ids)->update(['processed_at' => null, 'attempts' => 0, 'attempted_at' => null]);
        foreach ($ids as $id) {
            ProcessSignalJob::push($row->workspace_id, $id);
        }
    }
}
