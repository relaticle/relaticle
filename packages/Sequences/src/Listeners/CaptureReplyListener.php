<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Listeners;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Support\EmailAddress;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Events\EmailStored;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Actions\CaptureSignal;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class CaptureReplyListener
{
    public function __construct(private CaptureSignal $capture) {}

    public function handle(EmailStored $event): void
    {
        $email = $event->email;
        $sender = collect($event->data->participants)->firstWhere('role', EmailParticipantRole::FROM->value)['email_address'] ?? '';
        if ($email->direction !== EmailDirection::INBOUND || blank($email->thread_id) || ! $email->sent_at) {
            return;
        }
        if ($event->data->automatic === FetchedEmailData::AUTOMATIC_REPORT) {
            $this->captureReport($event);

            return;
        }
        if (blank($sender)) {
            return;
        }

        $from = EmailAddress::canonicalize($sender);
        $enrolled = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $email->workspace_id)
            ->listeningAt($email->sent_at)->where('address', $from)->exists();
        // The first import of a mailbox brings old mail, and none of it is news to a run.
        if (! $enrolled || $email->sent_at->lessThan($email->connectedAccount->created_at)) {
            return;
        }

        $this->capture->execute($email->workspace_id, SequenceSignal::REPLY, "$email->connected_account_id:$email->provider_message_id",
            CreationSource::MAILBOX->value, $email->sent_at, [
                'email_id' => $email->id, 'account_id' => $email->connected_account_id, 'thread_id' => $email->thread_id,
                'user_id' => $email->user_id, 'from' => $from, 'bulk' => $event->data->isBulkMail, 'automatic' => $event->data->automatic !== null,
                'returns_on' => $event->data->automatic === null ? null : $event->data->returnsOn()?->toDateString(),
            ]);
    }

    // A delivery report is never a reply. It matters only in the conversation of a message linked to a run.
    private function captureReport(EmailStored $event): void
    {
        $email = $event->email;
        $linked = RunMessage::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $email->workspace_id)
            ->whereIn('email_id', Email::query()->select('id')->where('workspace_id', $email->workspace_id)
                ->where('connected_account_id', $email->connected_account_id)->where('thread_id', $email->thread_id)
                ->where('direction', EmailDirection::OUTBOUND))->exists();
        if (! $linked) {
            return;
        }

        $this->capture->execute($email->workspace_id, SequenceSignal::BOUNCE, "$email->connected_account_id:$email->provider_message_id",
            CreationSource::MAILBOX->value, $email->sent_at, [
                'email_id' => $email->id, 'account_id' => $email->connected_account_id, 'thread_id' => $email->thread_id,
                'recipients' => array_map(static fn (array $recipient): array => [...$recipient, 'recipient' => EmailAddress::canonicalize($recipient['recipient'])],
                    $event->data->report->recipients ?? []),
            ]);
    }
}
