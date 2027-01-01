<?php

declare(strict_types=1);

namespace App\Web\Chats\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\Chat\Http\Presenters\ChatClient;

final readonly class ChatPanelController
{
    public function __invoke(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ChatClient $client): JsonResponse
    {
        return response()->json($client->forUser($user, $workspace));
    }
}
