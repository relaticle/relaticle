<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use App\Models\Workspace;
use App\Support\PlainText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Actions\AttachEmailFiles;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailPriority;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\EmailIntegration\Services\EmailInlineImageEmbedder;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Queries\ConversationQuery;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\SendingSlotQuery;
use Relaticle\Sequences\Timing\StepSchedule;
use Throwable;

final readonly class QueueMessage
{
    public function __construct(private SendEmailAction $send, private PlanTermsQuery $terms, private StepSchedule $schedule, private SendingSlotQuery $slots, private ConversationQuery $conversation,
        private CopyStepFiles $copies, private ForwardAttachmentCopyService $files, private EmailInlineImageEmbedder $images, private AttachEmailFiles $attach) {}

    // The message keeps one outbox email for its whole life, so the provider can always be asked about it.
    public function execute(Enrollment $enrollment, string $stepId): Email
    {
        $message = SequenceMessage::query()->where('run_id', $enrollment->run_id)->where('step_id', $stepId)->lockForUpdate()->sole();
        $workspace = Workspace::query()->findOrFail($enrollment->workspace_id);
        $owner = User::query()->memberOf($workspace)->findOrFail($enrollment->owner_id);
        $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
        $mailbox = $this->terms->mailbox($workspace->id, $owner->id, $enrollment->connected_account_id);
        throw_if(! $mailbox instanceof ConnectedAccount || $enrollment->address === null, ExecutionRefused::class, 'sender');

        $email = $message->email_id === null ? null : Email::query()->withoutGlobalScope(ActiveAccountScope::class)->lockForUpdate()->find($message->email_id);
        $at = $this->slot($enrollment, $message, $mailbox);
        if (! $email instanceof Email || $email->connected_account_id !== $mailbox->id) {
            $email = $this->dropped($email, $message);
        }

        $prepared = PreparedStep::fromArray($stepId, Enrollment::query()->whereKey($enrollment->id)->value('prepared')[$stepId] ?? []);
        $email = $email instanceof Email
            ? $this->again($owner, $email, $message, $prepared, $enrollment->address, $at)
            : $this->first($owner, $mailbox, $enrollment->address, $prepared, $at);
        $message->update(['email_id' => $email->id, 'state' => SequenceMessage::QUEUED]);

        return $email;
    }

    // A message whose outcome is unknown is only looked up at the provider, so it needs no slot of the mailbox.
    private function slot(Enrollment $enrollment, SequenceMessage $message, ConnectedAccount $mailbox): ?CarbonImmutable
    {
        $now = now();
        if ($message->handed_at !== null && ! $message->resend) {
            $slot = $this->schedule->window($now, $enrollment->definition());
        } else {
            $slot = $this->slots->next($mailbox, $enrollment->definition(), $now, $message->email_id);
            $soonest = $slot->subMinutes(SendingSlotQuery::QUEUE_MINUTES);
            if ($soonest->greaterThan($now) || $this->slots->stepsBack($enrollment, $mailbox)) {
                throw new DeliveryWaiting(SendingSlotQuery::WAIT, $this->slots->recheckAt($enrollment, $mailbox, $soonest));
            }
        }

        return $slot->equalTo($now) ? null : $slot;
    }

    // Only a message whose outcome is unknown stays with the email that may have left. An email left behind
    // is cancelled before the message lets go of it, and the next one is a first attempt.
    private function dropped(?Email $email, SequenceMessage $message): null
    {
        $unknown = $message->handed_at !== null && ! $message->resend;
        $open = $email instanceof Email && ! in_array($email->status, [EmailStatus::CANCELLED, EmailStatus::FAILED], true);
        throw_if($unknown || $open, ExecutionRefused::class, AutomationHold::UNCERTAIN);
        $email?->update(['status' => EmailStatus::CANCELLED]);
        $message->update(['email_id' => null, 'handed_at' => null, 'resend' => false]);

        return null;
    }

    private function first(User $owner, ConnectedAccount $mailbox, string $address, PreparedStep $prepared, ?CarbonImmutable $at): Email
    {
        $copies = $this->copies->execute($owner, $prepared);
        try {
            return $this->send->execute($owner, [
                'connected_account_id' => $mailbox->id, 'subject' => $prepared->subject, 'body_html' => $prepared->body, ...$copies,
                'to' => [['email' => $address, 'name' => null]], 'in_reply_to_email_id' => $prepared->replyTo, 'creation_source' => EmailCreationSource::SEQUENCE,
                'priority' => EmailPriority::BULK, 'scheduled_for' => $at,
            ]);
        } catch (Throwable $error) {
            $this->files->deleteCopiedFiles($copies['attachments']);

            throw $error;
        }
    }

    // The provider is called for a message that never left or that it refused, so that one carries the current
    // text. A message whose outcome is unknown goes back unchanged, because it may only be looked up.
    private function again(User $owner, Email $email, SequenceMessage $message, PreparedStep $prepared, string $address, ?CarbonImmutable $at): Email
    {
        throw_unless(in_array($email->status, [EmailStatus::CANCELLED, EmailStatus::FAILED], true), ExecutionRefused::class, AutomationHold::UNCERTAIN);
        if ($message->handed_at === null || $message->resend) {
            $email->forceFill(['subject' => $prepared->subject, ...$this->conversation->headers($prepared) ?? [], 'snippet' => mb_substr(PlainText::fromHtml($prepared->body), 0, 255)]);
            $this->refill($owner, $email, $prepared);
            $email->participants()->whereIn('role', ['to', 'cc', 'bcc'])->delete();
            $email->participants()->create(['email_address' => $address, 'name' => null, 'role' => 'to']);
        }
        $email->forceFill(['status' => EmailStatus::QUEUED, 'last_error' => null, 'scheduled_for' => $at])->save();

        return $email;
    }

    private function refill(User $owner, Email $email, PreparedStep $prepared): void
    {
        $old = array_values(array_filter($email->attachments()->pluck('storage_path')->all(), is_string(...)));
        $copies = $this->copies->execute($owner, $prepared);
        $content = $this->images->embed($owner, $prepared->body, $copies['attachments'], $copies['attachment_file_names']);
        $email->attachments()->delete();
        $this->attach->execute($email, $content['attachments'], $content['attachment_file_names'], $content['attachment_attributes']);
        $email->forceFill(['has_attachments' => $prepared->attachments !== []]);
        $email->body()->update(['body_html' => $content['body_html'], 'body_text' => PlainText::paragraphsFromHtml($prepared->body)]);
        DB::afterCommit(fn () => $this->files->deleteCopiedFiles($old));
    }
}
