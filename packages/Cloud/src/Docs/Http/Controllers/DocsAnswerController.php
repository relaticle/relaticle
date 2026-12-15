<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use App\Filament\Pages\ChatConversation;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\Chat\Actions\CreateConversation;
use Relaticle\Chat\Actions\DeleteConversation;
use Relaticle\Chat\Actions\StartChatTurn;
use Relaticle\Chat\Http\Responses\CreditsExhaustedResponse;
use Relaticle\Chat\Models\AgentConversationMessage;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Queries\ConversationsQuery;
use Relaticle\Chat\Services\TipTapDocumentParser;
use Relaticle\Chat\Support\TurnPresence;
use stdClass;

final readonly class DocsAnswerController
{
    public function __construct(
        private CreateConversation $createConversation,
        private StartChatTurn $startChatTurn,
        private TipTapDocumentParser $documentParser,
        private CreditsExhaustedResponse $creditsExhausted,
        private ConversationsQuery $conversations,
        private DeleteConversation $deleteConversation,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $query = $request->validate(['query' => ['required', 'string', 'min:3', 'max:500']])['query'];

        /** @var User $user */
        $user = $request->user();
        $workspace = $user->currentWorkspace;

        abort_unless($workspace instanceof Workspace, 403);

        $conversationId = (string) $this->createConversation->execute($user, $workspace, $query)->getKey();

        $turnId = $this->startChatTurn->execute(
            user: $user,
            workspace: $workspace,
            conversationId: $conversationId,
            message: $query,
            text: $query,
            document: $this->documentParser->buildFromText($query, [], $workspace),
            model: null,
        );

        if ($turnId === null) {
            $this->deleteConversation->execute($user, $conversationId);

            return $this->creditsExhausted->for($workspace);
        }

        return response()->json([
            'conversation_id' => $conversationId,
            'continue_url' => $this->continueUrl($conversationId, $workspace),
        ]);
    }

    public function show(Request $request, string $conversation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($this->conversations->find($user, $conversation) instanceof stdClass, 404);

        $reply = AgentConversationMessage::query()
            ->visibleTo($user, $conversation)
            ->where('role', 'assistant')
            ->orderByDesc('id')
            ->toBase()
            ->first(['content', 'meta']);

        $failed = $reply === null || (json_decode((string) $reply->meta, true)['error'] ?? false) === true;

        $status = match (true) {
            TurnPresence::current($conversation) !== null => 'running',
            PendingAction::query()->where('conversation_id', $conversation)->pending()->exists() => 'needs_review',
            $failed => 'failed',
            default => 'done',
        };

        return response()->json([
            'status' => $status,
            'answer' => $status === 'running' ? null : $reply?->content,
            'continue_url' => $this->continueUrl($conversation, $user->currentWorkspace),
        ]);
    }

    private function continueUrl(string $conversationId, Workspace $workspace): string
    {
        return ChatConversation::getUrl(['conversationId' => $conversationId, 'tenant' => $workspace], panel: 'app');
    }
}
