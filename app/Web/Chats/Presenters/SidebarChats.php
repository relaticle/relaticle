<?php

declare(strict_types=1);

namespace App\Web\Chats\Presenters;

use App\Filament\Pages\ChatConversation;
use App\Models\User;
use Illuminate\Support\Collection;
use Relaticle\Chat\Queries\ConversationsQuery;
use stdClass;

/**
 * @phpstan-type Chat array{id: string, title: string, url: string, renameUrl: string, deleteUrl: string}
 */
final readonly class SidebarChats
{
    private const int SHOWN = 7;

    public function __construct(private ConversationsQuery $conversations) {}

    /**
     * @return array{items: list<Chat>, hasMore: bool}
     */
    public function recent(User $user): array
    {
        $recent = $this->conversations->recent($user, self::SHOWN + 1);

        return [
            'items' => $this->rows($recent->take(self::SHOWN)),
            'hasMore' => $recent->count() > self::SHOWN,
        ];
    }

    /**
     * @return list<Chat>
     */
    public function all(User $user, string $search): array
    {
        return $this->rows($search === '' ? $this->conversations->recent($user) : $this->conversations->search($user, $search));
    }

    /**
     * @param  Collection<int, stdClass>  $chats
     * @return list<Chat>
     */
    private function rows(Collection $chats): array
    {
        return array_values($chats->map(static fn (stdClass $chat): array => [
            'id' => (string) $chat->id,
            'title' => $chat->title ?: __('Untitled chat'),
            'url' => ChatConversation::getUrl(['conversationId' => $chat->id]),
            'renameUrl' => route('chat.rename', ['conversationId' => $chat->id]),
            'deleteUrl' => route('chat.conversations.destroy', ['conversation' => $chat->id]),
        ])->all());
    }
}
