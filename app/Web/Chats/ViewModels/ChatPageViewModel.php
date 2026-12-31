<?php

declare(strict_types=1);

namespace App\Web\Chats\ViewModels;

use App\Enums\PhoneTab;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Str;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\Chat\Http\Presenters\ChatClient;
use Relaticle\Chat\Http\Presenters\OpenedChat;
use Relaticle\Chat\Support\TitleSanitizer;
use stdClass;

final readonly class ChatPageViewModel implements ProvidesInertiaProperties
{
    /**
     * The message box refuses anything longer.
     */
    private const int LONGEST_PROMPT = 5000;

    public function __construct(
        private User $user,
        private Workspace $workspace,
        private ?stdClass $conversation,
        private string $prompt,
        private string $model,
        private ChatClient $client,
        private OpenedChat $chat,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'client' => fn (): array => $this->client->forUser($this->user, $this->workspace),
            'start' => $this->start(...),
            'title' => fn (): string => TitleSanitizer::clean((string) $this->conversation?->title) ?: __('New chat'),
            'urls' => ['home' => PhoneTab::Home->url(), 'new' => PhoneTab::Rela->url()],
            'strings' => ['chat' => ['history' => __('filament/panel.phone.history'), 'new' => __('New chat')]],
        ];
    }

    /**
     * A prompt from the address fills the message box and waits there. A link that sent it could spend a credit of a workspace
     * before its owner had read what it says.
     *
     * @return array<string, mixed>
     */
    private function start(): array
    {
        $opened = $this->conversation instanceof stdClass
            ? $this->chat->of($this->user, (string) $this->conversation->id)
            : ['messages' => [], 'hasMore' => false, 'isTurnRunning' => false, 'isSetup' => false, 'proposal' => null];

        return [
            ...$opened,
            'context' => 'conversation',
            'conversationId' => $this->conversation?->id,
            'userId' => $this->user->getKey(),
            'prompt' => $this->prompt === '' ? null : Str::limit($this->prompt, self::LONGEST_PROMPT, ''),
            'model' => $this->model === '' ? ($this->user->ai_preferences['default_model'] ?? 'auto') : $this->model,
        ];
    }
}
