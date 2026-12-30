<?php

declare(strict_types=1);

namespace App\Web\Chats\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\Chat\Services\ChatClient;

final readonly class ChatPanelController
{
    public function __invoke(#[CurrentUser] User $user, CurrentWorkspace $current, ChatClient $client): JsonResponse
    {
        $workspace = $current->get();

        abort_if(! $workspace instanceof Workspace, 404);

        return response()->json($client->forUser($user, $workspace));
    }
}
