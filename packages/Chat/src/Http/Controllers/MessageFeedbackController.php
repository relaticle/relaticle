<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\Chat\Actions\ClearMessageRating;
use Relaticle\Chat\Actions\RateMessage;
use Relaticle\Chat\Models\AgentConversationMessage;
use Relaticle\Chat\Models\ChatMessageFeedback;
use Relaticle\Chat\Support\ChatTelemetry;

final class MessageFeedbackController
{
    /**
     * Upsert the current user's rating of an assistant message. A second POST
     * with the same rating refreshes category/comment; switching rating
     * replaces it, so there is always one row per (user, message).
     */
    public function store(Request $request, string $messageId, RateMessage $rate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{rating: string, category?: ?string, comment?: ?string} $validated */
        $validated = $request->validate([
            'rating' => ['required', 'string', Rule::in([ChatMessageFeedback::RATING_UP, ChatMessageFeedback::RATING_DOWN])],
            'category' => ['nullable', 'string', Rule::in(ChatMessageFeedback::CATEGORIES)],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $message = $this->ownAssistantMessage($user, $messageId);

        abort_if(! $message instanceof \stdClass, 404);

        $feedback = $rate->execute($user, $message, $validated);

        ChatTelemetry::breadcrumb('feedback.recorded', [
            'rating' => $feedback->rating,
            'category' => $feedback->category,
        ]);

        return response()->json([
            'rating' => $feedback->rating,
            'category' => $feedback->category,
            'comment' => $feedback->comment,
        ]);
    }

    /**
     * Retract the current user's rating (clicking the active thumb again).
     */
    public function destroy(Request $request, string $messageId, ClearMessageRating $clear): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_if(! $this->ownAssistantMessage($user, $messageId) instanceof \stdClass, 404);

        $clear->execute($user, $messageId);

        return response()->json(['rating' => null]);
    }

    private function ownAssistantMessage(User $user, string $messageId): ?\stdClass
    {
        return AgentConversationMessage::query()
            ->ownedBy($user)
            ->whereKey($messageId)
            ->where('role', 'assistant')
            ->toBase()
            ->first(['id', 'conversation_id', 'meta']);
    }
}
