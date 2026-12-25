<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Delivery;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Actions\MarkEmailsSendFailedAction;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Exceptions\LinkedMailRefused;
use Relaticle\EmailIntegration\Exceptions\SendNotStarted;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\EmailIntegration\Services\ProviderRateLimit;
use Relaticle\Sequences\Actions\ActAsSystem;
use Relaticle\Sequences\Actions\HandOffMessage;
use Relaticle\Sequences\Actions\LockAddress;
use Relaticle\Sequences\Actions\RecordDelivery;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;
use Throwable;

final readonly class SequenceMail implements LinkedMail
{
    public const int GAP_MINUTES = 5;

    public const int DAILY_LIMIT = 200;

    public function __construct(
        private ActAsSystem $system,
        private LockAddress $address,
        private HandOffMessage $handOff,
        private RecordDelivery $record,
    ) {}

    public function reviewUrl(Email $email): ?string
    {
        $row = $this->enrollment($email);

        return $row instanceof Enrollment
            ? EditSequence::getUrl(['sequenceId' => $row->sequence_id, 'enrollment' => $row->id, 'tab' => 'recipients'], tenant: Workspace::query()->find($row->workspace_id))
            : null;
    }

    public function unsubscribeUrl(Email $email): ?string
    {
        $row = $this->enrollment($email);
        if (! $row instanceof Enrollment || $row->address === null) {
            return null;
        }

        return UnsubscribeLink::for(Workspace::query()->findOrFail($row->workspace_id), $row->address);
    }

    public function handoff(string $emailId, Closure $claim): ?Email
    {
        $unlinked = fn (): ?Email => $this->orphan($emailId) ? $this->stopped($emailId) : $claim();

        return $this->locked($emailId, $unlinked, fn (Enrollment $row, SequenceMessage $message): ?Email => $this->handOff->execute($row, $message, $claim));
    }

    public function changing(string $emailId, EmailStatus $to, Closure $apply): mixed
    {
        $unlinked = function () use ($emailId, $to, $apply): mixed {
            throw_if($to === EmailStatus::QUEUED && $this->orphan($emailId), LinkedMailRefused::class, __('sequences::delivery.orphan_refused'));

            return $apply();
        };

        return $this->locked($emailId, $unlinked, function (Enrollment $row, SequenceMessage $message) use ($to, $apply): mixed {
            // A handed-over message with no answer may be with the provider, so its email is looked up, never taken back.
            throw_if($to === EmailStatus::CANCELLED && $message->handed_at !== null && ! $message->resend, LinkedMailRefused::class, __('sequences::delivery.cancel_refused'));
            $retries = in_array($message->state, [SequenceMessage::FAILED, SequenceMessage::UNCERTAIN], true);
            throw_if($to === EmailStatus::QUEUED && ! $retries, LinkedMailRefused::class, __('sequences::delivery.retry_refused'));
            $result = $apply();
            $this->record->execute($row, $message);

            return $result;
        });
    }

    // Sequence mail that no message names was let go of by its message. It never leaves and is never queued again.
    private function orphan(string $emailId): bool
    {
        return Email::query()->withoutGlobalScope(ActiveAccountScope::class)->whereKey($emailId)->where('creation_source', EmailCreationSource::SEQUENCE)->exists();
    }

    private function stopped(string $emailId): null
    {
        Email::query()->withoutGlobalScope(ActiveAccountScope::class)->whereKey($emailId)
            ->whereIn('status', [EmailStatus::QUEUED, EmailStatus::SENDING])->update(['status' => EmailStatus::CANCELLED]);

        return null;
    }

    // A lookup that finds nothing is no proof the message did not leave, so only a known refusal
    // or the owner's own choice lets the provider be called again.
    public function resend(Email $email): bool
    {
        return $this->locked($email->id, static fn (): bool => true, static function (Enrollment $row, SequenceMessage $message) use ($email): bool {
            if ($message->resend) {
                $message->update(['resend' => false, 'handed_at' => now()]);

                return true;
            }
            resolve(MarkEmailsSendFailedAction::class)->execute(collect([$email]), __('sequences::authority.uncertain_error'));

            return false;
        });
    }

    // A message that is known not to have left has no handover, so it stays known through a pause or an exit.
    // An attempt that never started says nothing about the attempts before it.
    public function threw(Email $email, Throwable $error): void
    {
        if (ProviderRateLimit::refused($error) || ($error instanceof SendNotStarted && $email->attempts === 1)) {
            SequenceMessage::query()->withoutGlobalScope(WorkspaceScope::class)->where('email_id', $email->id)->update(['resend' => true, 'handed_at' => null]);
        }
    }

    private function enrollment(Email $email): ?Enrollment
    {
        $message = $email->creation_source === EmailCreationSource::SEQUENCE ? $this->message($email->id) : null;

        return $message instanceof SequenceMessage
            ? Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $message->workspace_id)->where('run_id', $message->run_id)->first()
            : null;
    }

    private function message(string $emailId): ?SequenceMessage
    {
        return SequenceMessage::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where(static fn (Builder $query): Builder => $query->where('email_id', $emailId)->orWhere('draft_id', $emailId))->first();
    }

    // The order is address, run, message, email: the same in a due step, an approval, an exit and here.
    /**
     * @template T
     *
     * @param  Closure(): T  $unlinked
     * @param  Closure(Enrollment, SequenceMessage): T  $work
     * @return T
     */
    private function locked(string $emailId, Closure $unlinked, Closure $work): mixed
    {
        $message = SequenceMessage::query()->withoutGlobalScope(WorkspaceScope::class)->where('email_id', $emailId)->first();
        $workspace = $message instanceof SequenceMessage ? Workspace::query()->find($message->workspace_id) : null;
        if (! $message instanceof SequenceMessage || ! $workspace instanceof Workspace) {
            return $unlinked();
        }

        $result = null;
        $this->system->execute($workspace, function () use ($workspace, $message, $work, &$result): void {
            $address = Enrollment::query()->where('run_id', $message->run_id)->value('address');
            $result = $this->address->execute($workspace->id, $address, static fn (): mixed => DB::transaction(static function () use ($message, $work): mixed {
                $row = Enrollment::query()->where('run_id', $message->run_id)->lockForUpdate()->firstOrFail();
                $row->setRelation('run', $row->run()->lockForUpdate()->firstOrFail());

                return $work($row, SequenceMessage::query()->lockForUpdate()->findOrFail($message->id));
            }));
        });

        return $result;
    }
}
