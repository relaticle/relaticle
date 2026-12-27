<?php

declare(strict_types=1);

namespace Relaticle\Chat\Actions;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Chat\Jobs\GenerateConversationTitle;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Services\AiModelResolver;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Chat\Support\ChatAttachment;
use Relaticle\Chat\Support\ConversationTitleGate;
use Relaticle\Chat\Support\ModelDescriptor;
use Relaticle\Chat\Support\RecordReferenceResolver;
use Relaticle\Chat\Support\TurnPresence;
use stdClass;

final readonly class StartChatTurn
{
    public function __construct(
        private CreditService $creditService,
        private AiModelResolver $modelResolver,
        private MarkAttachmentSent $markAttachmentSent,
    ) {}

    /**
     * @param  array<string, mixed>  $document
     * @param  list<array{type: string, id: string, label: string}>  $mentions
     * @param  array<string, mixed>|null  $pageContext
     */
    public function execute(
        User $user,
        Workspace $workspace,
        string $conversationId,
        string $message,
        string $text,
        array $document,
        ?string $model,
        array $mentions = [],
        ?array $pageContext = null,
        ?ChatAttachment $attachment = null,
        ?string $nextStep = null,
    ): ?string {
        $this->authorizeTurn($user, $workspace, $conversationId);

        $turnId = (string) Str::ulid();

        if (! $this->creditService->reserveCredit($workspace, reservationKey: "reserve-{$turnId}", conversationId: $conversationId, userId: (string) $user->getKey())) {
            return null;
        }

        $this->bindWorkspace($user, $workspace, $conversationId);

        $resolved = $this->modelResolver->resolve($user, $model);
        $pageContext = $this->resolvePageContext($pageContext, $user, $workspace);

        $this->maybeTitleConversation($conversationId, $text, $attachment, $resolved, $pageContext);

        TurnPresence::begin(
            $conversationId,
            turnId: $turnId,
            message: $text,
            document: $document,
            mentions: $mentions,
            pageContext: $pageContext,
        );

        dispatch(new ProcessChatMessage(
            user: $user,
            workspace: $workspace,
            message: $message,
            conversationId: $conversationId,
            resolved: $resolved,
            mentions: $mentions,
            document: $document,
            pageContext: $pageContext,
            turnId: $turnId,
            attachment: $attachment?->meta(),
            nextStep: $nextStep,
        ));

        if ($attachment instanceof ChatAttachment) {
            $this->markAttachmentSent->execute($attachment);
        }

        return $turnId;
    }

    private function authorizeTurn(User $user, Workspace $workspace, string $conversationId): void
    {
        abort_unless($workspace->is($user->currentWorkspace) && $user->belongsToWorkspace($workspace), 403);

        $row = DB::table('agent_conversations')->where('id', $conversationId)->first();

        abort_if($row === null, 404);

        $this->assertOwnedConversation($row, $user, $workspace);
    }

    private function assertOwnedConversation(stdClass $row, User $user, Workspace $workspace): void
    {
        abort_if(
            $row->participant_type !== $user->getMorphClass()
                || $row->participant_id !== (string) $user->getKey()
                || ($row->workspace_id !== null && $row->workspace_id !== $workspace->getKey()),
            403
        );
    }

    private function bindWorkspace(User $user, Workspace $workspace, string $conversationId): void
    {
        DB::transaction(function () use ($conversationId, $user, $workspace): void {
            $row = DB::table('agent_conversations')
                ->where('id', $conversationId)
                ->lockForUpdate()
                ->first();

            abort_if($row === null, 404);

            $this->assertOwnedConversation($row, $user, $workspace);

            if ($row->workspace_id !== null) {
                return;
            }

            DB::table('agent_conversations')
                ->where('id', $conversationId)
                ->update(['workspace_id' => $workspace->getKey(), 'updated_at' => now()]);
        });
    }

    // Races the turn so a long answer never sits in the sidebar under a truncated
    // sentence; ConversationTitleGate never re-titles a chat the user has named.
    /**
     * @param  array{provider: string|null, model: string|null}  $resolved
     * @param  array{type: string, id: string, label: string}|null  $pageContext
     */
    private function maybeTitleConversation(string $conversationId, string $text, ?ChatAttachment $attachment, array $resolved, ?array $pageContext): void
    {
        $message = $attachment instanceof ChatAttachment && $text === '' ? $attachment->name() : $text;
        $provisional = ConversationTitleGate::beforeTurn($conversationId, $message);

        if ($provisional === null) {
            return;
        }

        $provider = $resolved['provider'];

        dispatch(new GenerateConversationTitle(
            conversationId: $conversationId,
            provisionalTitle: $provisional,
            message: $message,
            provider: $provider,
            pageContext: $pageContext,
            model: ModelDescriptor::isSelfHostedProvider($provider) ? $resolved['model'] : null,
        ));
    }

    // The client payload is untrusted, so the record is re-read under the workspace and
    // the view policy: a forged id for another workspace's record yields null.
    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{type: string, id: string, label: string}|null
     */
    private function resolvePageContext(?array $payload, User $user, Workspace $workspace): ?array
    {
        if ($payload === null) {
            return null;
        }

        $type = $payload['type'] ?? null;
        $id = $payload['id'] ?? null;

        if (! is_string($type) || ! is_string($id) || $type === '' || $id === '') {
            return null;
        }

        /** @var class-string<Model>|null $modelClass */
        $modelClass = in_array($type, RecordReferenceResolver::CHIP_TYPES, true)
            ? Relation::getMorphedModel($type)
            : null;

        if ($modelClass === null) {
            return null;
        }

        $record = $modelClass::query()
            ->whereBelongsTo($workspace)
            ->whereKey($id)
            ->first();

        if ($record === null || $user->cannot('view', $record)) {
            return null;
        }

        $label = $record->getAttribute('name') ?? $record->getAttribute('title');

        return [
            'type' => $type,
            'id' => (string) $record->getKey(),
            'label' => is_string($label) ? $label : '(unnamed)',
        ];
    }
}
