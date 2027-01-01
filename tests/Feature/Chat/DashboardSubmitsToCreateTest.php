<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Relaticle\Chat\Http\Presenters\ChatClient;
use Relaticle\Chat\Models\AgentConversation;

mutates(ChatClient::class, ChatPageController::class);

it('starts a chat from the home page through the address that creates a conversation', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $this->actingAs($user);

    $this->get("/app/{$workspace->slug}")->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('chat.settings.send.createConversationUrl', route('chat.conversations.create'))
        ->where('chat.settings.send.sendUrl', route('chat.send')));
});

it('neither fills nor sends a message passed to the chat page as a query parameter', function (): void {
    Queue::fake();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $this->actingAs($user);

    $this->get("/app/{$workspace->slug}/chats?message=hello&model=claude-opus")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('start.prompt', null)
            ->where('start.messages', [])
            ->where('start.conversationId', null));

    Queue::assertNothingPushed();
    expect(AgentConversation::query()->count())->toBe(0);
});
