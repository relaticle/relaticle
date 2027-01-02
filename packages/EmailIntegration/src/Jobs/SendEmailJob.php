<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Jobs;

use App\Enums\WorkspaceCapability;
use App\Queries\Tokens\LiveAgentCredentialsQuery;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Actions\MarkEmailsSendFailedAction;
use Relaticle\EmailIntegration\Actions\SyncEmailBatchCountersAction;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\Concerns\DetectsAuthErrors;
use Relaticle\EmailIntegration\Jobs\Concerns\ReleasesOnProviderRateLimit;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\EmailIntegration\Services\EmailSendingService;
use Throwable;

#[Backoff(30)]
#[Timeout(self::TIMEOUT_SECONDS)]
#[Tries(3)]
final class SendEmailJob implements ShouldQueue
{
    use DetectsAuthErrors;
    use Queueable;
    use ReleasesOnProviderRateLimit;

    private const int TIMEOUT_SECONDS = 120;

    public function __construct(
        public readonly string $emailId,
    ) {}

    /**
     * @return list<WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            new WithoutOverlapping($this->emailId)
                ->dontRelease()
                ->expireAfter(self::TIMEOUT_SECONDS + 60),
        ];
    }

    public function handle(EmailSendingService $sendingService, LinkEmailAction $linkEmailAction): void
    {
        $lock = Cache::lock($this->deliveryLockKey(), self::TIMEOUT_SECONDS + 60);

        if (! $lock->get()) {
            return;
        }

        try {
            $this->deliver($sendingService, $linkEmailAction);
        } finally {
            $lock->release();
        }
    }

    private function deliveryLockKey(): string
    {
        return 'send-email:'.$this->emailId;
    }

    private function deliver(EmailSendingService $sendingService, LinkEmailAction $linkEmailAction): void
    {
        $email = $this->claimedEmail();

        if (! $email instanceof Email) {
            $existing = Email::query()->withoutGlobalScope(ActiveAccountScope::class)->find($this->emailId);
            $this->syncBatchCounters($existing?->batch_id);

            return;
        }

        if ($email->status !== EmailStatus::SENT) {
            try {
                $email = $sendingService->send($email);
            } catch (Throwable $exception) {
                if ($this->releaseIfProviderRateLimited((string) $email->connected_account_id, $exception)) {
                    return;
                }

                throw $exception;
            }

            $this->syncBatchCounters($email->batch_id);
        }

        if ($email->status !== EmailStatus::SENT) {
            return;
        }

        $linkEmailAction->execute($email);

        $this->syncBatchCounters($email->batch_id);
    }

    private function claimedEmail(): ?Email
    {
        return resolve(LinkedMail::class)->handoff($this->emailId, fn (): ?Email => DB::transaction(function (): ?Email {
            /** @var Email|null $lockedEmail */
            $lockedEmail = Email::query()->withoutGlobalScope(ActiveAccountScope::class)->lockForUpdate()->find($this->emailId);

            if ($lockedEmail === null) {
                return null;
            }

            if ($lockedEmail->status === EmailStatus::SENT) {
                return $lockedEmail;
            }

            // Accept any non-terminal state. The dispatcher claims QUEUED → SENDING
            // before enqueuing, so first attempts arrive here as SENDING; Laravel
            // retries of the same job also arrive as SENDING.
            if (! in_array($lockedEmail->status, [EmailStatus::QUEUED, EmailStatus::SENDING], true)) {
                return null;
            }

            if ($lockedEmail->connectedAccount?->isSendable() !== true) {
                resolve(MarkEmailsSendFailedAction::class)->execute(
                    collect([$lockedEmail]),
                    __('filament/notifications/email-send-failed.reasons.mailbox_needs_reconnect'),
                );

                return null;
            }

            $agentRefusal = $this->agentRefusal($lockedEmail);

            if ($agentRefusal !== null) {
                resolve(MarkEmailsSendFailedAction::class)->execute(collect([$lockedEmail]), $agentRefusal);

                return null;
            }

            $lockedEmail->update([
                'status' => EmailStatus::SENDING,
                'attempts' => $lockedEmail->attempts + 1,
            ]);

            return $lockedEmail;
        }));
    }

    private function agentRefusal(Email $email): ?string
    {
        if ($email->oauth_client_id === null && $email->personal_access_token_id === null) {
            return null;
        }

        $credentials = resolve(LiveAgentCredentialsQuery::class);

        if (! $credentials->isLive((string) $email->user_id, $email->oauth_client_id, $email->personal_access_token_id)) {
            return __('filament/notifications/email-send-failed.reasons.agent_connection_revoked');
        }

        if (! $credentials->personalAccessTokenCanSend($email->personal_access_token_id)) {
            return __('filament/notifications/email-send-failed.reasons.agent_send_permission_removed');
        }

        if ($email->user?->hasWorkspaceCapability($email->workspace_id, WorkspaceCapability::EmailAgentSend) !== true) {
            return __('filament/notifications/email-send-failed.reasons.agent_send_not_allowed');
        }

        return null;
    }

    public function failed(Throwable $exception): void
    {
        Log::error('SendEmailJob failed', [
            'email_id' => $this->emailId,
            'exception' => $exception,
        ]);

        /** @var Email|null $email */
        $email = Email::query()->withoutGlobalScope(ActiveAccountScope::class)->find($this->emailId);

        if ($email === null) {
            return;
        }

        resolve(MarkEmailsSendFailedAction::class)->execute(
            collect([$email]),
            match (true) {
                $this->isAuthError($exception) => __('filament/notifications/email-send-failed.reasons.mailbox_needs_reconnect'),
                // Google and Microsoft answer with JSON that holds one sentence for the sender.
                $exception instanceof GoogleServiceException => $exception->getErrors()[0]['message'] ?? $exception->getMessage(),
                $exception instanceof RequestException => $exception->response->json('error.message') ?? $exception->getMessage(),
                default => $exception::class.': '.$exception->getMessage(),
            },
        );
    }

    private function syncBatchCounters(?string $batchId): void
    {
        resolve(SyncEmailBatchCountersAction::class)->execute($batchId);
    }
}
