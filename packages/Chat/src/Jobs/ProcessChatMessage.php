<?php

declare(strict_types=1);

namespace Relaticle\Chat\Jobs;

use App\Actions\Onboarding\StartDataArrivedTurn;
use App\Contracts\Entitlements;
use App\Features\SetupConversation;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Locales;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Exceptions\FailoverableException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\ToolCall as ToolCallData;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Actions\RecordNextSteps;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Data\SetupOption;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Enums\EmailReach;
use Relaticle\Chat\Enums\MessageOrigin;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Enums\RefundCause;
use Relaticle\Chat\Enums\WebAccess;
use Relaticle\Chat\Enums\WebTool;
use Relaticle\Chat\Events\ChatStreamFailed;
use Relaticle\Chat\Events\ChatStreamRetrying;
use Relaticle\Chat\Events\ConversationResolved;
use Relaticle\Chat\Events\PendingActionsSuperseded;
use Relaticle\Chat\Exceptions\MembershipRevokedException;
use Relaticle\Chat\Exceptions\ProviderStreamRejectedException;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Models\AgentConversationMessage;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\AiModelResolver;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\SetupOptions;
use Relaticle\Chat\Services\TipTapDocumentParser;
use Relaticle\Chat\Services\TurnContinuationService;
use Relaticle\Chat\Support\AssistantText;
use Relaticle\Chat\Support\ChatTelemetry;
use Relaticle\Chat\Support\ConversationTitleGate;
use Relaticle\Chat\Support\ModelDescriptor;
use Relaticle\Chat\Support\OpenRouterFallback;
use Relaticle\Chat\Support\ProviderConnectionTimeout;
use Relaticle\Chat\Support\ProviderRateGate;
use Relaticle\Chat\Support\ProviderStreamError;
use Relaticle\Chat\Support\StoredSteps;
use Relaticle\Chat\Support\StreamEventBroadcaster;
use Relaticle\Chat\Support\TurnNotes;
use Relaticle\Chat\Support\TurnPresence;
use Throwable;

#[Timeout(self::TIMEOUT_SECONDS)]
#[MaxExceptions(1)]
final class ProcessChatMessage implements ShouldQueue
{
    use Queueable;

    private const int MAX_RATE_LIMIT_RETRIES = 5;

    public const int TIMEOUT_SECONDS = 120;

    private const int CONTEXT_LEDGER_CAP = 10;

    /**
     * @param  array{provider: string|null, model: string|null, id: string|null, source: string}  $resolved
     * @param  list<array{type: string, id: string, label: string}>  $mentions
     * @param  array<string, mixed>  $document
     * @param  array{type: string, id: string, label: string}|null  $pageContext
     * @param  array{id: string, name: string, kind: 'text'|'rows', row_count: int}|null  $attachment
     */
    public function __construct(
        private readonly User $user,
        private readonly Workspace $workspace,
        public readonly string $message,
        public readonly string $conversationId,
        private readonly array $resolved,
        public readonly array $mentions = [],
        public readonly array $document = ['type' => 'doc', 'content' => []],
        public readonly ?array $pageContext = null,
        public readonly string $turnId = '',
        public readonly int $failoverDepth = 0,
        public readonly MessageOrigin $origin = MessageOrigin::Typed,
        public readonly ?string $resumesTurnId = null,
        public readonly ?array $attachment = null,
        public readonly ?string $claimKey = null,
        public readonly ?string $nextStep = null,
    ) {
        $this->onConnection('redis-chat');
        $this->onQueue('chat');
        $this->afterCommit = true;
    }

    private string $textAfterLastToolCall = '';

    private bool $sawToolCall = false;

    /**
     * Whether any stream event has actually reached the broadcaster. Failover
     * to the next auto-chain model is only safe before this turns true: once
     * the client has seen partial output, a fresh model would either repeat
     * or contradict it.
     */
    private bool $streamedAnything = false;

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(3);
    }

    /**
     * One streaming turn per conversation at a time. A second turn (new send,
     * continuation, or another tab) is released back to the queue and retried
     * until retryUntil(); a real exception trips maxExceptions=1 and fails fast
     * (no re-stream). Lock contention is not an exception, so it does not count.
     *
     * @return array<int, WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            new WithoutOverlapping($this->conversationId)
                ->releaseAfter(5)
                ->expireAfter(150),
        ];
    }

    public function handle(CreditService $creditService): void
    {
        Locales::within($this->user->effectiveLocale(), fn () => resolve(CurrentWorkspace::class)->within($this->workspace, fn () => $this->process($creditService)));
    }

    private function process(CreditService $creditService): void
    {
        $startedAt = microtime(true);

        $this->workspace->refresh();

        if (! resolve(Entitlements::class)->allowsAccess($this->workspace)) {
            $this->refuseTurn($creditService, __('billing.access.paused_chat'));

            return;
        }

        if (! $this->workspace->hasMemberNow((string) $this->user->getKey())) {
            $this->refuseTurn($creditService, $this->membershipRevokedMessage());

            return;
        }

        $this->bindAuth();

        ChatTelemetry::tagCurrentScope(
            $this->conversationId,
            (string) $this->workspace->getKey(),
            $this->resolved['model'] ?? 'unknown',
        );
        ChatTelemetry::breadcrumb('job.started', ['message_length' => strlen($this->message)]);

        $pendingActions = resolve(PendingActionService::class);

        // A continuation is dispatched the moment the conversation runs out of
        // pending proposals, and during a chained turn that is briefly true
        // between two steps streaming in. WithoutOverlapping only delays this
        // job until the stream ends, so the check has to run again here, where
        // the later steps already exist: continuing now would supersede them.
        if (! $this->origin->isTyped() && resolve(TurnContinuationService::class)->hasPendingProposals($this->conversationId)) {
            ChatTelemetry::breadcrumb('continuation.aborted', ['reason' => 'pending_proposals']);

            // Hand the resume back, or deciding the step that blocked it would
            // find the once-per-turn guard already spent and resume nothing.
            if ($this->resumesTurnId !== null) {
                resolve(TurnContinuationService::class)->release($this->resumesTurnId);
            }

            $this->refundUnstartedTurn($creditService);
            $this->releaseAuth();
            $this->abandonTurn();

            return;
        }

        $superseded = $pendingActions->supersedePendingForConversation($this->conversationId);

        if ($superseded !== []) {
            ChatTelemetry::breadcrumb('pending_actions.superseded', [
                'count' => count($superseded),
            ]);
            $this->broadcastSafely(new PendingActionsSuperseded(
                conversationId: $this->conversationId,
                pendingActionIds: array_map(
                    static fn (PendingAction $action): string => (string) $action->getKey(),
                    $superseded,
                ),
            ));
        }

        try {
            $agent = resolve(CrmAssistant::class);
            $agent->withConversationId($this->conversationId);
            $agent->withTurnId($this->turnId);
            $agent->continue($this->conversationId, as: $this->user);
            $agent->withUserTimezone($this->user->timezone)->withLanguage($this->user->effectiveLocale());
            $agent->withWorkspace($this->workspace);
            $agent->withSetupMode($this->isSetupConversation())->withOpeningTurn($this->opensConversation());
            $agent->withTurnOrigin($this->origin)->withTypedText($this->typedText());
            $agent->withCurrentUser([
                'name' => $this->user->name,
                'id' => (string) $this->user->getKey(),
                'role' => $this->user->workspaceRoleLabel($this->workspace->getKey()) ?? '',
                'capabilities' => array_column($this->user->workspaceCapabilities($this->workspace->getKey()), 'value'),
            ]);
            $agent->withModel($this->modelLabel(), $this->resolved['source'] === 'auto');
            $this->grantWebAccess($agent->withEmailReach(EmailReach::for($this->user, $this->workspace)));
            $agent->withMentions($this->mentions);
            $agent->withPageContext($this->pageContext);
            $agent->withContextLedger($this->contextLedger());
            $agent->withSupersededProposals(
                $pendingActions->supersededForConversation($this->conversationId),
            );
            $agent->withResolvedActions(
                $pendingActions->resolvedForConversation($this->conversationId, $this->resumesTurnId),
            );

            $channel = new PrivateChannel("chat.conversation.{$this->conversationId}");
            $broadcaster = new StreamEventBroadcaster($channel);
        } catch (Throwable $e) {
            $this->refundUnstartedTurn($creditService);
            // The job returns normally from here, so a breadcrumb alone would never
            // reach Sentry: breadcrumbs only ship attached to a captured event. Without
            // report() a broken deploy fails every turn for every tenant in silence.
            report($e);
            ChatTelemetry::breadcrumb('stream.pre_model_failed', ['exception' => $e->getMessage()]);
            $this->broadcastSafely(new ChatStreamFailed(
                conversationId: $this->conversationId,
                message: 'The assistant could not start. Please try again.',
            ));
            $this->releaseAuth();
            $this->abandonTurn();

            return;
        }

        if (! ProviderRateGate::tryAcquire($this->resolved['provider'])) {
            ChatTelemetry::breadcrumb('stream.provider_gate_release', ['attempt' => $this->attempts()]);
            $this->releaseAuth();
            $this->release(random_int(1, 4));

            return;
        }

        Context::scope(
            fn () => $this->streamTurn($agent, $broadcaster, $creditService, $startedAt),
            hidden: [MessageOrigin::CONTEXT_KEY => $this->origin->value],
        );
    }

    private function releaseForRetry(int $delay): void
    {
        TurnPresence::markRetried($this->conversationId, $this->turnId);
        $this->release($delay);
    }

    private function streamTurn(CrmAssistant $agent, StreamEventBroadcaster $broadcaster, CreditService $creditService, float $startedAt): void
    {
        try {
            $response = $agent->stream(
                prompt: $this->origin->opener() ?? $this->message,
                provider: $this->resolved['provider'],
                model: $this->requestedModel(),
            );

            $this->textAfterLastToolCall = '';
            $this->sawToolCall = false;

            $response->each(function (StreamEvent $event) use ($agent, $broadcaster): void {
                if ($event instanceof Error) {
                    throw ProviderStreamError::toException($event);
                }

                if ($event instanceof ToolCall) {
                    $this->sawToolCall = true;
                    $this->textAfterLastToolCall = '';
                } elseif ($event instanceof TextDelta) {
                    $this->textAfterLastToolCall .= $event->delta;
                }

                if (! $agent->stopped) {
                    $agent->stopped = TurnPresence::pullStop($this->turnId);
                }

                if ($agent->stopped) {
                    return;
                }

                $this->streamedAnything = true;
                $broadcaster->broadcast($event);
            });

            if ($agent->stopped) {
                $this->settleStoppedTurn($response, $creditService);

                return;
            }

            $response->then(function (StreamedAgentResponse $streamedResponse) use ($agent, $creditService, $startedAt): void {
                $refundedBlankTurn = $this->settleBlankTurn($streamedResponse, $creditService);

                // input_tokens stays the UNCACHED remainder, with the cache legs next
                // to it; credits are still priced on model + tool calls, not tokens.
                ChatTelemetry::breadcrumb('stream.completed', [
                    'input_tokens' => $streamedResponse->usage->uncachedInputTokens(),
                    'output_tokens' => $streamedResponse->usage->outputTokens,
                    'cache_read_tokens' => $streamedResponse->usage->cacheReadInputTokens,
                    'cache_write_tokens' => $streamedResponse->usage->cacheWriteInputTokens,
                ]);

                $this->broadcastSafely(new ConversationResolved(
                    userId: (string) $this->user->getKey(),
                    conversationId: $streamedResponse->conversationId,
                ));

                if (! $refundedBlankTurn) {
                    $this->settleTurn($streamedResponse, $creditService);
                }

                $this->persistMentions($streamedResponse->userMessageId);
                $this->persistUserDocument($streamedResponse->userMessageId);
                $this->persistUserMeta($streamedResponse->userMessageId);
                $this->materializeAssistantDocument($streamedResponse, $startedAt);
                $this->maybeTitleFromTurn($streamedResponse);
                $this->suggestNextSteps($streamedResponse, $agent);

                // Both rows are persisted by now (RememberConversation's own
                // then() ran before this one), so a reload can rebuild the turn
                // from the database. Any throw above lands in failed(), which
                // clears too.
                $this->closeCompletedTurn();
            });
        } catch (MembershipRevokedException $e) {
            $this->stopRevokedTurn($creditService, $e);
        } catch (Throwable $e) {
            // Rate-limit, overloaded, dropped-connection and provider stream errors are
            // transient -> release with backoff.
            // release() does not count against MaxExceptions(1); attempts() increments
            // each retry. Bounded by this cap AND the job's retryUntil() (now+3min).
            // Anything else rethrows and fails fast, exactly as before.
            if ($this->isTransient($e) && ! $this->canSwitchRoute() && $this->attempts() < self::MAX_RATE_LIMIT_RETRIES) {
                ChatTelemetry::breadcrumb('stream.transient_retry', ['attempt' => $this->attempts(), 'exception' => $e::class]);
                // Honor the provider's Retry-After when present; jitter spreads
                // the re-dispatch so concurrent 429ed jobs don't stampede back.
                $delay = $this->retryDelaySeconds($this->attempts(), $e) + random_int(0, 3);
                $this->broadcastSafely(new ChatStreamRetrying(
                    conversationId: $this->conversationId,
                    attempt: $this->attempts() + 1,
                    maxAttempts: self::MAX_RATE_LIMIT_RETRIES,
                    delaySeconds: $delay,
                ));
                $this->releaseForRetry($delay);

                return;
            }

            $this->recordProviderFailure($e);

            $next = $this->failoverAfter($e);

            if ($next !== null) {
                $this->dispatchFailover($next, $e);

                return;
            }

            // Settle here rather than leaving it to failed(): the queue never calls
            // failed() on the object that ran handle(). CallQueuedHandler::failed()
            // rebuilds the command from the ORIGINAL dispatch payload, so by then
            // every private flag is back at its dispatch-time value and
            // $streamedAnything is false however much the turn streamed. Left to
            // failed(), a turn that reached the provider and emitted tokens was
            // refunded while the provider had already billed us for it.
            //
            // Both paths write under the same resolution key and recordResolution()
            // is insertOrIgnore, so this settle wins and failed()'s later refund is
            // a no-op. That is what makes the refund there safe to leave
            // unconditional.
            if ($this->streamedAnything) {
                $creditService->settleReservedMinimum(
                    workspace: $this->workspace,
                    user: $this->user,
                    conversationId: $this->conversationId,
                    resolutionKey: $this->resolutionKey(),
                    reason: 'stream_failed',
                );
            }

            throw $e;
        } finally {
            $this->releaseAuth();
        }
    }

    private function settleStoppedTurn(StreamableAgentResponse $response, CreditService $creditService): void
    {
        $creditService->settleReservedMinimum(
            workspace: $this->workspace,
            user: $this->user,
            conversationId: $this->conversationId,
            resolutionKey: $this->resolutionKey(),
            reason: 'cancelled',
            model: $this->resolved['model'] ?? null,
            usage: $response->usage,
        );
        $this->noteStoppedReply($response);
        ChatTelemetry::breadcrumb('stream.cancelled', []);
        $this->broadcastSafely(new ChatStreamFailed(
            conversationId: $this->conversationId,
            message: 'Generation stopped.',
        ));
        TurnPresence::clear($this->conversationId, $this->turnId);
    }

    private function noteStoppedReply(StreamableAgentResponse $response): void
    {
        if ($response->assistantMessageId === null || trim((string) $response->text) !== '') {
            return;
        }

        $note = TurnNotes::stopped();

        DB::table('agent_conversation_messages')
            ->where('id', $response->assistantMessageId)
            ->update([
                'content' => $note,
                'document' => json_encode($this->getParser()->buildFromText($note, [], $this->workspace), JSON_THROW_ON_ERROR),
            ]);
    }

    private function recordProviderFailure(Throwable $e): void
    {
        $rejection = $e instanceof RequestException ? $e : $e->getPrevious();

        if ($rejection instanceof RequestException) {
            ChatTelemetry::providerRejected($rejection, $this->resolved['model'] ?? 'unknown');
        }

        if ($e instanceof ProviderStreamRejectedException) {
            ChatTelemetry::streamRejected($e->error, $this->resolved['model'] ?? 'unknown');
        }

        if (! $rejection instanceof RequestException && ! $e instanceof ProviderStreamRejectedException && ($this->isProviderFailure($e) || $this->isTransient($e))) {
            ChatTelemetry::providerFailed($e, $this->resolved['model'] ?? 'unknown');
        }
    }

    public function retryDelaySeconds(int $attempts, ?Throwable $e = null): int
    {
        $base = (int) min(2 ** $attempts, 30);

        $retryAfter = $e instanceof RequestException
            ? (int) ($e->response->header('Retry-After') ?: 0)
            : 0;

        return max($base, min($retryAfter, 60));
    }

    /**
     * Every provider failure worth releasing the job for rather than failing the turn.
     *
     * Wider than isRateLimited(), which stays scoped to real throttling because it
     * also picks the user-facing failure copy. A dropped connection and a provider
     * error reported inside the stream body are equally transient, but telling the
     * user they were rate-limited would be a lie.
     */
    public function isTransient(?Throwable $e): bool
    {
        if (ProviderConnectionTimeout::matches($e)) {
            return false;
        }

        if ($e instanceof ProviderConnectionException) {
            return true;
        }

        if ($e instanceof StreamErrorException) {
            return ProviderStreamError::isRetryable($e->error);
        }

        return $this->isRateLimited($e);
    }

    private function isTimeout(?Throwable $exception): bool
    {
        return $exception instanceof TimeoutExceededException
            || ProviderConnectionTimeout::matches($exception);
    }

    /**
     * The provider surfaces a 429 as a typed RateLimitedException on its wrapped
     * (non-streaming) path, but as a raw HTTP-client RequestException on the
     * streaming path. Treat both, plus overloaded (529/503), as retryable.
     */
    public function isRateLimited(?Throwable $e): bool
    {
        if ($e instanceof RateLimitedException || $e instanceof ProviderOverloadedException) {
            return true;
        }

        return $e instanceof RequestException
            && in_array($e->response->status(), [429, 529, 503], true);
    }

    public function failed(?Throwable $exception): void
    {
        Locales::within($this->user->effectiveLocale(), fn () => $this->settleFailedTurn($exception));
    }

    private function settleFailedTurn(?Throwable $exception): void
    {
        $this->reportTimeout($exception);

        // Unconditional, because this instance can never answer the question the
        // charge depends on: the queue rebuilds the command from the original
        // dispatch payload before calling failed(), so $streamedAnything is false
        // here no matter what the turn did. A turn that DID stream has already
        // settled its minimum in handle(), under this same resolution key, and
        // recordResolution() is insertOrIgnore, so that settle stands and this
        // refund is dropped.
        //
        // What is left for this to cover is the turn that never ran at all: a queue
        // backlog past retryUntil() fails the job at pickup, before handle() is
        // entered, and nothing was ever sent to a provider to pay for.
        resolve(CreditService::class)->refundReservation(
            $this->workspace,
            $this->isTimeout($exception) ? RefundCause::Timeout : RefundCause::Failed,
            resolutionKey: $this->resolutionKey(),
            conversationId: $this->conversationId,
        );

        ChatTelemetry::breadcrumb('job.failed', [
            'exception' => $exception?->getMessage(),
            'class' => $exception instanceof Throwable ? $exception::class : null,
        ]);

        $keptProposals = $this->leaveFailedTurn($exception);

        $this->broadcastSafely(new ChatStreamFailed(
            conversationId: $this->conversationId,
            message: $this->failureMessage($exception, $keptProposals),
            retryOnAuto: $this->offersAutoRetry($exception),
        ));

        // Last, after persistFailedTurn: a reload landing mid-failed() must
        // never find the marker gone AND the rows unpersisted at once.
        $this->abandonTurn();
    }

    private function reportTimeout(?Throwable $exception): void
    {
        // The worker kills its own process after a timeout instead of rethrowing,
        // so Worker::runJob() never reports it. Every other failure is rethrown and reported there.
        if ($exception instanceof TimeoutExceededException) {
            rescue(fn () => report($exception), report: false);
        }
    }

    /**
     * Where the turn goes next, or null when it has to fail. Nothing may have streamed:
     * a second answer would repeat or contradict what the user already saw.
     *
     * @return array{provider: string|null, model: string|null, id: string|null, source: string}|null
     */
    private function failoverAfter(Throwable $e): ?array
    {
        if ($this->streamedAnything) {
            return null;
        }

        // The same model at the same price, so an explicit pick may take this route too.
        if ($this->canSwitchRoute() && ($this->isProviderFailure($e) || $this->isTransient($e))) {
            return [...$this->resolved, 'provider' => Lab::OpenRouter->value];
        }

        // An explicit pick never swaps to a differently priced model, and one swap is the
        // limit, so a chain of bad providers still ends.
        if ($this->resolved['source'] !== 'auto' || $this->failoverDepth > 0) {
            return null;
        }

        return resolve(AiModelResolver::class)->failoverNext($this->user, (string) ($this->resolved['id'] ?? ''));
    }

    private function canSwitchRoute(): bool
    {
        return ! $this->streamedAnything && OpenRouterFallback::covers($this->resolved['provider']);
    }

    private function requestedModel(): ?string
    {
        $model = $this->resolved['model'];

        return $model !== null && $this->resolved['provider'] === Lab::OpenRouter->value
            ? OpenRouterFallback::modelTag($model)
            : $model;
    }

    /**
     * The credit reservation stays open under the turn's resolution key, and whichever
     * attempt finishes the turn settles it once.
     *
     * @param  array{provider: string|null, model: string|null, id: string|null, source: string}  $next
     */
    private function dispatchFailover(array $next, Throwable $e): void
    {
        ChatTelemetry::breadcrumb('stream.failover', [
            'from' => "{$this->resolved['provider']}:{$this->resolved['id']}",
            'to' => "{$next['provider']}:{$next['id']}",
            'exception' => $e::class,
        ]);

        // Without this the client's watchdog reads the silent gap as a dead turn.
        $this->broadcastSafely(new ChatStreamRetrying(
            conversationId: $this->conversationId,
            attempt: $this->attempts() + 1,
            maxAttempts: self::MAX_RATE_LIMIT_RETRIES,
            delaySeconds: 0,
        ));

        dispatch(new self(
            user: $this->user,
            workspace: $this->workspace,
            message: $this->message,
            conversationId: $this->conversationId,
            resolved: $next,
            mentions: $this->mentions,
            document: $this->document,
            pageContext: $this->pageContext,
            turnId: $this->turnId,
            failoverDepth: $next['id'] === $this->resolved['id'] ? $this->failoverDepth : $this->failoverDepth + 1,
            origin: $this->origin,
            resumesTurnId: $this->resumesTurnId,
            attachment: $this->attachment,
            claimKey: $this->claimKey ?? null,
            nextStep: $this->nextStep ?? null,
        ));
    }

    private function leaveFailedTurn(?Throwable $exception): bool
    {
        $keptProposals = $this->cancelProposalsOfFailedTurn($exception);

        if (! $this->opensTheThread()) {
            try {
                $this->persistFailedTurn($exception, $keptProposals);
            } catch (Throwable $e) {
                report($e);
                ChatTelemetry::breadcrumb('failed.persist_failed', ['exception' => $e->getMessage()]);
            }
        }

        return $keptProposals;
    }

    // A dead greeting stores no note, so nothing would explain a card it left docked.
    private function cancelProposalsOfFailedTurn(?Throwable $exception): bool
    {
        $keepsOwn = $exception instanceof TimeoutExceededException && ! $this->opensTheThread();

        resolve(PendingActionService::class)->supersedePendingForConversation(
            $this->conversationId,
            exceptTurnId: $keepsOwn ? $this->turnId : null,
        );

        return $keepsOwn && resolve(TurnContinuationService::class)->hasPendingProposals($this->conversationId);
    }

    private function refundUnstartedTurn(CreditService $creditService): void
    {
        $creditService->refundReservation(
            $this->workspace,
            RefundCause::NotStarted,
            resolutionKey: $this->resolutionKey(),
            conversationId: $this->conversationId,
        );
    }

    private function refuseTurn(CreditService $creditService, string $message): void
    {
        $creditService->refundReservation(
            $this->workspace,
            RefundCause::Refused,
            resolutionKey: $this->resolutionKey(),
            conversationId: $this->conversationId,
        );

        $this->endTurnWith($message);
    }

    // A tool call only comes after a provider step, so the turn pays its minimum as a cancel does.
    private function stopRevokedTurn(CreditService $creditService, MembershipRevokedException $revoked): void
    {
        $creditService->settleReservedMinimum(
            workspace: $this->workspace,
            user: $this->user,
            conversationId: $this->conversationId,
            resolutionKey: $this->resolutionKey(),
            reason: 'membership_revoked',
        );

        $this->leaveFailedTurn($revoked);
        $this->endTurnWith($this->failureMessage($revoked));
    }

    private function endTurnWith(string $message): void
    {
        $this->broadcastSafely(new ChatStreamFailed(
            conversationId: $this->conversationId,
            message: $message,
        ));
        $this->abandonTurn();
    }

    private function abandonTurn(): void
    {
        if (($this->claimKey ?? null) !== null) {
            Cache::forget($this->claimKey);
        }

        TurnPresence::clear($this->conversationId, $this->turnId);
    }

    // A row persisted for a dead greeting satisfies StartSetupGreeting's
    // empty-thread guard forever, so the thread would never greet again.
    private function opensTheThread(): bool
    {
        return $this->origin === MessageOrigin::Greeting;
    }

    private function membershipRevokedMessage(): string
    {
        return __('You are no longer a member of this workspace, so the assistant stopped.');
    }

    private function failureMessage(?Throwable $exception, bool $keptProposals = false): string
    {
        if ($exception instanceof MembershipRevokedException) {
            return $this->membershipRevokedMessage();
        }

        if ($this->isTimeout($exception)) {
            return $keptProposals
                ? TurnNotes::timeoutWithProposals(self::TIMEOUT_SECONDS)
                : TurnNotes::timeout(self::TIMEOUT_SECONDS);
        }

        if ($this->isRateLimited($exception)) {
            return __('The assistant is being rate-limited. Please try again in a moment. Anything you already approved was saved.');
        }

        if ($this->offersAutoRetry($exception)) {
            return __(':model is unavailable right now. Retry on Auto to get an answer from another model.', [
                'model' => $this->modelLabel() ?? (string) $this->resolved['model'],
            ]);
        }

        return __('The assistant encountered an error. Please try again.');
    }

    private function offersAutoRetry(?Throwable $exception): bool
    {
        return $this->resolved['source'] === 'explicit'
            && $this->isProviderFailure($exception)
            && ! $this->isRateLimited($exception)
            && ! $this->opensTheThread()
            && $this->attachment === null
            && resolve(AiModelResolver::class)->autoOffersAnotherModel($this->user, (string) ($this->resolved['id'] ?? ''));
    }

    private function isProviderFailure(?Throwable $exception): bool
    {
        return $exception instanceof RequestException
            || $exception instanceof FailoverableException
            || $exception instanceof StreamErrorException
            || $exception instanceof ProviderStreamRejectedException;
    }

    /**
     * Make a dead turn coherent: ensure the user's message is persisted (the
     * ConversationStore flushes rows only on stream success, so a mid-stream
     * death loses them) and append a visible assistant failure note that
     * survives reload.
     *
     * The ConversationStore writes the user row then the assistant row,
     * back-to-back, only once the stream fully succeeds. `handle()`'s
     * post-stream `then()` callback (settleReservation / persistMentions /
     * persistUserDocument / materializeAssistantDocument / maybeTitleFromTurn)
     * then runs synchronously and un-guarded. If any of those steps throws,
     * the job still fails even though both real rows already exist. Inspecting
     * only the single latest row can't tell that case apart from "the stream
     * died before the store wrote anything": the latest row would be the
     * assistant reply, not the user message, so the old guard concluded the
     * user message was never persisted and inserted a duplicate plus a false
     * error note on a turn that actually succeeded. Looking at the last TWO
     * rows lets us tell a truly complete turn (user then assistant, matching
     * this message) apart from a genuinely dead one.
     *
     * Residual: if the user sends the IDENTICAL message in two consecutive
     * turns and the first succeeds while the second later fails, the last-two
     * check sees {user: this message, assistant: first reply} and treats the
     * second turn as already complete, so it won't be backfilled. The same
     * ambiguity applies when the prior turn was itself a failed+backfilled
     * turn for that identical message: its `[user, assistant-note]` pair is
     * indistinguishable from a completed one, so a second failure in a row
     * is likewise skipped. Both degrade to the pre-existing "message lost"
     * behavior for that one edge case, never a duplicate or a false error
     * note, and are accepted rather than solved with more machinery.
     */
    /** @return array<string, mixed> */
    private function userRowMeta(): array
    {
        return array_filter([
            'attachment' => $this->attachment,
            'next_step' => $this->nextStep ?? null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    private function persistFailedTurn(?Throwable $exception, bool $keptProposals): void
    {
        $now = now();
        $table = DB::table('agent_conversation_messages');
        $content = $this->origin->opener() ?? $this->message;

        $lastTwo = $table->clone()
            ->where('conversation_id', $this->conversationId)->latest()
            ->orderByDesc('id')
            ->limit(2)
            ->get(['role', 'content']);

        $last = $lastTwo->get(0);
        $prev = $lastTwo->get(1);

        $turnAlreadyComplete = $last !== null
            && $last->role === 'assistant'
            && $prev !== null
            && $prev->role === 'user'
            && $prev->content === $content;

        if ($turnAlreadyComplete) {
            return;
        }

        $storePersistedUser = $last !== null
            && $last->role === 'user'
            && $last->content === $content;

        if (! $storePersistedUser) {
            $table->insert([
                'id' => (string) Str::uuid7(),
                'conversation_id' => $this->conversationId,
                'participant_type' => $this->user->getMorphClass(),
                'participant_id' => (string) $this->user->getKey(),
                'agent' => CrmAssistant::class,
                'role' => 'user',
                'content' => $content,
                'attachments' => '[]',
                'steps' => '[]',
                'usage' => '[]',
                'meta' => json_encode($this->userRowMeta(), JSON_THROW_ON_ERROR),
                'document' => json_encode($this->document, JSON_THROW_ON_ERROR),
                'origin' => $this->origin->value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $text = $this->failureMessage($exception, $keptProposals);
        $document = $this->getParser()->buildFromText($text, [], $this->workspace);

        $table->insert([
            'id' => (string) Str::uuid7(),
            'conversation_id' => $this->conversationId,
            'participant_type' => $this->user->getMorphClass(),
            'participant_id' => (string) $this->user->getKey(),
            'agent' => CrmAssistant::class,
            'role' => 'assistant',
            'content' => $text,
            'attachments' => '[]',
            'steps' => StoredSteps::text($text),
            'usage' => '[]',
            'meta' => json_encode(['error' => true, 'failure' => ChatTelemetry::failureEvidence($exception, $this->resolved['provider'], $this->resolved['model'])], JSON_THROW_ON_ERROR),
            'document' => json_encode($document, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Distinct records referenced earlier in this conversation, most recent first.
     *
     * Unlike a typed @mention, a page-context record's name never enters the message
     * text, so once it falls off this ledger the agent loses it entirely (no id, no
     * name, nothing left to fall back on). The conversation's OLDEST page_context row
     * is therefore exempt from the recency cap: it reserves the ledger's last slot
     * instead of being evicted by more recent records, so the total handed to the
     * agent stays bounded at the same cap regardless of how many distinct records
     * the conversation has touched.
     *
     * @return list<array{type: string, id: string, label: string}>
     */
    private function contextLedger(): array
    {
        $rows = DB::table('agent_conversation_message_mentions as mm')
            ->join('agent_conversation_messages as m', 'm.id', '=', 'mm.message_id')
            ->where('m.conversation_id', $this->conversationId)
            ->latest('mm.created_at')
            ->get(['mm.type', 'mm.record_id', 'mm.label', 'mm.source', 'mm.created_at']);

        $anchor = $rows
            ->filter(static fn (object $row): bool => (string) $row->source === 'page_context')
            ->sortBy('created_at')
            ->first();

        $anchorKey = $anchor !== null ? $anchor->type.':'.$anchor->record_id : null;

        $seen = [];
        $ledger = [];

        foreach ($rows as $row) {
            $key = $row->type.':'.$row->record_id;

            if (isset($seen[$key])) {
                continue;
            }

            if (count($ledger) >= self::CONTEXT_LEDGER_CAP) {
                break;
            }

            // One slot before the cap: stop unless this row IS the anchor, so the
            // final slot stays reserved for it (appended below) rather than being
            // taken by whatever is merely next in recency.
            if (count($ledger) === self::CONTEXT_LEDGER_CAP - 1
                && $anchorKey !== null
                && $key !== $anchorKey
                && ! isset($seen[$anchorKey])
            ) {
                break;
            }

            $seen[$key] = true;
            $ledger[] = [
                'type' => (string) $row->type,
                'id' => (string) $row->record_id,
                'label' => (string) $row->label,
            ];
        }

        if ($anchor !== null && ! isset($seen[$anchorKey])) {
            $ledger[] = [
                'type' => (string) $anchor->type,
                'id' => (string) $anchor->record_id,
                'label' => (string) $anchor->label,
            ];
        }

        return $ledger;
    }

    private function persistMentions(?string $userMessageId): void
    {
        if ($this->mentions === [] && $this->pageContext === null) {
            return;
        }

        if ($userMessageId === null) {
            return;
        }

        $rows = array_map(static fn (array $m): array => [
            'id' => (string) Str::ulid(),
            'message_id' => $userMessageId,
            'type' => $m['type'],
            'record_id' => $m['id'],
            'label' => $m['label'],
            'source' => 'mention',
            'created_at' => now(),
            'updated_at' => now(),
        ], $this->mentions);

        if ($this->pageContext !== null) {
            $rows[] = [
                'id' => (string) Str::ulid(),
                'message_id' => $userMessageId,
                'type' => $this->pageContext['type'],
                'record_id' => $this->pageContext['id'],
                'label' => $this->pageContext['label'],
                'source' => 'page_context',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('agent_conversation_message_mentions')->insert($rows);
    }

    /**
     * Update the turn's user message row with the editor's document JSON.
     *
     * Runs in the post-stream `then()` callback after the agent's ConversationStore
     * has inserted the user message row. If this UPDATE fails (DB blip), the row
     * keeps its column DEFAULT of `{"type":"doc","content":[]}`. The user message
     * is still readable, just without mention-chip rendering.
     */
    private function persistUserDocument(?string $userMessageId): void
    {
        if ($userMessageId === null) {
            return;
        }

        DB::table('agent_conversation_messages')
            ->where('id', $userMessageId)
            ->update(['document' => json_encode($this->document, JSON_THROW_ON_ERROR)]);
    }

    private function persistUserMeta(?string $userMessageId): void
    {
        $additions = $this->userRowMeta();

        if ($additions === [] || $userMessageId === null) {
            return;
        }

        $existing = json_decode((string) DB::table('agent_conversation_messages')->where('id', $userMessageId)->value('meta'), associative: true);

        DB::table('agent_conversation_messages')
            ->where('id', $userMessageId)
            ->update(['meta' => json_encode([...(is_array($existing) ? $existing : []), ...$additions], JSON_THROW_ON_ERROR)]);
    }

    /**
     * Materialize the assistant's response as a TipTap document on the
     * turn's assistant message row. Runs after the agent's ConversationStore
     * has persisted the assistant message with its plain text `content`.
     *
     * v1 emits no mention chips in assistant prose. Future work can extract
     * structured entity references from tool results.
     */
    private function materializeAssistantDocument(StreamedAgentResponse $streamedResponse, float $startedAt): void
    {
        // The store persisted the full concatenated text; the row is rewritten here
        // with the reply the user should keep (see AssistantText::finalReply), and
        // the document is built from that same text so both columns agree.
        $assistantContent = AssistantText::finalReply($streamedResponse->text, $this->textAfterLastToolCall, $this->sawToolCall);

        if (trim($assistantContent) === '') {
            return;
        }

        $document = $this->getParser()->buildFromText($assistantContent, [], $this->workspace);

        $assistantMessageId = $streamedResponse->assistantMessageId;

        if ($assistantMessageId === null) {
            return;
        }

        $existingMeta = json_decode((string) DB::table('agent_conversation_messages')->where('id', $assistantMessageId)->value('meta'), associative: true);
        $meta = is_array($existingMeta) ? $existingMeta : [];
        $meta['duration_ms'] = (int) round((microtime(true) - $startedAt) * 1000);

        DB::table('agent_conversation_messages')
            ->where('id', $assistantMessageId)
            ->update([
                'content' => $assistantContent,
                'document' => json_encode($document, JSON_THROW_ON_ERROR),
                'meta' => json_encode($meta, JSON_THROW_ON_ERROR),
            ]);
    }

    private function settleTurn(StreamedAgentResponse $streamedResponse, CreditService $creditService): void
    {
        $creditService->settleReservation(
            workspace: $this->workspace,
            user: $this->user,
            type: AiCreditType::Chat,
            model: $this->resolved['model'] ?? $streamedResponse->meta->model ?? 'unknown',
            usage: $streamedResponse->usage,
            toolCallsCount: $streamedResponse->toolCalls->count() + WebTool::Fetch->countIn($streamedResponse->events),
            webSearchCount: WebTool::Search->countIn($streamedResponse->events),
            conversationId: $streamedResponse->conversationId,
            resolutionKey: $this->resolutionKey(),
        );
    }

    private function settleBlankTurn(StreamedAgentResponse $streamedResponse, CreditService $creditService): bool
    {
        if ($this->sawToolCall || trim(AssistantText::finalReply($streamedResponse->text, $this->textAfterLastToolCall, $this->sawToolCall)) !== '') {
            return false;
        }

        $ranProviderTool = $this->ranProviderTool($streamedResponse);

        if (! $ranProviderTool) {
            $creditService->refundReservation(
                $this->workspace,
                RefundCause::BlankReply,
                resolutionKey: $this->resolutionKey(),
                conversationId: $this->conversationId,
            );
        }

        $note = $this->blankTurnMessage($streamedResponse);

        if ($note !== null) {
            $this->acknowledgeBlankTurn($streamedResponse->assistantMessageId, $note);
        }

        ChatTelemetry::breadcrumb('stream.blank_reply', ['model' => $this->resolved['model'] ?? null]);

        return ! $ranProviderTool;
    }

    private function ranProviderTool(StreamedAgentResponse $streamedResponse): bool
    {
        return WebTool::anyRanIn($streamedResponse->events);
    }

    private function blankTurnMessage(StreamedAgentResponse $streamedResponse): ?string
    {
        $reason = $streamedResponse->events->whereInstanceOf(StreamEnd::class)->last()?->reason;

        $notes = TurnNotes::blankReply();

        if ($reason === FinishReason::Length->value) {
            return $notes['length'];
        }

        if ($reason === FinishReason::ContentFilter->value) {
            return $notes['content_filter'];
        }

        if (! $this->origin->isTyped()) {
            return null;
        }

        return $notes['empty'];
    }

    private function acknowledgeBlankTurn(?string $assistantMessageId, string $acknowledgement): void
    {
        if ($assistantMessageId === null) {
            return;
        }

        $document = $this->getParser()->buildFromText($acknowledgement, [], $this->workspace);

        DB::table('agent_conversation_messages')
            ->where('id', $assistantMessageId)
            ->update([
                'content' => $acknowledgement,
                'document' => json_encode($document, JSON_THROW_ON_ERROR),
                'steps' => StoredSteps::text($acknowledgement),
            ]);
    }

    private function typedText(): string
    {
        // An attachment turn's message holds the file's contents, so only the document says what the user typed.
        return $this->attachment === null
            ? $this->message
            : $this->getParser()->parse($this->document, $this->workspace)['text'];
    }

    private function getParser(): TipTapDocumentParser
    {
        return resolve(TipTapDocumentParser::class);
    }

    /**
     * Last chance to name a conversation the opening dispatch could not.
     *
     * ChatController fires a titling attempt as the message arrives, off the
     * message alone. When that message had no subject to name, "hey", "do it",
     * "what about the other one?", the titler declines and the chat keeps
     * sitting under its own opening words. By the time the turn ends there IS
     * something to name it from: the assistant just answered, and its reply
     * names the records the turn was actually about.
     *
     * Runs only while ConversationTitleGate still returns a provisional, so a
     * conversation the first attempt named (the usual case) never reaches the
     * model a second time, and a chat the user renamed is never touched. The two
     * dispatches can overlap on a fast turn; both write through the same
     * compare-and-swap, so one of them applies and the other stops.
     *
     * The message comes from the gate, not from $this->message: a turn resumed
     * by a proposal decision runs on a synthetic prompt, and naming a chat after
     * that would be naming it after machinery the user never saw.
     */
    private function maybeTitleFromTurn(StreamedAgentResponse $streamedResponse): void
    {
        $attempt = ConversationTitleGate::afterTurn($this->conversationId);

        if ($attempt === null) {
            return;
        }

        $reply = AssistantText::finalReply($streamedResponse->text, $this->textAfterLastToolCall, $this->sawToolCall);

        if (trim($reply) === '') {
            return;
        }

        dispatch(new GenerateConversationTitle(
            conversationId: $this->conversationId,
            provisionalTitle: $attempt['provisional'],
            message: $attempt['latest'],
            provider: $this->resolved['provider'],
            pageContext: $this->pageContext,
            reply: $reply,
            model: $this->backgroundModel(),
        ));
    }

    /**
     * Ask a second, far cheaper model what the user might want next, off the
     * turn that just ended.
     *
     * Skipped when the turn ends on a proposal: the composer is replaced by the
     * decision dock at that moment, so the strip would have nowhere to render,
     * and the one thing to do next is already on screen as Approve or Reject.
     *
     * A continuation turn (the assistant resuming after a decision) runs on a
     * synthetic prompt the user never typed, so it contributes no message, only
     * its reply. That is the moment suggestions are worth the most: the record
     * was just written and what follows it is genuinely open.
     */
    private function suggestNextSteps(StreamedAgentResponse $streamedResponse, CrmAssistant $agent): void
    {
        $reply = AssistantText::finalReply($streamedResponse->text, $this->textAfterLastToolCall, $this->sawToolCall);

        if (trim($reply) === '') {
            return;
        }

        if ($this->turnLeftAProposal()) {
            return;
        }

        $messageId = $streamedResponse->assistantMessageId;

        if ($messageId === null) {
            return;
        }

        if ($this->offersSetupOptions()) {
            $this->offerSetupOptions($messageId);

            return;
        }

        if ($agent->awaitsFirstRecord() && $this->origin->isTyped()) {
            $this->offerWaysInBesideTheAsk($messageId);

            return;
        }

        dispatch(new SuggestNextSteps(
            conversationId: $this->conversationId,
            messageId: $messageId,
            message: $this->origin->isTyped() ? $this->message : '',
            reply: $reply,
            provider: $this->resolved['provider'],
            toolNames: array_values(array_unique(
                $streamedResponse->toolCalls
                    ->map(static fn (ToolCallData $toolCall): string => $toolCall->name)
                    ->all()
            )),
            model: $this->backgroundModel(),
            canEmail: $agent->emailReach === EmailReach::Ready,
        ));
    }

    private function backgroundModel(): ?string
    {
        return ModelDescriptor::isSelfHostedProvider($this->resolved['provider'])
            ? $this->resolved['model']
            : null;
    }

    private function offersSetupOptions(): bool
    {
        return config('chat.next_steps.enabled', true)
            && $this->isSetupConversation()
            && in_array($this->origin, [MessageOrigin::Greeting, MessageOrigin::DataArrived], true);
    }

    private function offerSetupOptions(string $messageId): void
    {
        $this->recordSetupOptions($messageId, resolve(SetupOptions::class)->for($this->user, $this->workspace));
    }

    // The ask needs a typed name, so a model-written chip beside it only costs a turn.
    private function offerWaysInBesideTheAsk(string $messageId): void
    {
        if (! config('chat.next_steps.enabled', true) || ! $this->isSetupConversation()) {
            return;
        }

        $this->recordSetupOptions($messageId, array_values(array_filter(
            resolve(SetupOptions::class)->besideTheAsk($this->user, $this->workspace),
            fn (SetupOption $option): bool => $option->id !== $this->nextStep,
        )));
    }

    /**
     * @param  list<SetupOption>  $options
     */
    private function recordSetupOptions(string $messageId, array $options): void
    {
        if ($options === []) {
            return;
        }

        resolve(RecordNextSteps::class)->execute(
            $this->conversationId,
            $messageId,
            array_map(static fn (SetupOption $option): array => $option->toArray(), $options),
        );
    }

    private function turnLeftAProposal(): bool
    {
        return PendingAction::query()
            ->where('conversation_id', $this->conversationId)
            ->where('status', PendingActionStatus::Pending)
            ->where('expires_at', '>', now())
            ->exists();
    }

    private function broadcastSafely(object $event): void
    {
        try {
            broadcast($event);
        } catch (Throwable $e) {
            // A Reverb outage drops every stream event and is otherwise invisible.
            report($e);
            ChatTelemetry::breadcrumb('broadcast.dropped', ['event' => $event::class, 'reason' => $e->getMessage()]);
        }
    }

    private function bindAuth(): void
    {
        // In memory only: the user may have switched workspace since dispatch, and the
        // tools scope every query through currentWorkspace. Mirrors SetApiWorkspaceContext.
        $this->user->forceFill(['current_workspace_id' => $this->workspace->getKey()]);
        $this->user->setRelation('currentWorkspace', $this->workspace);

        Auth::guard('web')->setUser($this->user);
    }

    private function releaseAuth(): void
    {
        Auth::guard('web')->forgetUser();
    }

    private function resolutionKey(): string
    {
        return 'resolve-'.$this->turnId;
    }

    private function grantWebAccess(CrmAssistant $agent): void
    {
        // OpenRouter runs web search through a company the Security page does not name.
        $model = $this->resolved['provider'] === Lab::OpenRouter->value
            ? null
            : resolve(ModelRegistry::class)->find((string) ($this->resolved['id'] ?? ''));
        $searches = resolve(CreditService::class)->affordableWebSearches($this->workspace);

        $agent->withWebAccess(WebAccess::for($this->user, $this->workspace, $model, $this->resumesTurnId, $searches), $searches);
    }

    private function modelLabel(): ?string
    {
        return resolve(ModelRegistry::class)->find((string) ($this->resolved['id'] ?? ''))?->displayLabel();
    }

    private function closeCompletedTurn(): void
    {
        TurnPresence::clear($this->conversationId, $this->turnId);

        if (in_array($this->origin, [MessageOrigin::Resume, MessageOrigin::Greeting], true) && $this->isSetupConversation()) {
            resolve(StartDataArrivedTurn::class)->execute($this->workspace);
        }
    }

    private function opensConversation(): bool
    {
        return $this->origin->isTyped()
            && $this->workspace->isInSetupWindow()
            && ! AgentConversationMessage::query()
                ->where('conversation_id', $this->conversationId)
                ->where('role', 'assistant')
                ->exists();
    }

    private function isSetupConversation(): bool
    {
        if (! Feature::active(SetupConversation::class)) {
            return false;
        }

        return AgentConversation::query()
            ->whereKey($this->conversationId)
            ->setup()
            ->exists();
    }
}
