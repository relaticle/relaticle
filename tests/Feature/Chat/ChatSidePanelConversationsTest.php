<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Web\Chats\Controllers\ChatPanelController;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Relaticle\Chat\Livewire\App\Chat\ChatSidePanel;
use Relaticle\Chat\Livewire\Chat\ChatInterface;

mutates(ChatPanelController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
});

function sidePanelConversation(User $user, string $id, string $title): void
{
    DB::table('agent_conversations')->insert([
        'id' => $id,
        'participant_type' => $user->getMorphClass(),
        'participant_id' => $user->getKey(),
        'workspace_id' => $user->current_workspace_id,
        'title' => $title,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('mounts the chat interface on the first open and keeps it mounted after a close', function (): void {
    Livewire::test(ChatSidePanel::class)
        ->assertDontSeeLivewire(ChatInterface::class)
        ->set('isOpen', true)
        ->assertSeeLivewire(ChatInterface::class)
        ->set('isOpen', false)
        ->assertSet('chatMounted', true);
});

it('refuses a client attempt to tamper with chatMounted', function (): void {
    Livewire::test(ChatSidePanel::class)
        ->set('chatMounted', true);
})->throws(CannotUpdateLockedPropertyException::class);

it('loads a conversation picked from the history dropdown', function (): void {
    sidePanelConversation($this->user, 'csp-open', 'Pipeline review');

    Livewire::test(ChatSidePanel::class)
        ->set('isOpen', true)
        ->call('openConversation', 'csp-open')
        ->assertSet('conversationId', 'csp-open');
});

it('drops back to a fresh transcript when a new chat is started', function (): void {
    Livewire::test(ChatSidePanel::class)
        ->set('isOpen', true)
        ->set('conversationId', 'csp-open')
        ->call('startNewConversation')
        ->assertSet('conversationId', null);
});

it('deletes the conversation and resets the panel to a fresh transcript', function (): void {
    sidePanelConversation($this->user, 'csp-delete', 'Throwaway');

    Livewire::test(ChatSidePanel::class)
        ->set('isOpen', true)
        ->set('conversationId', 'csp-delete')
        ->call('deleteConversation', 'csp-delete')
        ->assertSet('conversationId', null)
        ->assertDispatched('chat:conversation-deleted');

    expect(DB::table('agent_conversations')->where('id', 'csp-delete')->exists())->toBeFalse();
});

it('keeps the open transcript when a different conversation is deleted', function (): void {
    sidePanelConversation($this->user, 'csp-open', 'Keep me');
    sidePanelConversation($this->user, 'csp-other', 'Delete me');

    Livewire::test(ChatSidePanel::class)
        ->set('isOpen', true)
        ->set('conversationId', 'csp-open')
        ->call('deleteConversation', 'csp-other')
        ->assertSet('conversationId', 'csp-open');

    expect(DB::table('agent_conversations')->where('id', 'csp-open')->exists())->toBeTrue();
});

it('refuses to delete a conversation belonging to another user', function (): void {
    $stranger = User::factory()->withPersonalWorkspace()->create();
    sidePanelConversation($stranger, 'csp-theirs', 'Not yours');

    Livewire::test(ChatSidePanel::class)
        ->set('isOpen', true)
        ->set('conversationId', 'csp-theirs')
        ->call('deleteConversation', 'csp-theirs')
        ->assertSet('conversationId', 'csp-theirs')
        ->assertNotDispatched('chat:conversation-deleted');

    expect(DB::table('agent_conversations')->where('id', 'csp-theirs')->exists())->toBeTrue();
});

it('renders on a tenant-less page, where the chat routes have no url', function (): void {
    resolve(CurrentWorkspace::class)->forget();

    Livewire::test(ChatSidePanel::class)
        ->set('isOpen', true)
        ->assertOk();
});

it('no longer renders the credit balance footer', function (): void {
    Livewire::test(ChatSidePanel::class)
        ->set('isOpen', true)
        ->assertDontSee('Upgrade to Pro')
        ->assertDontSee('Buy more credits');
});
