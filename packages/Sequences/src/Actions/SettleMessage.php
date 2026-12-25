<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;

final readonly class SettleMessage
{
    public const string SENT = 'sent';

    public const string RESEND = 'resend';

    public function __construct(private LockAddress $address, private QueueMessage $queue, private RecordDelivery $record, private LinkEmailAction $link) {}

    // Only the owner, who can look in the Sent folder, says that an unconfirmed message left or sends it again.
    public function execute(User $owner, SequenceMessage $message, string $choice, ?CarbonImmutable $sentAt = null): void
    {
        $workspace = $owner->currentWorkspace;
        $actor = $workspace === null ? null : User::query()->memberOf($workspace)->find($owner->id);
        abort_unless($actor instanceof User && $workspace->id === $message->workspace_id, 403);
        $actor->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
        abort_unless($actor->can('create', Task::class) && in_array($choice, [self::SENT, self::RESEND], true), 403);
        $address = Enrollment::query()->visibleTo($actor)->where('run_id', $message->run_id)->value('address');

        $sent = $this->address->execute($workspace->id, $address, fn (): ?Email => DB::transaction(function () use ($actor, $message, $choice, $sentAt): ?Email {
            $row = Enrollment::query()->visibleTo($actor)->where('run_id', $message->run_id)->lockForUpdate()->firstOrFail();
            abort_unless($row->owner_id === $actor->id, 403);
            $row->setRelation('run', $row->run()->lockForUpdate()->firstOrFail());
            $locked = SequenceMessage::query()->lockForUpdate()->findOrFail($message->id);
            $email = Email::query()->withoutGlobalScope(ActiveAccountScope::class)->lockForUpdate()->find($locked->email_id);
            $waiting = $locked->canBeSettled() && ! in_array($email?->status, [EmailStatus::QUEUED, EmailStatus::SENDING, EmailStatus::SENT], true) && $row->ended_at === null
                && $row->run->step_id === $locked->step_id && $row->automationHold() === AutomationHold::UNCERTAIN;
            if (! $waiting) {
                throw ValidationException::withMessages(['message' => __('sequences::delivery.settle_stale')]);
            }

            return $choice === self::SENT ? $this->sent($actor, $row, $locked, $email, $sentAt) : $this->again($actor, $row, $locked);
        }));

        if ($sent instanceof Email) {
            $this->link->execute($sent);
        }
    }

    private function sent(User $actor, Enrollment $row, SequenceMessage $message, ?Email $email, ?CarbonImmutable $sentAt): Email
    {
        if (! $email instanceof Email) {
            throw ValidationException::withMessages(['message' => __('sequences::delivery.sent_gone')]);
        }
        if (! $sentAt instanceof CarbonImmutable || $sentAt->isFuture()) {
            throw ValidationException::withMessages(['message' => __('sequences::delivery.sent_invalid')]);
        }
        $email->forceFill(['status' => EmailStatus::SENT, 'sent_at' => $sentAt->utc(), 'last_error' => null])->save();
        $this->record->execute($row, $message, $actor->id);

        return $email;
    }

    private function again(User $actor, Enrollment $row, SequenceMessage $message): null
    {
        $message->update(['resend' => true]);
        [$until, $reason] = [SequenceMessage::recheckAt(), SequenceMessage::OUTBOX];
        try {
            $this->queue->execute($row, $message->step_id);
        } catch (DeliveryWaiting $wait) {
            [$until, $reason] = [$wait->recheckAt(), $wait->reason];
        } catch (ExecutionRefused) {
            throw ValidationException::withMessages(['message' => __('sequences::delivery.resend_refused')]);
        }
        $row->run->transition('waiting', $until, Run::WAIT.$reason);
        $row->run->events()->create([
            'workspace_id' => $row->workspace_id, 'step_id' => $message->step_id, 'event_key' => "resend:$message->id:".Str::ulid(),
            'actor_id' => $actor->id, 'source' => CurrentSource::get()->value, 'reason' => 'resend', 'occurred_at' => now(),
        ]);

        return null;
    }
}
