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
use Relaticle\Chat\Support\RecordReferenceResolver;
use Relaticle\Chat\Support\TurnPresence;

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
        $turnId = (string) Str::ulid();

        if (! $this->creditService->reserveCredit($workspace, reservationKey: "reserve-{$turnId}", conversationId: $conversationId, userId: (string) $user->getKey())) {
            return null;
        }

        $this->bindWorkspace($user, $workspace, $conversationId);

        $resolved = $this->modelResolver->resolve($user, $model);
        $pageContext = $this->resolvePageContext($pageContext, $user);

        $this->maybeTitleConversation(
            $conversationId,
            $attachment instanceof ChatAttachment && $text === '' ? $attachment->name() : $text,
            $resolved['provider'],
            $pageContext,
        );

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

    private function bindWorkspace(User $user, Workspace $workspace, string $conversationId): void
    {
        DB::transaction(function () use ($conversationId, $user, $workspace): void {
            $row = DB::table('agent_conversations')
                ->where('id', $conversationId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return;
            }

            abort_if(
                $row->participant_type !== $user->getMorphClass()
                    || $row->participant_id !== (string) $user->getKey(),
                403
            );

            if ($row->workspace_id !== null) {
                return;
            }

            DB::table('agent_conversations')
                ->where('id', $conversationId)
                ->update(['workspace_id' => $workspace->getKey(), 'updated_at' => now()]);
        });
    }

    /**
     * Title the conversation from the message that just arrived, racing the turn
     * rather than waiting for it. A chat that streams for a minute should not sit
     * in the sidebar under a truncated sentence for that whole minute.
     *
     * ConversationTitleGate decides whether there is anything to do: it returns
     * the provisional title (the opening message, sanitized) only while the
     * stored title still IS that, and only for the conversation's first few typed
     * messages. That single condition carries two rules, a chat the user has
     * named is never re-titled, and a chat whose opener carried no topic stays
     * eligible, so the next few messages get a chance to name it instead of it
     * being stuck on "hey" forever.
     *
     * @param  array{type: string, id: string, label: string}|null  $pageContext
     */
    private function maybeTitleConversation(string $conversationId, string $message, ?string $provider, ?array $pageContext): void
    {
        $provisional = ConversationTitleGate::beforeTurn($conversationId, $message);

        if ($provisional === null) {
            return;
        }

        dispatch(new GenerateConversationTitle(
            conversationId: $conversationId,
            provisionalTitle: $provisional,
            message: $message,
            provider: $provider,
            pageContext: $pageContext,
        ));
    }

    /**
     * Resolve the record the user was viewing when they sent the message.
     *
     * The client payload is untrusted: it names a type and id, and nothing
     * more. Both are re-resolved here under workspace scope and the view policy,
     * exactly as BaseReadShowTool does, so a forged id for another workspace's
     * record yields null rather than leaking a label.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array{type: string, id: string, label: string}|null
     */
    private function resolvePageContext(?array $payload, User $user): ?array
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
            ->whereBelongsTo($user->currentWorkspace)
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
