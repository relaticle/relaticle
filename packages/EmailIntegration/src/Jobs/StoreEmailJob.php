<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Jobs;

use App\Support\EmailAddress;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\Middleware\Skip;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Config;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Exceptions\MailMessageUnresolved;
use Relaticle\EmailIntegration\Jobs\Concerns\ReleasesOnProviderRateLimit;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\EmailIntegration\Services\SyncItemFailures;
use Throwable;

#[DeleteWhenMissingModels]
#[MaxExceptions(3)]
#[Queue('emails-sync')]
#[UniqueFor(3600)]
final class StoreEmailJob implements ShouldBeUnique, ShouldQueue
{
    use Batchable, Queueable, ReleasesOnProviderRateLimit;

    /** @var array<int, int> Spaced retry delays so transient 429/5xx don't hammer the provider. */
    public array $backoff;

    public function __construct(
        public readonly ConnectedAccount $connectedAccount,
        public readonly string $messageId,
    ) {
        $this->backoff = $this->resolveStoreBackoff();
    }

    /**
     * @return list<int>
     */
    private function resolveStoreBackoff(): array
    {
        $configured = Config::array('email-integration.sync.store_backoff');

        if ($configured === []) {
            return [60, 300, 900];
        }

        return array_values(array_map(
            static fn (mixed $seconds): int => (int) $seconds,
            $configured,
        ));
    }

    public function retryUntil(): CarbonImmutable
    {
        return now()->addDay();
    }

    /**
     * Unique key prevents duplicate jobs for the same account + message from
     * being queued simultaneously (e.g. overlapping incremental syncs).
     */
    public function uniqueId(): string
    {
        return "store-email-{$this->connectedAccount->getKey()}-{$this->messageId}";
    }

    /**
     * @return list<Skip|WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            Skip::when($this->connectedAccount->trashed()),
            new WithoutOverlapping($this->uniqueId())
                ->releaseAfter(15)
                ->expireAfter(300),
        ];
    }

    /**
     * @throws Throwable
     */
    public function handle(
        MailServiceFactoryInterface $mailFactory,
        StoreEmailAction $action,
    ): void {
        if ($this->batch()?->cancelled()) {
            return;
        }

        /**
         * Last-line-of-defense dedup: the sync job filters by ID before dispatching,
         * but two syncs can race and both dispatch this job before either stores.
         * This check is cheap (one indexed query) and happens before the API call.
         **/
        if ($this->doesItAlreadyExists()) {
            InboundCoverage::stored($this->connectedAccount, $this->messageId);

            return;
        }

        $fetched = $this->fetch($mailFactory);

        if (! $fetched instanceof FetchedEmailData) {
            return;
        }

        if ($this->leavesOut($fetched)) {
            InboundCoverage::leftOut($this->connectedAccount, $this->messageId);

            return;
        }

        $action->execute($this->connectedAccount, $fetched);
        InboundCoverage::stored($this->connectedAccount, $this->messageId);
    }

    // Checked here and not in a provider service, so it covers Gmail and Microsoft, first import and later syncs.
    // Gmail drafts arrive as inbound: storing one would show teammates unsent mail.
    private function leavesOut(FetchedEmailData $fetched): bool
    {
        return $fetched->folder === EmailFolder::Drafts
            || ($fetched->isBulkMail && ! $this->answersSentMail($fetched))
            || ! $this->connectedAccount->syncsDirection($fetched->direction);
    }

    // Providers file some personal replies as bulk. Graph gives a sent message its real conversation
    // only on the next sync, so until then the person it was sent to decides.
    private function answersSentMail(FetchedEmailData $fetched): bool
    {
        $sender = collect($fetched->participants)->firstWhere('role', EmailParticipantRole::FROM->value)['email_address'] ?? '';

        return Email::query()->sent()
            ->where('connected_account_id', $this->connectedAccount->getKey())
            ->where('sent_at', '<', $fetched->sentAt)
            ->where(static fn (Builder $mail): Builder => $mail
                ->where('thread_id', $fetched->threadId)
                ->orWhere(static fn (Builder $pending): Builder => $pending
                    ->where('thread_id', 'like', MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'%')
                    ->whereHas('participants', static fn (Builder $to): Builder => $to
                        ->where('role', EmailParticipantRole::TO)
                        ->whereRaw('lower(email_address) = ?', [EmailAddress::canonicalize($sender)]))))
            ->exists();
    }

    /**
     * @throws Throwable
     */
    private function fetch(MailServiceFactoryInterface $mailFactory): ?FetchedEmailData
    {
        $accountId = (string) $this->connectedAccount->getKey();

        if ($this->releaseIfProviderCoolingDown($accountId)) {
            return null;
        }

        try {
            return $mailFactory->make($this->connectedAccount)->fetchMessage($this->messageId);
        } catch (Throwable $exception) {
            if ($this->releaseIfProviderRateLimited($accountId, $exception) || $this->releaseIfProviderUnavailable($accountId, $exception)) {
                return null;
            }

            // Permanently deleted between list and fetch. Retrying a 404 fails
            // the batch and parks the mailbox as ERROR, stopping later imports.
            if ($this->isMissingProviderMessage($exception)) {
                $exception instanceof MailMessageUnresolved
                    ? InboundCoverage::gap($this->connectedAccount, InboundCoverage::UNRESOLVED_ITEMS, [$this->messageId])
                    : InboundCoverage::leftOut($this->connectedAccount, $this->messageId);

                return null;
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        SyncItemFailures::record($this->connectedAccount, self::class, $this->messageId);
        InboundCoverage::gap($this->connectedAccount, InboundCoverage::FAILED_ITEMS, [$this->messageId]);
    }

    private function doesItAlreadyExists(): bool
    {
        return Email::query()
            ->where('connected_account_id', $this->connectedAccount->getKey())
            ->where('provider_message_id', $this->messageId)
            ->exists();
    }

    private function isMissingProviderMessage(Throwable $exception): bool
    {
        $current = $exception;

        while ($current instanceof Throwable) {
            if ($current instanceof RequestException) {
                return $current->response->status() === 404;
            }

            $code = $current->getCode();

            if (is_int($code) && $code === 404) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }
}
