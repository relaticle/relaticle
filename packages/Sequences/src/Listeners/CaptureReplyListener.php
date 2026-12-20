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
use Relaticle\Sequences\Actions\CaptureSignal;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class CaptureReplyListener
{
    public function __construct(private CaptureSignal $capture) {}

    public function handle(EmailStored $event): void
    {
        $email = $event->email;
        $sender = collect($event->data->participants)->firstWhere('role', EmailParticipantRole::FROM->value)['email_address'] ?? '';
        if ($email->direction !== EmailDirection::INBOUND || $event->data->automatic === FetchedEmailData::AUTOMATIC_REPORT
            || blank($email->thread_id) || blank($sender) || ! $email->sent_at) {
            return;
        }

        $from = EmailAddress::canonicalize($sender);
        $enrolled = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $email->workspace_id)
            ->whereNull('ended_at')->where('address', $from)->exists();
        if (! $enrolled) {
            return;
        }

        $this->capture->execute($email->workspace_id, SequenceSignal::REPLY, "$email->connected_account_id:$email->provider_message_id",
            CreationSource::MAILBOX->value, $email->sent_at, [
                'email_id' => $email->id, 'account_id' => $email->connected_account_id, 'thread_id' => $email->thread_id,
                'from' => $from, 'automatic' => $event->data->automatic !== null,
            ]);
    }
}
