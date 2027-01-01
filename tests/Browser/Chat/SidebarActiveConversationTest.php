<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Tests\Helpers\ChatBrowser;

mutates(ChatPageController::class);

it('keeps the open conversation active in the sidebar after the sidebar refreshes', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'Pipeline review');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertAttribute(byRole('link', 'Pipeline review'), 'aria-current', 'page');

    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Renewal plan');
    $page->script("window.dispatchEvent(new CustomEvent('refresh-sidebar'))");

    $page->assertVisible(byRole('link', 'Renewal plan'))
        ->assertAttribute(byRole('link', 'Pipeline review'), 'aria-current', 'page')
        ->assertAttributeMissing(byRole('link', 'Renewal plan'), 'aria-current')
        ->assertNoJavaScriptErrors();
});
