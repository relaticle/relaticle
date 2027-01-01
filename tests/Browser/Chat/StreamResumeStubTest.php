<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Tests\Helpers\ChatBrowser;

mutates(ChatPageController::class);

it('paints every later change to a reply whose start never arrived', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $conversationId = ChatBrowser::seedConversation($user, $user->currentWorkspace->getKey(), 'resumed');
    $page = ChatBrowser::logIn($user, $user->currentWorkspace->slug, $conversationId);
    $resolveInterface = ChatBrowser::resolveInterface();
    $shown = "document.querySelector('[data-assistant-bubble]')?.innerText.trim()";

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.isStreaming = true;
            window.reply = data.targetBubbleFor('resumed');
            window.reply.content = 'first chunk';
        })()
    JS);

    $page->assertScript($shown, 'first chunk');

    $page->script("void (window.reply.content += ' second chunk')");

    $page->assertScript($shown, 'first chunk second chunk')
        ->assertNoJavaScriptErrors();
});
