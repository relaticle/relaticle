<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\Chat\Actions\StartChatTurn;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Http\Controllers\ChatController;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Services\CreditService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Helpers\ChatDocument;

mutates(ChatController::class, StartChatTurn::class, ProcessChatMessage::class);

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

it('returns 404 when the supplied conversation_id does not exist', function (): void {
    $clientId = '019dded5-aaaa-7bbb-8ccc-444400000000';

    $this->postJson(route('chat.send'), [
        'document' => ChatDocument::fromText('hi'),
        'conversation_id' => $clientId,
    ])->assertStatus(404);

    expect(DB::table('agent_conversations')->where('id', $clientId)->exists())->toBeFalse();
});

it('rejects a client-supplied conversation_id that already belongs to another user', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $sharedId = '019dded5-bbbb-7bbb-8ccc-555500000000';

    DB::table('agent_conversations')->insert([
        'id' => $sharedId,
        'participant_type' => 'user',
        'participant_id' => $owner->getKey(),
        'workspace_id' => $owner->currentWorkspace->getKey(),
        'title' => 'private',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->postJson(route('chat.send'), [
        'document' => ChatDocument::fromText('hi'),
        'conversation_id' => $sharedId,
    ]);

    $response->assertStatus(403);
});

it('sends an account scheduled for deletion to the deletion page instead of starting a turn', function (): void {
    Queue::fake();
    $this->user->forceFill(['scheduled_deletion_at' => now()->addDays(30)])->save();

    $this->postJson(route('chat.conversations.create'), ['document' => ChatDocument::fromText('hi')])
        ->assertRedirect(route('filament.app.scheduled-deletion'));

    expect(DB::table('agent_conversations')->where('participant_id', $this->user->getKey())->exists())->toBeFalse();
});

it('refuses a turn in a current workspace the user is not a member of', function (): void {
    Queue::fake();
    $foreignWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $foreignWorkspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);
    $this->user->forceFill(['current_workspace_id' => $foreignWorkspace->getKey()])->save();
    $this->actingAs($this->user->fresh());

    $conversationId = $this->postJson(route('chat.conversations.create'), ['document' => ChatDocument::fromText('hi')])
        ->json('conversation_id') ?? (string) Str::uuid();
    $this->postJson(route('chat.send', ['conversation' => $conversationId]), ['document' => ChatDocument::fromText('hi')])
        ->assertForbidden();

    Queue::assertNotPushed(ProcessChatMessage::class);
    expect(AiCreditBalance::query()->where('workspace_id', $foreignWorkspace->getKey())->value('credits_remaining'))->toBe(100);
});

it('rejects a client-supplied conversation_id pinned to a different workspace', function (): void {
    $otherWorkspace = Workspace::factory()->create();
    $crossWorkspaceId = '019dded5-cccc-7bbb-8ccc-666600000000';

    DB::table('agent_conversations')->insert([
        'id' => $crossWorkspaceId,
        'participant_type' => 'user',
        'participant_id' => $this->user->getKey(),
        'workspace_id' => $otherWorkspace->getKey(),
        'title' => 'cross-workspace',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->postJson(route('chat.send'), [
        'document' => ChatDocument::fromText('hi'),
        'conversation_id' => $crossWorkspaceId,
    ]);

    $response->assertStatus(403);
});

it('rejects malformed conversation_id', function (): void {
    $response = $this->postJson(route('chat.send'), [
        'document' => ChatDocument::fromText('hi'),
        'conversation_id' => 'not-a-uuid',
    ]);

    $response->assertStatus(422);
});

it('returns 422 when conversation_id is missing', function (): void {
    $response = $this->postJson(route('chat.send'), [
        'document' => ChatDocument::fromText('hi'),
    ]);

    $response->assertStatus(422);
});

it('accepts a valid mentions array', function (): void {
    Queue::fake();
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Corp']);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => 'seed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->postJson(route('chat.send'), [
        'conversation_id' => $conversationId,
        'document' => ChatDocument::fromText('Tell me about ', [
            ['type' => 'company', 'id' => $company->id, 'label' => 'Acme Corp'],
        ]),
    ]);

    $response->assertOk();
    Queue::assertPushed(ProcessChatMessage::class, function (ProcessChatMessage $job) use ($company): bool {
        return count($job->mentions) === 1
            && $job->mentions[0]['id'] === $company->id
            && $job->mentions[0]['type'] === 'company'
            && $job->mentions[0]['label'] === 'Acme Corp';
    });
});

it('silently drops mentions whose records do not belong to the current workspace', function (): void {
    Queue::fake();
    $otherWorkspace = Workspace::factory()->create();
    $foreignCompany = Company::factory()->for($otherWorkspace)->create(['name' => 'Foreign Co']);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => 'seed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->postJson(route('chat.send'), [
        'conversation_id' => $conversationId,
        'document' => ChatDocument::fromText('Tell me about that company ', [
            ['type' => 'company', 'id' => $foreignCompany->id, 'label' => 'Foreign Co'],
        ]),
    ]);

    $response->assertOk();
    Queue::assertPushed(ProcessChatMessage::class, function (ProcessChatMessage $job): bool {
        return $job->mentions === [];
    });
});

function seedSendableConversation(): string
{
    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) test()->user->getKey(),
        'workspace_id' => test()->workspace->getKey(),
        'title' => 'seed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $conversationId;
}

it('records which setup button sent a message', function (): void {
    Queue::fake();
    $conversationId = seedSendableConversation();

    $this->postJson(route('chat.send'), [
        'conversation_id' => $conversationId,
        'document' => ChatDocument::fromText('Pick who to work on first'),
        'next_step' => 'pick_first',
    ])->assertOk();

    Queue::assertPushed(ProcessChatMessage::class, fn (ProcessChatMessage $job): bool => $job->nextStep === 'pick_first');

    CrmAssistant::fake(['Done.']);
    Queue::pushed(ProcessChatMessage::class)->sole()->handle(resolve(CreditService::class));

    $userRow = DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationId)
        ->where('role', 'user')
        ->sole();

    expect(json_decode((string) $userRow->meta, true)['next_step'])->toBe('pick_first');
});

it('leaves the user row without a next step when no button sent the message', function (): void {
    Queue::fake();
    $conversationId = seedSendableConversation();

    $this->postJson(route('chat.send'), [
        'conversation_id' => $conversationId,
        'document' => ChatDocument::fromText('Typed by hand'),
    ])->assertOk();

    CrmAssistant::fake(['Done.']);
    Queue::pushed(ProcessChatMessage::class)->sole()->handle(resolve(CreditService::class));

    $userRow = DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationId)
        ->where('role', 'user')
        ->sole();

    expect(json_decode((string) $userRow->meta, true))->not->toHaveKey('next_step');
});

it('rejects a malformed next step id', function (string $nextStep): void {
    Queue::fake();

    $this->postJson(route('chat.send'), [
        'conversation_id' => seedSendableConversation(),
        'document' => ChatDocument::fromText('hi'),
        'next_step' => $nextStep,
    ])->assertStatus(422)->assertJsonValidationErrors('next_step');

    Queue::assertNothingPushed();
})->with([
    'spaces and punctuation' => ['Pick First!'],
    'uppercase' => ['PICK_FIRST'],
    'too long' => [str_repeat('a', 41)],
]);

it('runs a job serialized before the next step and claim key existed', function (): void {
    Queue::fake();
    $conversationId = seedSendableConversation();

    $this->postJson(route('chat.send'), [
        'conversation_id' => $conversationId,
        'document' => ChatDocument::fromText('Queued before the deploy'),
    ])->assertOk();

    $payload = Queue::pushed(ProcessChatMessage::class)->sole()->__serialize();
    unset($payload['nextStep'], $payload['claimKey']);

    $legacy = (new ReflectionClass(ProcessChatMessage::class))->newInstanceWithoutConstructor();
    $legacy->__unserialize($payload);

    CrmAssistant::fake(['Done.']);
    $legacy->handle(resolve(CreditService::class));

    $userRow = DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationId)
        ->where('role', 'user')
        ->sole();

    expect((new ReflectionProperty($legacy, 'nextStep'))->isInitialized($legacy))->toBeFalse()
        ->and(json_decode((string) $userRow->meta, true))->not->toHaveKey('next_step');
});

it('refuses to start a turn in a conversation bound to another workspace of the same user', function (): void {
    withHostedBilling();
    Queue::fake();
    $otherWorkspace = Workspace::factory()->create();
    $this->user->workspaces()->attach($otherWorkspace, ['role' => 'member']);
    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => $this->user->getMorphClass(),
        'participant_id' => $this->user->getKey(),
        'workspace_id' => $otherWorkspace->getKey(),
        'title' => 'other workspace',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn (): ?string => resolve(StartChatTurn::class)->execute(
        user: $this->user,
        workspace: $this->workspace,
        conversationId: $conversationId,
        message: 'hi',
        text: 'hi',
        document: ChatDocument::fromText('hi'),
        model: null,
    ))->toThrow(fn (HttpException $e): bool => $e->getStatusCode() === 403);

    Queue::assertNotPushed(ProcessChatMessage::class);
    expect(DB::table('ai_credit_transactions')->where('type', AiCreditType::Reservation->value)->exists())->toBeFalse();
});

it('refuses to start a turn in a workspace that is not the user\'s current one', function (): void {
    withHostedBilling();
    Queue::fake();
    $otherWorkspace = Workspace::factory()->create();
    $this->user->workspaces()->attach($otherWorkspace, ['role' => 'member']);
    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => $this->user->getMorphClass(),
        'participant_id' => $this->user->getKey(),
        'workspace_id' => null,
        'title' => 'unbound',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn (): ?string => resolve(StartChatTurn::class)->execute(
        user: $this->user,
        workspace: $otherWorkspace,
        conversationId: $conversationId,
        message: 'hi',
        text: 'hi',
        document: ChatDocument::fromText('hi'),
        model: null,
    ))->toThrow(fn (HttpException $e): bool => $e->getStatusCode() === 403);

    Queue::assertNotPushed(ProcessChatMessage::class);
    expect(DB::table('ai_credit_transactions')->where('type', AiCreditType::Reservation->value)->exists())->toBeFalse()
        ->and(DB::table('agent_conversations')->where('id', $conversationId)->value('workspace_id'))->toBeNull();
});

it('starts a turn for a caller other than the controller', function (): void {
    withHostedBilling();
    Queue::fake();
    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => $this->user->getMorphClass(),
        'participant_id' => $this->user->getKey(),
        'workspace_id' => null,
        'title' => 'hi',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = resolve(StartChatTurn::class)->execute(
        user: $this->user,
        workspace: $this->workspace,
        conversationId: $conversationId,
        message: 'hi',
        text: 'hi',
        document: ChatDocument::fromText('hi'),
        model: null,
    );

    Queue::assertPushed(ProcessChatMessage::class, fn (ProcessChatMessage $job): bool => $job->turnId === $turnId
        && $job->conversationId === $conversationId);
    expect(DB::table('ai_credit_transactions')->where('type', AiCreditType::Reservation->value)->where('idempotency_key', "reserve-{$turnId}")->exists())->toBeTrue()
        ->and(DB::table('agent_conversations')->where('id', $conversationId)->value('workspace_id'))->toBe($this->workspace->getKey());
});
