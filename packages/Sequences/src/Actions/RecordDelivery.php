<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Workspace;
use App\Support\CurrentSource;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\SequenceMessage;

final readonly class RecordDelivery
{
    public function __construct(private OpenNextStep $next, private AdvanceRun $advance) {}

    // Reads what the outbox persisted for the message. The caller holds the address key and the run and message rows.
    public function execute(Enrollment $enrollment, SequenceMessage $message, ?string $markedBy = null): void
    {
        $email = Email::query()->withoutGlobalScope(ActiveAccountScope::class)->find($message->email_id);
        match ($email?->status) {
            EmailStatus::SENT => $this->sent($enrollment, $message, $email, $markedBy),
            EmailStatus::FAILED => $this->failed($enrollment, $message),
            EmailStatus::CANCELLED => $this->cancelled($enrollment, $message),
            EmailStatus::QUEUED => $this->requeued($enrollment, $message),
            default => null,
        };
    }

    private function sent(Enrollment $enrollment, SequenceMessage $message, Email $email, ?string $markedBy): void
    {
        $run = $enrollment->run;
        if ($message->state !== SequenceMessage::SENT) {
            $message->update(['state' => SequenceMessage::SENT]);
            RunMessage::query()->firstOrCreate(['run_id' => $run->id, 'email_id' => $email->id], [
                'workspace_id' => $enrollment->workspace_id, 'step_id' => $message->step_id, 'source' => RunMessage::SENT, 'created_at' => now(),
            ]);
            $run->events()->create([
                'workspace_id' => $enrollment->workspace_id, 'step_id' => $message->step_id, 'event_key' => "message:$message->id",
                'actor_id' => $markedBy, 'source' => $markedBy === null ? 'system' : CurrentSource::get()->value,
                'reason' => $markedBy === null ? 'message_sent' : 'marked_sent', 'occurred_at' => $email->sent_at,
            ]);
        }
        // A result that arrives after a stop, an exit or a pause completes the history and opens nothing.
        if ($enrollment->ended_at !== null || $run->step_id !== $message->step_id) {
            return;
        }
        if ($run->suspended !== null) {
            $run->update(['suspended' => ['state' => 'waiting', 'wake_at' => null, 'expected_event' => Run::WAIT.SequenceMessage::OUTBOX, 'attempts' => 0]]);
        }
        if (! in_array($run->state, ['waiting', 'failed'], true)) {
            return;
        }
        $this->next->execute($enrollment, Workspace::query()->findOrFail($enrollment->workspace_id), $email->sent_at?->toImmutable());
    }

    // After a handoff nobody knows whether the provider took the message, unless it said no.
    private function failed(Enrollment $enrollment, SequenceMessage $message): void
    {
        if (! $message->inOutbox()) {
            return;
        }
        $uncertain = $message->handed_at !== null && ! $message->resend;
        $message->update(['state' => $uncertain ? SequenceMessage::UNCERTAIN : SequenceMessage::FAILED]);
        if ($enrollment->awaits($message->step_id, SequenceMessage::OUTBOX)) {
            $now = now();
            $enrollment->run->defer(SequenceMessage::OUTBOX, $now);
            $this->advance->execute($enrollment->run, $message->step_id, AutomationHold::eventKey($uncertain ? AutomationHold::UNCERTAIN : AutomationHold::SEND_FAILED), 'blocked', $now, null);
        }
    }

    // Sequences marks its own cancellations before it cancels, so this one came from a person in the outbox.
    private function cancelled(Enrollment $enrollment, SequenceMessage $message): void
    {
        if ($message->state !== SequenceMessage::QUEUED) {
            return;
        }
        $message->update(['state' => SequenceMessage::CANCELLED, 'approved_by' => null, 'approved_at' => null]);
        if ($enrollment->awaits($message->step_id, SequenceMessage::OUTBOX)) {
            $enrollment->pauseBySystem('send_cancelled');
        }
    }

    private function requeued(Enrollment $enrollment, SequenceMessage $message): void
    {
        if (! in_array($message->state, [SequenceMessage::FAILED, SequenceMessage::UNCERTAIN], true)) {
            return;
        }
        $message->update(['state' => SequenceMessage::QUEUED]);
        $run = $enrollment->run;
        $held = in_array($enrollment->automationHold(), [AutomationHold::SEND_FAILED, AutomationHold::UNCERTAIN], true);
        if ($enrollment->ended_at === null && $run->step_id === $message->step_id && $held) {
            $run->transition('waiting', SequenceMessage::recheckAt(), Run::WAIT.SequenceMessage::OUTBOX);
        }
    }
}
