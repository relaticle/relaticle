<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Listeners;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Support\EmailAddress;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Events\EmailSent;
use Relaticle\EmailIntegration\Events\EmailStored;
use Relaticle\Sequences\Actions\CaptureSignal;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class CaptureSentListener
{
    public function __construct(private CaptureSignal $capture) {}

    // An email a sequence sent belongs to its own run, and RecordDelivery links it there.
    public function handle(EmailStored|EmailSent $event): void
    {
        $email = $event->email;
        if ($email->direction !== EmailDirection::OUTBOUND || $email->creation_source === EmailCreationSource::SEQUENCE || ! $email->sent_at
            || $email->sent_at->lessThan($email->connectedAccount->created_at) || ($event instanceof EmailStored && $event->data->automatic !== null)) {
            return;
        }

        $to = $email->participants()->whereIn('role', [EmailParticipantRole::TO, EmailParticipantRole::CC])->pluck('email_address')
            ->map(EmailAddress::canonicalize(...))->unique()->values()->all();
        $enrolled = $to === [] ? [] : Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $email->workspace_id)
            ->listeningAt($email->sent_at, days: 0)->whereIn('address', $to)->distinct()->pluck('address')->all();
        foreach ($enrolled as $address) {
            // Outlook names the conversation after the email left, and the email is then looked at once more.
            $this->capture->execute($email->workspace_id, SequenceSignal::SENT, "$email->id:".hash('xxh128', "$address:$email->thread_id"),
                CreationSource::MAILBOX->value, $email->sent_at, ['email_id' => $email->id, 'user_id' => $email->user_id, 'to' => $address]);
        }
    }
}
