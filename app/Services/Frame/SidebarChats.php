<?php

declare(strict_types=1);

namespace App\Services\Frame;

use App\Filament\Pages\ChatConversation;
use App\Models\User;
use Relaticle\Chat\Queries\ConversationsQuery;
use stdClass;

final readonly class SidebarChats
{
    private const int SHOWN = 7;

    public function __construct(private ConversationsQuery $conversations) {}

    /**
     * @return array{items: list<array{id: string, title: string, url: string, renameUrl: string, deleteUrl: string}>, hasMore: bool}
     */
    public function recent(User $user): array
    {
        $recent = $this->conversations->recent($user, self::SHOWN + 1);

        return [
            'items' => array_values($recent->take(self::SHOWN)->map(static fn (stdClass $chat): array => [
                'id' => (string) $chat->id,
                'title' => $chat->title ?: __('Untitled chat'),
                'url' => ChatConversation::getUrl(['conversationId' => $chat->id]),
                'renameUrl' => route('chat.rename', ['conversationId' => $chat->id]),
                'deleteUrl' => route('chat.conversations.destroy', ['conversation' => $chat->id]),
            ])->all()),
            'hasMore' => $recent->count() > self::SHOWN,
        ];
    }
}
