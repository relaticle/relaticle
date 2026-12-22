<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\SequenceMessage;

final readonly class CancelRunMail
{
    public function __construct(private RemoveDraft $undraft) {}

    // Only mail that is still queued can be taken back. False means a worker already holds it, and the recheck
    // before the provider call decides. The caller holds the run row, and the address key wherever it can.
    public function execute(Run $run): bool
    {
        $messages = SequenceMessage::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $run->workspace_id)->where('run_id', $run->id)
            ->whereIn('state', [SequenceMessage::REVIEW, SequenceMessage::QUEUED])->orderBy('id')->lockForUpdate()->get();
        foreach ($messages as $message) {
            $email = $message->state === SequenceMessage::QUEUED
                ? Email::query()->withoutGlobalScope(ActiveAccountScope::class)->lockForUpdate()->find($message->email_id)
                : null;
            if ($email instanceof Email && $email->status !== EmailStatus::QUEUED) {
                return false;
            }
            $message->update(['state' => SequenceMessage::CANCELLED, 'approved_by' => null, 'approved_at' => null, 'resend' => $message->resend && $message->handed_at === null]);
            $email?->update(['status' => EmailStatus::CANCELLED]);
            $this->undraft->execute($message);
        }
        // A run that only waited for this mail is looked at again, so it is held, queued or shown for review anew.
        if ($messages->isNotEmpty() && $run->state === 'waiting' && in_array($run->expected_event, [Run::WAIT.SequenceMessage::OUTBOX, Run::WAIT.SequenceMessage::APPROVAL], true)) {
            $run->transition('waiting', now());
        }

        return true;
    }
}
