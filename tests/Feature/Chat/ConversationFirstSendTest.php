<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Livewire\Chat\ChatInterface;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Models\AiCreditBalance;
use Tests\Helpers\ChatDocument;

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

it('gives the chat the address that creates a conversation', function (): void {
    expect(Livewire::test(ChatInterface::class)->viewData('settings')['send']['createConversationUrl'])
        ->toBe(route('chat.conversations.create'));
});

it('chat-interface view does not POST {message, mentions} on subsequent sends anymore', function (): void {
    $response = $this->get("/app/{$this->workspace->slug}/chats");
    $response->assertOk();

    $response->assertDontSee('message: text,', false);
    $response->assertDontSee('mentions: liveMentions', false);
});

it('first-message protocol: create returns id without dispatch, send dispatches', function (): void {
    Queue::fake();

    $createRes = $this->postJson(route('chat.conversations.create'), [
        'document' => ChatDocument::fromText('Hello world'),
    ])->assertOk();

    $conversationId = $createRes->json('conversation_id');
    expect($conversationId)->toBeString()->not->toBeEmpty();
    expect(AgentConversation::query()->find($conversationId))->not->toBeNull();

    Queue::assertNotPushed(ProcessChatMessage::class);

    $this->postJson(route('chat.send', ['conversation' => $conversationId]), [
        'document' => ChatDocument::fromText('Hello world'),
    ])->assertOk();

    Queue::assertPushed(
        ProcessChatMessage::class,
        fn (ProcessChatMessage $job): bool => $job->conversationId === $conversationId,
    );
});
