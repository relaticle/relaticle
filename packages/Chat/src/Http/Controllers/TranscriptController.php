<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\Chat\Http\Presenters\OpenedChat;
use Relaticle\Chat\Services\Transcript;

final readonly class TranscriptController
{
    public function __construct(private Transcript $transcript) {}

    public function show(#[CurrentUser] User $user, OpenedChat $chat, string $conversationId): JsonResponse
    {
        return new JsonResponse($chat->of($user, $conversationId));
    }

    public function earlier(#[CurrentUser] User $user, Request $request, string $conversationId): JsonResponse
    {
        /** @var array{before: string} $validated */
        $validated = $request->validate(['before' => ['required', 'string', 'max:36']]);

        return new JsonResponse($this->transcript->earlier($user, $conversationId, $validated['before']));
    }

    public function reply(#[CurrentUser] User $user, string $conversationId): JsonResponse
    {
        return new JsonResponse(['reply' => $this->transcript->latestReply($user, $conversationId)]);
    }

    public function title(#[CurrentUser] User $user, string $conversationId): JsonResponse
    {
        return new JsonResponse(['title' => $this->transcript->title($user, $conversationId)]);
    }
}
