<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Exceptions\OutboxFull;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\StepFilesQuery;

final readonly class DeliverStep
{
    public function __construct(
        private CheckDelivery $check,
        private PrepareStep $prepare,
        private PlanTermsQuery $terms,
        private QueueMessage $queue,
        private CancelRunMail $cancel,
        private RecordDelivery $record,
        private AdvanceRun $advance,
        private WriteDraft $draft,
        private RemoveDraft $undraft,
        private StepFilesQuery $files,
    ) {}

    // One message per step of a run. The caller holds the address key and the enrollment and run rows.
    public function execute(User $owner, Enrollment $enrollment, Step $step): void
    {
        $run = $enrollment->run;
        $message = SequenceMessage::query()->where('run_id', $run->id)->where('step_id', $step->id)->lockForUpdate()->first();
        if ($message instanceof SequenceMessage && $this->settles($enrollment, $message)) {
            return;
        }

        try {
            $this->check->execute($enrollment, $step->id);
        } catch (DeliveryWaiting $wait) {
            // Queued mail stays the outbox's to hold back: the handoff looks at the same wait before the provider call.
            throw_unless($message?->state === SequenceMessage::QUEUED && $this->waits($this->email($message)), $wait);
            $run->defer(SequenceMessage::OUTBOX, SequenceMessage::recheckAt());

            return;
        }
        $prepared = $this->prepare->execute($owner, $enrollment, $step->id);
        if ($prepared->held()) {
            $this->advance->execute($run, $step->id, $prepared->blockKey(), 'blocked', now(), null);

            return;
        }
        $mailbox = $this->mailbox($owner, $enrollment, $prepared);
        $revision = SequenceMessage::revisionOf($prepared, $mailbox->id, (string) $enrollment->address);
        $message ??= SequenceMessage::query()->create([
            'workspace_id' => $enrollment->workspace_id, 'run_id' => $run->id, 'step_id' => $step->id, 'revision' => $revision, 'state' => SequenceMessage::REVIEW,
        ]);

        if ($message->state === SequenceMessage::QUEUED && $this->waits($this->email($message))) {
            if ($message->revision === $revision || ! $this->cancel->execute($run)) {
                $run->defer(SequenceMessage::OUTBOX, SequenceMessage::recheckAt());

                return;
            }
            $message->refresh();
        }
        $changed = $message->revision !== $revision;
        if ($changed) {
            $message->update(['revision' => $revision, 'approved_by' => null, 'approved_at' => null]);
        }
        if ($step->mode === 'draft' && $message->approved_at === null) {
            $message->update(['state' => SequenceMessage::REVIEW]);
            if ($changed || $message->draft_id === null) {
                $this->draft->execute($owner, $enrollment, $message, $prepared, $mailbox->id);
            }
            $run->defer(SequenceMessage::APPROVAL);

            return;
        }

        $this->undraft->execute($message);
        try {
            $this->queue->execute($enrollment, $step->id);
        } catch (OutboxFull) {
            throw new DeliveryWaiting('outbox_full');
        }
        $run->defer(SequenceMessage::OUTBOX, SequenceMessage::recheckAt());
    }

    private function mailbox(User $owner, Enrollment $enrollment, PreparedStep $prepared): ConnectedAccount
    {
        $mailbox = $this->terms->mailbox($enrollment->workspace_id, $owner->id, $enrollment->connected_account_id);
        throw_if(! $mailbox instanceof ConnectedAccount || $enrollment->address === null || $prepared->ending === '', ExecutionRefused::class, 'sender');
        throw_if($this->files->problem($owner, $mailbox->provider, $prepared->attachments, $prepared->body) !== null, ExecutionRefused::class, AutomationHold::FILES);

        return $mailbox;
    }

    // A message the provider has, or may have, is never prepared or queued again from here.
    private function settles(Enrollment $enrollment, SequenceMessage $message): bool
    {
        $email = $this->email($message);
        if ($message->state === SequenceMessage::SENT || $email?->status === EmailStatus::SENT) {
            $this->record->execute($enrollment, $message);

            return true;
        }
        if ($message->state === SequenceMessage::SENDING) {
            $this->waits($email)
                ? $enrollment->run->defer(SequenceMessage::OUTBOX, SequenceMessage::recheckAt())
                : $this->lost($enrollment, $message);

            return true;
        }
        if ($message->state === SequenceMessage::UNCERTAIN) {
            $this->queue->execute($enrollment, $message->step_id);
            $enrollment->run->defer(SequenceMessage::OUTBOX, SequenceMessage::recheckAt());

            return true;
        }

        return false;
    }

    // The message was handed over and its email is gone, cancelled or failed, so nobody knows whether it left.
    private function lost(Enrollment $enrollment, SequenceMessage $message): void
    {
        $refused = $message->resend;
        $message->update(['state' => $refused ? SequenceMessage::FAILED : SequenceMessage::UNCERTAIN]);
        $hold = AutomationHold::eventKey($refused ? AutomationHold::SEND_FAILED : AutomationHold::UNCERTAIN);
        $this->advance->execute($enrollment->run, $message->step_id, $hold, 'blocked', now(), null);
    }

    private function waits(?Email $email): bool
    {
        return in_array($email?->status, [EmailStatus::QUEUED, EmailStatus::SENDING], true);
    }

    private function email(SequenceMessage $message): ?Email
    {
        return $message->email_id === null ? null : Email::query()->withoutGlobalScope(ActiveAccountScope::class)->find($message->email_id);
    }
}
