<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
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
use Relaticle\EmailIntegration\Exceptions\MailMessageUnresolved;
use Relaticle\EmailIntegration\Jobs\Concerns\ReleasesOnProviderRateLimit;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\InboundCoverage;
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

        /**
         * Provider drafts are unsent. Gmail drafts carry DRAFT and not SENT, so
         * fetchMessage() classifies them as inbound. Skip them here rather than
         * in a provider service so it covers Gmail and Microsoft, and both the
         * initial backfill and incremental syncs. Otherwise they store as SYNCED
         * with the account's sharing default, and teammates can read them
         * through linked CRM records.
         **/
        if ($fetched->folder === EmailFolder::Drafts) {
            InboundCoverage::stored($this->connectedAccount, $this->messageId);

            return;
        }

        // Newsletters, notifications and social mail stay out of the CRM. The Gmail
        // listing query filters them on the first import, incremental history does not.
        if ($fetched->isBulkMail) {
            InboundCoverage::stored($this->connectedAccount, $this->messageId);

            return;
        }

        // Honour the account's inbox/sent toggles. Gated here rather than in a
        // provider service so it covers Gmail and Microsoft, and both the initial
        // backfill and incremental syncs, in one place. Re-read from the DB on
        // unserialize (SerializesModels), so a toggle change before this job runs
        // takes effect.
        if (! $this->connectedAccount->syncsDirection($fetched->direction)) {
            return;
        }

        $action->execute($this->connectedAccount, $fetched);
        InboundCoverage::stored($this->connectedAccount, $this->messageId);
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
                    : InboundCoverage::stored($this->connectedAccount, $this->messageId);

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
