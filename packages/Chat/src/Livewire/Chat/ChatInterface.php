<?php

declare(strict_types=1);

namespace Relaticle\Chat\Livewire\Chat;

use App\Livewire\BaseLivewireComponent;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Relaticle\Chat\Http\Presenters\ChatClient;
use Relaticle\Chat\Services\Transcript;

/**
 * @phpstan-import-type Message from Transcript
 */
final class ChatInterface extends BaseLivewireComponent
{
    public ?string $conversationId = null;

    public ?string $initialMessage = null;

    /**
     * Text placed in the composer on arrival and left there. Unlike
     * `initialMessage`, which sends itself, this waits for the user.
     */
    public ?string $initialPrompt = null;

    public ?string $initialModel = null;

    public bool $hasMoreMessages = false;

    /**
     * A turn is running (or queued) for this conversation right now. Nothing
     * about it is persisted until its stream settles, so without this flag a
     * reload mid-turn renders an idle-looking page: the client uses it to show
     * the streaming state and arm the watchdog from the first paint.
     */
    public bool $turnInFlight = false;

    public bool $isSetupConversation = false;

    public string $context = 'conversation';

    public ?string $pageContextType = null;

    public ?string $pageContextId = null;

    public ?string $pageContextLabel = null;

    /**
     * The composer refuses anything longer, so a crafted link cannot paste an
     * essay into somebody's editor.
     */
    private const int MAX_PROMPT_LENGTH = 5000;

    /**
     * @var array<int, Message>
     */
    public array $messages = [];

    public function mount(?string $conversationId = null, ?string $initialMessage = null, string $context = 'conversation', ?string $initialModel = null, ?string $pageContextType = null, ?string $pageContextId = null, ?string $pageContextLabel = null): void
    {
        $this->conversationId = $conversationId;
        $this->context = $context;
        $this->pageContextType = $pageContextType;
        $this->pageContextId = $pageContextId;
        $this->pageContextLabel = $pageContextLabel;

        /** @var string|null $promptQuery */
        $promptQuery = request()->query('prompt');
        $this->initialMessage = $initialMessage;

        // `?prompt=` seeds the composer and stops. It used to feed
        // initialMessage, which sends on arrival: any link, from anywhere,
        // could spend a workspace credit before its owner had read what was
        // typed. Seeding is what every caller actually wanted.
        $this->initialPrompt = is_string($promptQuery) && trim($promptQuery) !== ''
            ? Str::limit(trim($promptQuery), self::MAX_PROMPT_LENGTH, '')
            : null;

        /** @var string|null $modelQuery */
        $modelQuery = request()->query('model');
        $this->initialModel = $initialModel ?? $modelQuery;

        if ($this->conversationId !== null) {
            $opened = resolve(Transcript::class)->open($this->authUser(), $this->conversationId);

            $this->messages = $opened['messages'];
            $this->hasMoreMessages = $opened['hasMore'];
            $this->turnInFlight = $opened['isTurnRunning'];
            $this->isSetupConversation = $opened['isSetup'];
        }
    }

    public function render(): View
    {
        $client = resolve(ChatClient::class);

        return view('chat::livewire.chat.chat-interface', [
            'settings' => $client->settings(),
            'models' => $client->modelPicker($this->authUser()),
            'start' => $this->start(),
            // Lets the docked ProposalCard render WITH the page instead of
            // arriving a Livewire round trip after Alpine boots: the reloaded
            // page used to show dead air where the decision was.
            'initialProposalId' => $this->firstPendingCardId(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function start(): array
    {
        return [
            'context' => $this->context,
            'conversationId' => $this->conversationId,
            'userId' => $this->authUser()->getKey(),
            'messages' => $this->messages,
            'hasMore' => $this->hasMoreMessages,
            'isTurnRunning' => $this->turnInFlight,
            'isSetup' => $this->isSetupConversation,
            'message' => $this->initialMessage,
            'prompt' => $this->initialPrompt,
            'model' => $this->initialModel ?? $this->authUser()->ai_preferences['default_model'] ?? 'auto',
            'pageContext' => ['type' => $this->pageContextType, 'id' => $this->pageContextId, 'label' => $this->pageContextLabel],
        ];
    }

    /**
     * The id the dock anchors on at first paint: the earliest still-pending
     * card in transcript order, matching what the client's own
     * syncActiveProposal() will dispatch a moment later.
     */
    private function firstPendingCardId(): ?string
    {
        foreach ($this->messages as $message) {
            foreach ($message['pending_actions'] ?? [] as $action) {
                if (is_array($action) && ($action['status'] ?? null) === 'pending' && isset($action['pending_action_id'])) {
                    return (string) $action['pending_action_id'];
                }
            }
        }

        return null;
    }
}
