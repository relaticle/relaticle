<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use App\Actions\Onboarding\StartSetupGreeting;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Relaticle\Chat\Enums\MessageOrigin;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Models\AgentConversationMessage;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Queries\ConversationMessagesQuery;
use Relaticle\Chat\Queries\ConversationsQuery;
use Relaticle\Chat\Support\DisplayBlocks;
use Relaticle\Chat\Support\NextSteps;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Support\RecordReferenceResolver;
use Relaticle\Chat\Support\StoredSteps;
use Relaticle\Chat\Support\TitleSanitizer;
use Relaticle\Chat\Support\ToolTrace;
use Relaticle\Chat\Support\TurnPresence;
use Relaticle\Chat\Support\WebSources;

/**
 * What a chat surface shows of one conversation. The Livewire chat and the React chat both read it here.
 *
 * @phpstan-type Message array{id?: string, role: string, content: string, created_at?: ?string, document?: array<string, mixed>, pending_actions?: array<int, mixed>, display_blocks?: list<array<string, mixed>>, tools?: list<array{name: string, count: ?int}>, next_steps?: list<array{id: ?string, kind: string, label: string, prompt: ?string, url: ?string, icon: ?string}>, sources?: list<array{url: string, title: string|null, domain: string}>, feedback?: array{rating: string, category: ?string}|null, mentions?: list<array{type: string, id: string, label: string, url?: ?string}>, page_context?: array{type: string, id: string, label: string, url?: ?string}|null, attachment?: array{id: string, name: string, kind: string, row_count: int}|null}
 */
final readonly class Transcript
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private ConversationMessagesQuery $messages,
        private ConversationsQuery $conversations,
        private RecordReferenceResolver $resolver,
        private StartSetupGreeting $greeting,
    ) {}

    /**
     * @return array{messages: array<int, Message>, hasMore: bool, isTurnRunning: bool, isSetup: bool}
     */
    public function open(User $user, string $conversationId): array
    {
        $messages = $this->messages->get($user, $conversationId, limit: self::PAGE_SIZE);
        $hasMore = count($messages) === self::PAGE_SIZE;
        [$messages, $isTurnRunning] = $this->withRunningTurn($user, $conversationId, $messages);

        // The setup conversation is seeded empty, so opening it is what makes the assistant speak.
        if ($messages === [] && ! $isTurnRunning) {
            $isTurnRunning = $this->greeting->execute($user, $conversationId);
        }

        return [
            'messages' => $messages,
            'hasMore' => $hasMore,
            'isTurnRunning' => $isTurnRunning,
            'isSetup' => AgentConversation::query()->ownedBy($user)->whereKey($conversationId)->setup()->exists(),
        ];
    }

    /**
     * The card a chat opens with: the earliest one that still waits, in the order of the messages.
     *
     * @param  array<int, Message>  $messages
     */
    public static function firstPendingCardId(array $messages): ?string
    {
        foreach ($messages as $message) {
            foreach ($message['pending_actions'] ?? [] as $action) {
                if (is_array($action) && ($action['status'] ?? null) === 'pending' && isset($action['pending_action_id'])) {
                    return (string) $action['pending_action_id'];
                }
            }
        }

        return null;
    }

    /**
     * @return array{messages: array<int, Message>, hasMore: bool}
     */
    public function earlier(User $user, string $conversationId, string $beforeMessageId): array
    {
        $messages = $this->messages->get($user, $conversationId, beforeMessageId: $beforeMessageId, limit: self::PAGE_SIZE);

        return ['messages' => $messages, 'hasMore' => count($messages) === self::PAGE_SIZE];
    }

    /**
     * The saved reply a client reconciles its streamed one against. The pending cards and display blocks ride
     * along because the first can be lost with a dropped event and the second is never broadcast (Reverb's 10 KB cap).
     *
     * @return array{id: string, content: string, pending_actions: list<array<string, mixed>>, display_blocks: list<array<string, mixed>>, tools: list<array{name: string, count: ?int}>, next_steps: list<array{id: ?string, kind: string, label: string, prompt: ?string, url: ?string, icon: ?string}>, sources: list<array{url: string, title: string|null, domain: string}>}|null
     */
    public function latestReply(User $user, string $conversationId): ?array
    {
        $row = AgentConversationMessage::query()
            ->visibleTo($user, $conversationId)
            ->where('role', 'assistant')
            ->latest()
            ->orderByDesc('id')
            ->toBase()
            ->first(['id', 'content', 'steps', 'meta']);

        if ($row === null) {
            return null;
        }

        $meta = $row->meta === null ? null : json_decode((string) $row->meta, true);
        $meta = is_array($meta) ? $meta : [];
        $toolResults = StoredSteps::toolResults($row->steps);

        return [
            'id' => (string) $row->id,
            'content' => (string) $row->content,
            'pending_actions' => $this->pendingActionCards($user, $conversationId),
            'display_blocks' => DisplayBlocks::collect($toolResults),
            'tools' => ToolTrace::of($toolResults),
            'next_steps' => NextSteps::fromMeta($meta),
            'sources' => WebSources::fromMeta($meta),
        ];
    }

    public function title(User $user, string $conversationId): ?string
    {
        $title = $this->conversations->find($user, $conversationId)?->title;

        return is_string($title) && trim($title) !== '' ? TitleSanitizer::clean($title) : null;
    }

    /**
     * Restores what a reload would lose of a turn that is not saved yet: the user's own message and the
     * proposals it already made. The running marker is keyed by conversation id alone, so ownership comes first.
     *
     * @param  array<int, Message>  $messages
     * @return array{0: array<int, Message>, 1: bool}
     */
    private function withRunningTurn(User $user, string $conversationId, array $messages): array
    {
        if (! $this->conversations->find($user, $conversationId) instanceof \stdClass) {
            return [$messages, false];
        }

        $presence = TurnPresence::current($conversationId);
        $isRunning = $presence !== null && ! $this->isTurnSaved($messages, $presence['started_at']);

        if ($isRunning && $presence['origin'] === MessageOrigin::Typed->value) {
            $messages[] = $this->unsavedUserMessage($presence);
        }

        $missing = $this->missingPendingCards($user, $conversationId, $messages);

        if ($missing !== []) {
            $messages[] = [
                'role' => 'assistant',
                'content' => '',
                'created_at' => now()->toISOString(),
                'pending_actions' => $missing,
                'display_blocks' => [],
                'next_steps' => [],
                'feedback' => null,
                'mentions' => [],
                'page_context' => null,
            ];
        }

        return [$messages, $isRunning];
    }

    /**
     * The marker outlives the save for a moment, so a user message stored at or after the turn began means the
     * database already holds the turn.
     *
     * @param  array<int, Message>  $messages
     */
    private function isTurnSaved(array $messages, string $startedAt): bool
    {
        $started = Date::parse($startedAt);

        return array_any($messages, static function (array $message) use ($started): bool {
            $createdAt = $message['created_at'] ?? null;

            return $message['role'] === 'user' && is_string($createdAt) && Date::parse($createdAt)->gte($started);
        });
    }

    /**
     * @param  array{origin: string, message: string, document: array<string, mixed>, mentions: list<array{type: string, id: string, label: string}>, page_context: array{type: string, id: string, label: string}|null, started_at: string}  $presence
     * @return Message
     */
    private function unsavedUserMessage(array $presence): array
    {
        $pageContext = $presence['page_context'];

        return [
            'role' => 'user',
            'content' => $presence['message'],
            'document' => $presence['document'],
            'created_at' => $presence['started_at'],
            'pending_actions' => [],
            'display_blocks' => [],
            'next_steps' => [],
            'feedback' => null,
            'mentions' => array_map(fn (array $mention): array => [
                ...$mention,
                'url' => $this->resolver->urlFor($mention['type'], $mention['id']),
            ], $presence['mentions']),
            'page_context' => $pageContext === null ? null : [
                ...$pageContext,
                'url' => $this->resolver->urlFor($pageContext['type'], $pageContext['id']),
            ],
        ];
    }

    /**
     * @param  array<int, Message>  $messages
     * @return list<array<string, mixed>>
     */
    private function missingPendingCards(User $user, string $conversationId, array $messages): array
    {
        $known = [];

        foreach ($messages as $message) {
            foreach ($message['pending_actions'] ?? [] as $action) {
                if (is_array($action) && isset($action['pending_action_id'])) {
                    $known[(string) $action['pending_action_id']] = true;
                }
            }
        }

        return array_values(array_filter(
            $this->pendingActionCards($user, $conversationId),
            static fn (array $card): bool => ! isset($known[(string) $card['pending_action_id']]),
        ));
    }

    /**
     * The open proposals of a conversation, shaped as the live `.tool_result` payload the client draws.
     *
     * @return list<array<string, mixed>>
     */
    private function pendingActionCards(User $user, string $conversationId): array
    {
        $actions = PendingAction::query()
            ->where('conversation_id', $conversationId)
            ->where('user_id', $user->getKey())
            ->where('workspace_id', $user->current_workspace_id)
            ->where('status', PendingActionStatus::Pending)
            ->where('expires_at', '>', now())
            ->oldest()
            ->get();

        return array_values(array_map(static fn (PendingAction $action): array => [
            'type' => PendingActionEnvelope::TYPE,
            'pending_action_id' => (string) $action->getKey(),
            'turn_id' => $action->turn_id,
            'operation' => $action->operation->value,
            'entity_type' => $action->entity_type->value,
            'data' => $action->action_data,
            'display' => $action->display_data,
            'status' => 'pending',
            // An open tab has to know when a card lapses by itself, or the composer stays hidden behind it.
            'expires_at' => $action->expires_at->toIso8601String(),
        ], $actions->all()));
    }
}
