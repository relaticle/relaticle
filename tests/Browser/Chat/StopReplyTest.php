<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Illuminate\Support\Facades\Queue;
use Relaticle\Chat\Support\TurnPresence;
use Tests\Helpers\ChatBrowser;

mutates(ChatPageController::class);

it('stops the reply when Stop is pressed before the server has the message', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'Sent by mistake');
    $resolveInterface = ChatBrowser::resolveInterface();

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            const realFetch = window.fetch;

            window.Echo = null;
            window.fetch = async (url, options) => {
                if (options?.body?.includes?.('"document"')) {
                    await new Promise((resolve) => setTimeout(resolve, 600));
                }

                return realFetch(url, options);
            };
            data.localEditor().setText('sent by mistake');
            data.sendMessage();

            return true;
        })();
    JS);

    $page->click('button[aria-label="Stop generation"]')
        ->assertSee('Cancelled.')
        ->assertScript("(() => { {$resolveInterface} return data.isStreaming; })()", false)
        ->assertNoJavaScriptErrors();

    expect(TurnPresence::pullStop(TurnPresence::current($conversationId)['turn_id']))->toBeTrue();
});
