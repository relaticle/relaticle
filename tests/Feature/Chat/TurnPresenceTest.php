<?php

declare(strict_types=1);

use App\Actions\Task\CreateTask;
use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Relaticle\Chat\Enums\MessageOrigin;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Http\Controllers\TranscriptController;
use Relaticle\Chat\Http\Presenters\OpenedChat;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\TurnContinuationService;
use Relaticle\Chat\Support\TurnPresence;
use Tests\Helpers\ChatDocument;

mutates(TurnPresence::class, ChatPageController::class, TranscriptController::class, OpenedChat::class, TurnContinuationService::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $this->workspace->getKey()], [
        'workspace_id' => $this->workspace->getKey(),
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);
});

function turnPresenceSeedConversation(User $user): string
{
    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->currentWorkspace->getKey(),
        'title' => 'T',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $conversationId;
}

/** @param array<string, mixed> $overrides */
function turnPresenceSeedMessage(User $user, string $conversationId, array $overrides = []): void
{
    DB::table('agent_conversation_messages')->insert(array_merge([
        'id' => (string) Str::ulid(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'user',
        'content' => 'earlier message',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now()->subMinutes(5),
        'updated_at' => now()->subMinutes(5),
    ], $overrides));
}

function turnPresenceSeedPendingAction(User $user, string $conversationId): string
{
    $pending = PendingAction::query()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'action_class' => CreateTask::class,
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'task',
        'action_data' => ['title' => 'Follow up'],
        'display_data' => ['title' => 'Create Task', 'summary' => 'Create task "Follow up"'],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    return (string) $pending->getKey();
}

it('marks the turn in flight when a message is sent', function (): void {
    Queue::fake();
    $conversationId = turnPresenceSeedConversation($this->user);

    $this->postJson(route('chat.send'), [
        'document' => ChatDocument::fromText('update categories for all contacts'),
        'conversation_id' => $conversationId,
    ])->assertOk();

    Queue::assertPushed(ProcessChatMessage::class);

    $presence = TurnPresence::current($conversationId);

    expect($presence)->not->toBeNull()
        ->and($presence['origin'])->toBe(MessageOrigin::Typed->value)
        ->and($presence['message'])->toBe('update categories for all contacts');
});

it('restores the in-flight user message and streaming flag on reload', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);
    turnPresenceSeedMessage($this->user, $conversationId);

    TurnPresence::begin($conversationId, turnId: 'turn-a', message: 'random');

    $opened = $this->getJson(route('chat.conversations.show', $conversationId))->assertOk()->assertJsonPath('isTurnRunning', true);

    $messages = $opened->json('messages');
    $last = end($messages);

    expect($last['role'])->toBe('user')
        ->and($last['content'])->toBe('random');
});

it('docks proposals whose carrying assistant message is not persisted yet', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);
    turnPresenceSeedMessage($this->user, $conversationId);
    $pendingId = turnPresenceSeedPendingAction($this->user, $conversationId);

    TurnPresence::begin($conversationId, turnId: 'turn-a', message: 'random');

    $messages = $this->getJson(route('chat.conversations.show', $conversationId))->assertOk()->json('messages');

    $last = end($messages);

    expect($last['role'])->toBe('assistant')
        ->and($last['pending_actions'][0]['pending_action_id'])->toBe($pendingId)
        ->and($last['pending_actions'][0]['status'])->toBe('pending');
});

it('skips the injection once the turn is persisted but the marker lingers', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);

    TurnPresence::begin($conversationId, turnId: 'turn-a', message: 'random');

    turnPresenceSeedMessage($this->user, $conversationId, [
        'content' => 'random',
        'created_at' => now()->addSecond(),
        'updated_at' => now()->addSecond(),
    ]);

    $opened = $this->getJson(route('chat.conversations.show', $conversationId))->assertOk()->assertJsonPath('isTurnRunning', false);

    expect($opened->json('messages'))->toHaveCount(1);
});

it('shows a continuation turn without injecting a user bubble', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);
    turnPresenceSeedMessage($this->user, $conversationId, ['role' => 'assistant', 'content' => 'Created it.']);

    TurnPresence::begin($conversationId, turnId: 'turn-a', message: '', origin: MessageOrigin::Resume);

    $messages = $this->getJson(route('chat.conversations.show', $conversationId))->assertOk()->assertJsonPath('isTurnRunning', true)->json('messages');

    expect($messages)->toHaveCount(1)
        ->and($messages[0]['role'])->toBe('assistant');
});

it('clears the marker when the job fails for good', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);

    TurnPresence::begin($conversationId, turnId: 'turn-a', message: 'doomed');

    $job = new ProcessChatMessage(
        user: $this->user,
        workspace: $this->workspace,
        message: 'doomed',
        conversationId: $conversationId,
        resolved: ['provider' => 'anthropic', 'model' => 'x', 'id' => 'x', 'source' => 'auto'],
        turnId: 'turn-a',
    );
    $job->failed(null);

    expect(TurnPresence::current($conversationId))->toBeNull();
});

it('keeps a newer turn marker when an older turn ends', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);

    TurnPresence::begin($conversationId, turnId: 'turn-b', message: 'newer send');

    TurnPresence::clear($conversationId, 'turn-a');

    expect(TurnPresence::current($conversationId)['message'] ?? null)->toBe('newer send');
});

it('never shows the turn in flight or the proposals of a chat the member cannot read', function (Closure $owner): void {
    $other = $owner->call($this);
    $conversationId = turnPresenceSeedConversation($other);
    $pendingId = turnPresenceSeedPendingAction($other, $conversationId);

    TurnPresence::begin($conversationId, turnId: 'turn-a', message: 'secret prompt');

    $read = $this->getJson(route('chat.conversations.show', $conversationId))->assertOk()
        ->assertJsonPath('messages', [])
        ->assertJsonPath('isTurnRunning', false)
        ->assertJsonPath('proposal', null);
    $page = $this->get(route('app.chats', ['workspace' => $this->workspace, 'conversationId' => $conversationId]))->assertRedirect();

    foreach ([$read, $page] as $response) {
        expect($response->getContent())->not->toContain($pendingId)->not->toContain('secret prompt');
    }
})->with([
    'a member of another workspace' => [fn (): User => User::factory()->withPersonalWorkspace()->create()],
    'a teammate' => [function (): User {
        $teammate = User::factory()->create();
        $this->workspace->users()->attach($teammate, ['role' => 'member']);
        $teammate->forceFill(['current_workspace_id' => $this->workspace->getKey()])->save();

        return $teammate;
    }],
]);

it('marks a continuation turn in flight when the assistant resumes', function (): void {
    Queue::fake();
    $conversationId = turnPresenceSeedConversation($this->user);

    $resumed = resolve(TurnContinuationService::class)
        ->resume($this->user, $conversationId, 'resolved-turn-a');

    expect($resumed)->toBeTrue();

    Queue::assertPushed(ProcessChatMessage::class);

    $presence = TurnPresence::current($conversationId);

    expect($presence)->not->toBeNull()
        ->and($presence['origin'])->toBe(MessageOrigin::Resume->value)
        ->and($presence['message'])->toBe('');
});

it('opens a chat on the card of its first pending proposal', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);
    turnPresenceSeedMessage($this->user, $conversationId);
    $pendingId = turnPresenceSeedPendingAction($this->user, $conversationId);

    $this->getJson(route('chat.conversations.show', $conversationId))->assertOk()
        ->assertJsonPath('proposal.state.pendingActionId', $pendingId)
        ->assertJsonPath('proposal.card.steps.0.name', 'Follow up');
    $this->get(route('app.chats', ['workspace' => $this->workspace, 'conversationId' => $conversationId]))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('start.proposal.state.pendingActionId', $pendingId));
});

it('opens a chat with no card when nothing is pending', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);
    turnPresenceSeedMessage($this->user, $conversationId);

    $this->getJson(route('chat.conversations.show', $conversationId))->assertOk()->assertJsonPath('proposal', null);
});

it('reports a turn in flight until it ends', function (): void {
    $conversationId = turnPresenceSeedConversation($this->user);

    $this->getJson(route('chat.turn', $conversationId))->assertOk()->assertExactJson(['in_flight' => false]);

    TurnPresence::begin($conversationId, turnId: 'turn-a', message: 'hello');

    $this->getJson(route('chat.turn', $conversationId))->assertOk()->assertExactJson(['in_flight' => true]);

    TurnPresence::clear($conversationId, 'turn-a');

    $this->getJson(route('chat.turn', $conversationId))->assertOk()->assertExactJson(['in_flight' => false]);
});

it('never reports a teammate conversation turn', function (): void {
    $teammate = User::factory()->create();
    $this->workspace->users()->attach($teammate, ['role' => 'member']);
    $teammate->forceFill(['current_workspace_id' => $this->workspace->getKey()])->save();

    $conversationId = turnPresenceSeedConversation($teammate);
    TurnPresence::begin($conversationId, turnId: 'turn-a', message: 'teammate secret prompt');

    $this->getJson(route('chat.turn', $conversationId))->assertNotFound();
});
