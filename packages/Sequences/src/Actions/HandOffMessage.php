<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Queries\ConversationQuery;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\SendingSlotQuery;
use Relaticle\Sequences\Timing\StepSchedule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class HandOffMessage
{
    public function __construct(
        private CheckDelivery $check,
        private PrepareStep $prepare,
        private PlanTermsQuery $terms,
        private StepSchedule $schedule,
        private SendingSlotQuery $slots,
        private ConversationQuery $conversation,
        private AdvanceRun $advance,
    ) {}

    // The last look before the provider call. The caller holds the address key and the run and message rows,
    // and the claim locks the email. Null means the provider is not called.
    /** @param  Closure(): ?Email  $claim */
    public function execute(Enrollment $enrollment, SequenceMessage $message, Closure $claim): ?Email
    {
        $email = Email::query()->withoutGlobalScope(ActiveAccountScope::class)->lockForUpdate()->find($message->email_id);
        if (! $email instanceof Email || $email->status === EmailStatus::SENT) {
            return $claim();
        }
        // An earlier attempt was handed over and its outcome is unknown, so this one may only ask the provider.
        if ($message->handed_at !== null && ! $message->resend) {
            return $claim();
        }
        // A message that is back in review, or was taken back, keeps its state. Only this email is stopped.
        if (! $message->inOutbox()) {
            $email->update(['status' => EmailStatus::CANCELLED]);

            return null;
        }
        if (! $enrollment->awaits($message->step_id, SequenceMessage::OUTBOX)) {
            return $this->cancel($message, $email);
        }

        $now = now();
        $window = $this->schedule->window($now, $enrollment->definition());
        if (! $window->equalTo($now)) {
            return $this->later($enrollment, $message, $email, $window);
        }
        $refusal = $this->refusal($enrollment, $message, $email->connected_account_id);
        if ($refusal instanceof CarbonImmutable) {
            return $this->later($enrollment, $message, $email, $refusal);
        }
        if ($refusal === null && ! $this->carries($enrollment, $message, $email)) {
            $refusal = '';
        }
        if ($refusal !== null) {
            $this->cancel($message, $email);
            $enrollment->run->defer(SequenceMessage::OUTBOX, $now);
            if ($refusal !== '') {
                $this->advance->execute($enrollment->run, $message->step_id, $refusal, 'blocked', $now, null);
            }

            return null;
        }

        if ($this->slots->crowded($email->connected_account_id, $email->id)) {
            return $this->later($enrollment, $message, $email, $now);
        }

        $claimed = $claim();
        if ($claimed?->status === EmailStatus::SENDING) {
            // A refused message is looked up first, and is handed over only when that lookup lets it be sent again.
            $message->update(['state' => SequenceMessage::SENDING, 'handed_at' => $message->resend ? $message->handed_at : $now]);
        }

        return $claimed;
    }

    /** @return CarbonImmutable|string|null a later time to look again, the event that holds the run ('' to prepare again), or null to go */
    private function refusal(Enrollment $enrollment, SequenceMessage $message, string $mailboxId): CarbonImmutable|string|null
    {
        $workspace = Workspace::query()->findOrFail($enrollment->workspace_id);
        $owner = User::query()->memberOf($workspace)->find($enrollment->owner_id);
        if (! $owner instanceof User) {
            return AutomationHold::eventKey('owner');
        }
        $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
        Auth::guard('web')->setUser($owner);
        try {
            $this->check->execute($enrollment, $message->step_id);
        } catch (DeliveryWaiting) {
            return now()->addMinutes(DeliveryWaiting::RECHECK_MINUTES);
        } catch (ExecutionRefused $error) {
            return AutomationHold::eventKey($error->reason);
        }

        try {
            $prepared = $this->prepare->execute($owner, $enrollment, $message->step_id);
        } catch (DeliveryWaiting $wait) {
            return $wait->recheckAt();
        } catch (AuthorizationException|ValidationException|HttpExceptionInterface) {
            return 'blocked:access:'.Str::ulid();
        }
        if ($prepared->held()) {
            return $prepared->blockKey();
        }
        $step = collect($enrollment->definition()->steps)->firstWhere('id', $message->step_id);
        $sender = $this->terms->mailbox($workspace->id, $owner->id, $enrollment->connected_account_id)?->id;
        $current = $sender === $mailboxId && $message->revision === SequenceMessage::revisionOf($prepared, $mailboxId, (string) $enrollment->address);

        return $current && ($step instanceof Step && $step->mode === 'automatic' || $message->approved_at !== null) ? null : '';
    }

    // The second look at the text: the stored email itself is the message that was prepared and, for a draft, approved.
    private function carries(Enrollment $enrollment, SequenceMessage $message, Email $email): bool
    {
        $prepared = PreparedStep::fromArray($message->step_id, Enrollment::query()->whereKey($enrollment->id)->value('prepared')[$message->step_id] ?? []);
        $recipients = $email->participants()->whereIn('role', ['to', 'cc', 'bcc'])->get();
        $body = (string) $email->body()->value('body_html');

        return $prepared->ending !== '' && $this->conversation->carries($email, $prepared) && $recipients->count() === 1 && $recipients[0]->role === EmailParticipantRole::TO && $recipients[0]->email_address === $enrollment->address
            && $email->subject === $prepared->subject && $prepared->isBody($body) && $this->hasFiles($email, $prepared, $body);
    }

    // Every file of the step and every image of the text is there with its content, or the email goes back to be written again.
    private function hasFiles(Email $email, PreparedStep $prepared, string $body): bool
    {
        [$images, $files] = $email->attachments()->get()->partition(static fn (EmailAttachment $file): bool => $file->is_inline);
        $disk = Storage::disk(EmailAttachment::disk());
        preg_match_all('/\bsrc="cid:([^"]+)"/', $body, $embedded);

        return $files->pluck('filename')->sort()->values()->all() === collect($prepared->attachments)->pluck('name')->sort()->values()->all()
            && array_diff($embedded[1], $images->pluck('content_id')->all()) === []
            && $images->concat($files)->every(static fn (EmailAttachment $file): bool => $file->storage_path !== null && $disk->exists($file->storage_path));
    }

    private function cancel(SequenceMessage $message, Email $email): null
    {
        $message->update(['state' => SequenceMessage::CANCELLED, 'approved_by' => null, 'approved_at' => null, 'resend' => $message->resend && $message->handed_at === null]);
        $email->update(['status' => EmailStatus::CANCELLED]);

        return null;
    }

    // Mail that goes back takes a new slot, because its old one may be over or belong to another message by then.
    private function later(Enrollment $enrollment, SequenceMessage $message, Email $email, CarbonImmutable $at): null
    {
        $mailbox = ConnectedAccount::query()->find($email->connected_account_id);
        $message->update(['state' => SequenceMessage::QUEUED]);
        $email->update(['status' => EmailStatus::QUEUED, 'scheduled_for' => $mailbox instanceof ConnectedAccount
            ? $this->slots->next($mailbox, $enrollment->definition(), $at, $email->id) : $at]);

        return null;
    }
}
