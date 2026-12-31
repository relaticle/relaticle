<?php

declare(strict_types=1);

namespace App\Web\Chats\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Enums\PhoneTab;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Chats\ViewModels\ChatPageViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\Chat\Http\Presenters\ChatClient;
use Relaticle\Chat\Queries\ConversationsQuery;
use Relaticle\Chat\Services\Transcript;
use stdClass;

final readonly class ChatPageController
{
    public function show(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ConversationsQuery $conversations, ChatClient $client, Transcript $transcript, ?string $conversationId = null): Response|RedirectResponse
    {
        $conversation = $conversationId === null ? null : $conversations->find($user, $conversationId);

        // The chat is deleted, or it is somebody else's.
        if ($conversationId !== null && ! $conversation instanceof stdClass) {
            return redirect()->to(PhoneTab::Rela->url());
        }

        return Inertia::render('Chats/Show', new ChatPageViewModel(
            $user,
            $workspace,
            $conversation,
            $request->string('prompt')->trim()->toString(),
            $request->string('model')->toString(),
            $client,
            $transcript,
        ));
    }
}
