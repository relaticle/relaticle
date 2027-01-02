<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Console\Commands;

use App\Enums\BillingStatus;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;
use Relaticle\EmailIntegration\Actions\MarkEmailsSendFailedAction;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailPriority;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;

#[Description('Release due queued emails subject to per-account rate limits.')]
#[Signature('email:dispatch-outbox')]
final class DispatchOutboxCommand extends Command
{
    public function handle(MarkEmailsSendFailedAction $markFailed): int
    {
        $defaultHourly = Config::integer('email-integration.outbox.defaults.hourly_send_limit');
        $defaultDaily = Config::integer('email-integration.outbox.defaults.daily_send_limit');

        $this->reclaimStuckSending();

        if (BillingStatus::billingEnabled()) {
            rescue(fn () => $this->failDueMail(
                $markFailed,
                fn (Builder $emails): Builder => $emails->whereDoesntHave('workspace', fn (Builder $workspace): Builder => $workspace->withHostedAccess()),
                __('filament/notifications/email-send-failed.reasons.workspace_paused'),
            ));
        }

        rescue(fn () => $this->failDueMail(
            $markFailed,
            fn (Builder $emails): Builder => $emails->whereDoesntHave('connectedAccount', fn (Builder $account): Builder => $account->sendable()),
            __('filament/notifications/email-send-failed.reasons.mailbox_needs_reconnect'),
        ));

        ConnectedAccount::query()
            ->sendable()
            ->inWorkspaceWithHostedAccess()
            ->whereHas('outgoingEmails', fn (Builder $emailQuery): Builder => $emailQuery
                ->where('status', EmailStatus::QUEUED)
                ->where(fn (Builder $dueQuery): Builder => $dueQuery->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now()))
            )
            ->each(function (ConnectedAccount $account) use ($defaultHourly, $defaultDaily): void {
                $this->dispatchForAccount($account, $defaultHourly, $defaultDaily);
            });

        return self::SUCCESS;
    }

    /**
     * @param  Closure(Builder<Email>): Builder<Email>  $unsendable
     */
    private function failDueMail(MarkEmailsSendFailedAction $markFailed, Closure $unsendable, string $reason): void
    {
        $unsendable(Email::query()
            ->withoutGlobalScope(ActiveAccountScope::class)
            ->where('status', EmailStatus::QUEUED)
            ->where(fn (Builder $dueQuery): Builder => $dueQuery->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now())))
            ->with(['user', 'workspace.subscriptions', 'connectedAccount'])
            ->chunkById(100, fn (Collection $emails) => $markFailed->execute($emails->toBase(), $reason));
    }

    /**
     * Return emails stuck in SENDING (their worker died before failed() ran) back to
     * QUEUED so they can be re-dispatched. Only rows with no provider_message_id are
     * touched: once the provider has accepted, the message is delivered and must not
     * be re-sent. `attempts` is left intact so EmailSendingService's reconciliation
     * lookup still fires and catches any send that completed but never persisted.
     */
    private function reclaimStuckSending(): void
    {
        $threshold = now()->subMinutes(
            Config::integer('email-integration.outbox.reclaim_sending_after_minutes')
        );

        Email::query()
            ->withoutGlobalScope(ActiveAccountScope::class)
            ->where('status', EmailStatus::SENDING)
            ->whereNull('provider_message_id')
            ->where('updated_at', '<', $threshold)
            ->update(['status' => EmailStatus::QUEUED]);
    }

    private function dispatchForAccount(ConnectedAccount $account, int $defaultHourly, int $defaultDaily): void
    {
        // A limit the owner typed in is a total for all mail. The defaults only pace mail, so there
        // mail a person sends is not held back by what a sequence sent.
        $capacity = fn (bool $people): int => max(0, min(
            ($account->hourly_send_limit ?? $defaultHourly) - $this->taken($account, now()->subHour(), $people && $account->hourly_send_limit === null),
            ($account->daily_send_limit ?? $defaultDaily) - $this->taken($account, now()->subDay(), $people && $account->daily_send_limit === null),
        ));

        $personal = $this->due($account, fn (Builder $emails): Builder => $emails->whereNot('creation_source', EmailCreationSource::SEQUENCE), $capacity(true));
        $sequence = $this->due($account, fn (Builder $emails): Builder => $emails->where('creation_source', EmailCreationSource::SEQUENCE), max(0, $capacity(false) - $personal->count()));

        foreach ($personal->concat($sequence) as $email) {
            $claimed = Email::query()
                ->whereKey($email->getKey())
                ->where('status', EmailStatus::QUEUED)
                ->update(['status' => EmailStatus::SENDING]);

            if ($claimed === 0) {
                continue;
            }

            $queueName = ($email->priority ?? EmailPriority::BULK)->queueName();
            dispatch(new SendEmailJob($email->getKey()))->onQueue($queueName);
        }
    }

    /**
     * Mail that left since the given moment, and mail already claimed by this or an earlier run.
     * Claimed mail counts before it reaches SENT, so overlapping runs cannot overshoot a limit.
     */
    private function taken(ConnectedAccount $account, CarbonInterface $since, bool $peopleOnly): int
    {
        return Email::query()
            ->where('connected_account_id', $account->getKey())
            ->where('direction', EmailDirection::OUTBOUND)
            ->when($peopleOnly, fn (Builder $emails): Builder => $emails->whereNot('creation_source', EmailCreationSource::SEQUENCE))
            ->where(fn (Builder $emails): Builder => $emails
                ->where('status', EmailStatus::SENDING)
                ->orWhere(fn (Builder $sent): Builder => $sent->where('status', EmailStatus::SENT)->where('sent_at', '>=', $since)))
            ->count();
    }

    /**
     * @param  Closure(Builder<Email>): Builder<Email>  $kind
     * @return Collection<int, Email>
     */
    private function due(ConnectedAccount $account, Closure $kind, int $limit): Collection
    {
        return $kind(Email::query())
            ->where('connected_account_id', $account->getKey())
            ->where('status', EmailStatus::QUEUED)
            ->where(fn (Builder $dueQuery): Builder => $dueQuery->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now()))
            ->orderByRaw("CASE priority WHEN 'priority' THEN 0 ELSE 1 END")
            ->orderByRaw('scheduled_for IS NULL DESC')
            ->orderBy('scheduled_for')
            ->oldest()
            ->limit($limit)
            ->get();
    }
}
