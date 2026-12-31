<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Enums\WorkspaceRole;
use App\Filament\Pages\ChatConversation;
use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use App\Web\Chats\ViewModels\ChatPageViewModel;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Models\PendingAction;
use Tests\Helpers\ChatBrowser;

mutates(ChatPageController::class, ChatPageViewModel::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = ChatConversation::getUrl(tenant: $this->workspace);
});

it('opens a chat with its newest messages and its name', function (): void {
    $chat = ChatBrowser::seedConversation($this->user, $this->workspace->getKey(), "Renewal  \u{202E}plan");
    ChatBrowser::seedSequencedMessages($chat, $this->user, 51, now()->subDay());

    $this->get("{$this->url}/{$chat}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Chats/Show')
        ->where('title', 'Renewal plan')
        ->where('start.conversationId', $chat)
        ->where('start.context', 'conversation')
        ->where('start.hasMore', true)
        ->has('start.messages', 50)
        ->where('start.messages.0.content', 'Seeded message 0002')
        ->where('start.messages.49.content', 'Seeded message 0051')
        ->where('chats.items.0.id', $chat));
});

it('opens a chat with the card of the first proposal that waits', function (): void {
    $chat = ChatBrowser::seedConversation($this->user, $this->workspace->getKey(), 'Plan');
    [, $waiting] = array_map(fn (string $name, PendingActionStatus $status): PendingAction => PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => $chat,
        'action_class' => CreateCompany::class,
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'company',
        'action_data' => ['name' => $name],
        'display_data' => ['title' => 'Create Company', 'summary' => $name, 'fields' => [['label' => 'Name', 'value' => $name]]],
        'status' => $status,
        'expires_at' => now()->addMinutes(15),
    ]), ['Rejected Inc', 'Halden Solar'], [PendingActionStatus::Rejected, PendingActionStatus::Pending]);

    $this->get("{$this->url}/{$chat}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('start.proposal.state.pendingActionId', $waiting->getKey())
        ->where('start.proposal.card.steps.0.name', 'Halden Solar'));
    $this->getJson(route('chat.conversations.show', $chat))->assertOk()->assertJsonPath('proposal.card.steps.0.name', 'Halden Solar');

    $waiting->update(['status' => PendingActionStatus::Rejected]);

    $this->get("{$this->url}/{$chat}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('start.proposal', null));
});

it('leaves the greeting of an empty setup chat for the click', function (): void {
    Queue::fake();
    $chat = ChatBrowser::seedConversation($this->user, $this->workspace->getKey(), 'Set up your workspace');
    AgentConversation::query()->whereKey($chat)->update(['purpose' => AgentConversation::PURPOSE_SETUP]);
    $readAhead = fn (): TestResponse => $this->get("{$this->url}/{$chat}", ['Purpose' => 'prefetch']);

    $readAhead()->assertStatus(425);
    Queue::assertNothingPushed();

    ChatBrowser::seedSequencedMessages($chat, $this->user, 1, now());
    $readAhead()->assertOk();
});

it('starts a new chat instead of one the member cannot read', function (Closure $chat): void {
    $id = $chat->call($this);

    $this->get("{$this->url}/{$id}")->assertRedirect($this->url);
})->with([
    'nobody has it' => [fn (): string => (string) Str::uuid7()],
    'a deleted one' => [function (): string {
        $id = ChatBrowser::seedConversation($this->user, $this->workspace->getKey(), 'Gone');
        AgentConversation::query()->whereKey($id)->delete();

        return $id;
    }],
    'one of a colleague' => [function (): string {
        $colleague = User::factory()->create();
        $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);

        return ChatBrowser::seedConversation($colleague, $this->workspace->getKey(), 'Private');
    }],
    'their own, in another workspace' => [fn (): string => ChatBrowser::seedConversation($this->user, User::factory()->withWorkspace()->create()->currentWorkspace->getKey(), 'Elsewhere')],
]);

it('fills the message box from a link and sends nothing', function (): void {
    Queue::fake();
    $prompt = str_repeat('a', 5001);

    $this->get("{$this->url}?prompt=".urlencode('  Which deals are late?  ').'&model=ollama')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Chats/Show')
        ->where('title', 'New chat')
        ->where('start.conversationId', null)
        ->where('start.messages', [])
        ->where('start.prompt', 'Which deals are late?')
        ->where('start.model', 'ollama'));
    $this->get("{$this->url}?prompt={$prompt}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('start.prompt', substr($prompt, 1)));

    Queue::assertNothingPushed();
    expect(AgentConversation::query()->count())->toBe(0);
});

it('starts with the model the member uses, and without a prompt', function (?array $preferences, string $model): void {
    $this->user->forceFill(['ai_preferences' => $preferences])->save();

    $this->get("{$this->url}?prompt=%20")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('start.model', $model)->where('start.prompt', null));
})->with([
    'none chosen' => [null, 'auto'],
    'one chosen' => [['default_model' => 'claude-opus'], 'claude-opus'],
]);

it('keeps the old chat for a workspace that is not on React', function (): void {
    config()->set('relaticle.features.react_pages', []);

    $this->get($this->url)->assertOk()->assertSeeLivewire(ChatConversation::class);
});
