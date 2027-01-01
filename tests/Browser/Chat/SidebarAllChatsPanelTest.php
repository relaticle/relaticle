<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatListController;
use Illuminate\Support\Facades\DB;

mutates(ChatListController::class);

const ALL_CHATS_FLYOUT = '[data-chat-all-chats-panel]';

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->home = "/app/{$this->user->currentWorkspace->slug}";

    DB::table('agent_conversations')->insert(array_map(fn (int $age): array => [
        'id' => "flyout-{$age}",
        'participant_type' => 'user',
        'participant_id' => $this->user->getKey(),
        'workspace_id' => $this->user->currentWorkspace->getKey(),
        'title' => match ($age) {
            8 => 'Acme onboarding',
            7 => 'Q3 pipeline review',
            default => "Filler {$age}",
        },
        'created_at' => now()->subMinutes($age),
        'updated_at' => now()->subMinutes($age),
    ], range(1, 8)));
});

it('opens the all-chats flyout from the sidebar trigger, lists older chats and opens the one that is picked', function (): void {
    visitAs($this->user, $this->home, 1440, 900)
        ->assertDontSee('Acme onboarding')
        ->click(byRole('button', 'Collapse checklist'))
        ->click(byRole('button', 'Open all chats'))
        ->assertSeeIn(ALL_CHATS_FLYOUT, 'Acme onboarding')
        ->assertSeeIn(ALL_CHATS_FLYOUT, 'Q3 pipeline review')
        ->click(ALL_CHATS_FLYOUT.' >> '.byRole('link', 'Acme onboarding'))
        ->assertPathIs("{$this->home}/chats/flyout-8")
        ->assertMissing(ALL_CHATS_FLYOUT)
        ->back()
        ->assertPathIs($this->home)
        ->assertVisible('[data-chat-context="dashboard"]')
        ->assertMissing(ALL_CHATS_FLYOUT)
        ->assertNoJavaScriptErrors();
});

it('closes an open flyout when the browser goes back', function (): void {
    visitAs($this->user, "{$this->home}/people", 1440, 900)
        ->assertSee('No people')
        ->click(byRole('button', 'Collapse checklist'))
        ->click(byRole('link', 'Home'))
        ->assertVisible('[data-chat-context="dashboard"]')
        ->click(byRole('button', 'Open all chats'))
        ->assertSeeIn(ALL_CHATS_FLYOUT, 'Acme onboarding')
        ->back()
        ->assertPathIs("{$this->home}/people")
        ->assertSee('No people')
        ->assertMissing(ALL_CHATS_FLYOUT)
        ->assertNoJavaScriptErrors();
});
