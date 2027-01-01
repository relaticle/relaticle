<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Helpers\ChatBrowser;

it('does not push two user messages when sendMessage is called twice in the same tick', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $userCount = (int) $page->script(<<<JS
        (async () => {
            {$resolveInterface}

            data.localEditor().setText('race test');

            window.fetch = () => new Promise(() => {});

            data.sendMessage();
            data.sendMessage();

            await Promise.resolve();
            await new Promise((r) => setTimeout(r, 50));

            return data.messages.filter((m) => m.role === 'user').length;
        })();
    JS);

    expect($userCount)->toBe(1);
});
