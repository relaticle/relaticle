<?php

declare(strict_types=1);

namespace Relaticle\Chat\Actions;

use App\Models\User;
use Relaticle\Chat\Models\ChatMessageFeedback;
use stdClass;

final readonly class RateMessage
{
    /**
     * @param  stdClass  $message  the `id`, `conversation_id` and `meta` of an answer the user owns
     * @param  array{rating: string, category?: ?string, comment?: ?string}  $feedback
     */
    public function execute(User $user, stdClass $message, array $feedback): ChatMessageFeedback
    {
        $meta = json_decode((string) ($message->meta ?? '{}'), true);
        $comment = trim((string) ($feedback['comment'] ?? ''));

        return ChatMessageFeedback::query()->updateOrCreate(
            [
                'user_id' => $user->getKey(),
                'message_id' => $message->id,
            ],
            [
                'workspace_id' => $user->current_workspace_id,
                'conversation_id' => (string) $message->conversation_id,
                'rating' => $feedback['rating'],
                'category' => $feedback['category'] ?? null,
                'comment' => $comment === '' ? null : $comment,
                'model' => is_array($meta) && is_string($meta['model'] ?? null) ? $meta['model'] : null,
            ],
        );
    }
}
