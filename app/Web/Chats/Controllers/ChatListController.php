<?php

declare(strict_types=1);

namespace App\Web\Chats\Controllers;

use App\Models\User;
use App\Web\Chats\Presenters\SidebarChats;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ChatListController
{
    private const int LONGEST = 255;

    public function __invoke(#[CurrentUser] User $user, Request $request, SidebarChats $chats): JsonResponse
    {
        return response()->json(['chats' => $chats->all($user, $request->string('q')->trim()->limit(self::LONGEST, '')->toString())]);
    }
}
