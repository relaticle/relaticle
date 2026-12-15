<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Filament\Pages\ChatConversation;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Http\Responses\CreditsExhaustedResponse;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Support\TurnPresence;
use Relaticle\Cloud\Docs\Http\Controllers\DocsAnswerController;
use Tests\Helpers\ChatDocument;

mutates(DocsAnswerController::class, CreditsExhaustedResponse::class);

function docsAnswerUser(int $credits = 100): User
{
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $user->currentWorkspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $user->currentWorkspace->getKey()], [
        'credits_remaining' => $credits,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    return $user;
}

function docsAnswerReply(User $user, string $conversationId, string $content, bool $failed = false): void
{
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => $user->getMorphClass(),
        'participant_id' => (string) $user->getKey(),
        'agent' => CrmAssistant::class,
        'role' => 'assistant',
        'content' => $content,
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '[]',
        'meta' => json_encode($failed ? ['error' => true] : [], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('refuses an answer without a session and calls no model', function (): void {
    Http::fake();
    Queue::fake();

    $this->postJson(route('docs.answer'), ['query' => 'How many rows can one import have?'])
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);

    $this->getJson(route('docs.answer.show', (string) Str::uuid7()))
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);

    Queue::assertNothingPushed();
    Http::assertNothingSent();
    expect(DB::table('ai_credit_transactions')->count())->toBe(0)
        ->and(AgentConversation::query()->count())->toBe(0);
});

it('refuses an answer for a user whose email is not verified', function (): void {
    Queue::fake();
    $user = docsAnswerUser();
    $user->forceFill(['email_verified_at' => null])->save();

    $this->actingAs($user)
        ->postJson(route('docs.answer'), ['query' => 'How many rows can one import have?'])
        ->assertForbidden();

    Queue::assertNotPushed(ProcessChatMessage::class);
});

it('starts an ordinary rela turn charged to the current workspace', function (): void {
    Queue::fake();
    $user = docsAnswerUser();
    $workspace = $user->currentWorkspace;

    $response = $this->actingAs($user)
        ->postJson(route('docs.answer'), ['query' => 'How many rows can one import have?'])
        ->assertOk();

    $conversationId = $response->json('conversation_id');

    Queue::assertPushed(ProcessChatMessage::class, fn (ProcessChatMessage $job): bool => (fn (): bool => $this->workspace->is($workspace) && $this->user->is($user) && $this->resolved['source'] === 'auto')->call($job)
        && $job->conversationId === $conversationId
        && $job->message === 'How many rows can one import have?');

    expect(DB::table('ai_credit_transactions')
        ->where('workspace_id', $workspace->getKey())
        ->where('type', AiCreditType::Reservation->value)
        ->where('conversation_id', $conversationId)
        ->exists())->toBeTrue();
});

it('returns the credits exhausted body when the workspace is out', function (): void {
    Queue::fake();
    $user = docsAnswerUser(credits: 0);

    $this->actingAs($user)
        ->postJson(route('docs.answer'), ['query' => 'How many rows can one import have?'])
        ->assertStatus(402)
        ->assertJsonPath('error', 'credits_exhausted')
        ->assertJsonStructure(['error', 'message', 'plan', 'allowance', 'reset_on', 'upgrade_available', 'upgrade_url', 'top_up_available', 'top_up_url']);

    Queue::assertNotPushed(ProcessChatMessage::class);
    expect(AgentConversation::query()->count())->toBe(0);
});

it('hides the answer panel from a visitor without a session', function (): void {
    $this->get('/help')
        ->assertOk()
        ->assertDontSee('data-docs-answer', false)
        ->assertSee('data-docs-assistant="chatgpt"', false)
        ->assertSee('data-docs-assistant="claude"', false);

    $this->actingAs(docsAnswerUser())
        ->get('/help')
        ->assertOk()
        ->assertSee('data-docs-answer', false)
        ->assertDontSee('data-docs-assistant="chatgpt"', false);

    $unverified = docsAnswerUser();
    $unverified->forceFill(['email_verified_at' => null])->save();

    $this->actingAs($unverified)
        ->get('/help')
        ->assertOk()
        ->assertDontSee('data-docs-answer', false)
        ->assertSee('data-docs-assistant="chatgpt"', false);
});

it('reads only the signed-in user\'s own conversation', function (): void {
    Queue::fake();
    $owner = docsAnswerUser();

    $conversationId = $this->actingAs($owner)
        ->postJson(route('docs.answer'), ['query' => 'How many rows can one import have?'])
        ->json('conversation_id');

    $this->actingAs(docsAnswerUser())
        ->getJson(route('docs.answer.show', $conversationId))
        ->assertNotFound();
});

it('reads no conversation the same user keeps in another workspace', function (): void {
    $user = docsAnswerUser();
    $otherWorkspace = Workspace::factory()->create();
    $user->workspaces()->attach($otherWorkspace, ['role' => 'member']);
    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => $user->getMorphClass(),
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $otherWorkspace->getKey(),
        'title' => 'Elsewhere',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    docsAnswerReply($user, $conversationId, 'An answer from the other workspace.');

    $this->actingAs($user)
        ->getJson(route('docs.answer.show', $conversationId))
        ->assertNotFound();
});

it('saves the question as a conversation the user can continue in rela', function (): void {
    Queue::fake();
    $user = docsAnswerUser();

    $response = $this->actingAs($user)
        ->postJson(route('docs.answer'), ['query' => 'How many rows can one import have?'])
        ->assertOk();

    $conversation = AgentConversation::query()->findOrFail($response->json('conversation_id'));
    $continueUrl = ChatConversation::getUrl(['conversationId' => $conversation->getKey(), 'tenant' => $user->currentWorkspace], panel: 'app');

    expect($conversation->title)->toBe('How many rows can one import have?')
        ->and($conversation->workspace_id)->toBe($user->currentWorkspace->getKey())
        ->and($response->json('continue_url'))->toBe($continueUrl);

    $this->getJson(route('docs.answer.show', $conversation->getKey()))
        ->assertOk()
        ->assertJsonPath('continue_url', $continueUrl);
});

it('reports the turn as running, then the saved answer, a pending change or a failure', function (): void {
    Queue::fake();
    $user = docsAnswerUser();
    $this->actingAs($user);
    $conversationId = $this->postJson(route('docs.answer'), ['query' => 'How many rows can one import have?'])->json('conversation_id');
    $show = fn (): array => $this->getJson(route('docs.answer.show', $conversationId))->assertOk()->json();

    expect($show())->toMatchArray(['status' => 'running', 'answer' => null]);

    TurnPresence::clear($conversationId, TurnPresence::current($conversationId)['turn_id']);

    expect($show())->toMatchArray(['status' => 'failed', 'answer' => null]);

    docsAnswerReply($user, $conversationId, 'One import takes up to 10,000 rows.');

    expect($show())->toMatchArray(['status' => 'done', 'answer' => 'One import takes up to 10,000 rows.']);

    PendingAction::query()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'turn_id' => (string) Str::ulid(),
        'action_class' => CreateCompany::class,
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'company',
        'action_data' => ['name' => 'Acme'],
        'display_data' => ['title' => 'Create Company', 'summary' => 'Create company "Acme"', 'fields' => []],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    expect($show()['status'])->toBe('needs_review');

    PendingAction::query()->update(['status' => PendingActionStatus::Rejected]);
    docsAnswerReply($user, $conversationId, 'The assistant encountered an error.', failed: true);

    expect($show()['status'])->toBe('failed');
});
