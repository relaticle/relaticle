<?php

declare(strict_types=1);

namespace Relaticle\Chat\Actions;

use App\Models\User;
use Relaticle\Chat\Models\ChatMessageFeedback;

final readonly class ClearMessageRating
{
    public function execute(User $user, string $messageId): void
    {
        ChatMessageFeedback::query()
            ->where('user_id', $user->getKey())
            ->where('message_id', $messageId)
            ->delete();
    }
}
