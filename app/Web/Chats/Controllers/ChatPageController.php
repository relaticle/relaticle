<?php

declare(strict_types=1);

namespace App\Web\Chats\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Enums\PhoneTab;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Chats\ViewModels\ChatPageViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\Chat\Http\Presenters\ChatClient;
use Relaticle\Chat\Http\Presenters\OpenedChat;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Queries\ConversationsQuery;
use stdClass;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final readonly class ChatPageController
{
    public function show(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ConversationsQuery $conversations, ChatClient $client, OpenedChat $chat, #[RouteParameter('conversationId')] ?string $conversationId = null): Response|RedirectResponse
    {
        $conversation = $conversationId === null ? null : $conversations->find($user, $conversationId);

        // The chat is deleted, or it is somebody else's.
        if ($conversationId !== null && ! $conversation instanceof stdClass) {
            return redirect()->to(PhoneTab::Rela->url());
        }

        // The assistant speaks first in an empty setup chat, and that turn costs a credit. Reading ahead waits for the click.
        abort_if($request->prefetch() && AgentConversation::query()->whereKey($conversationId)->setup()->whereDoesntHave('messages')->exists(), response()->noContent(HttpResponse::HTTP_TOO_EARLY));

        return Inertia::render('Chats/Show', new ChatPageViewModel(
            $user,
            $workspace,
            $conversation,
            $request->string('prompt')->trim()->toString(),
            $request->string('model')->toString(),
            $client,
            $chat,
        ));
    }
}
