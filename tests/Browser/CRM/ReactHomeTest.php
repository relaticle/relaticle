<?php

declare(strict_types=1);

use App\Models\Task;
use App\Models\User;
use App\Web\Home\Controllers\HomeController;

mutates(HomeController::class);
pest()->group('webkit');

it('hands a message to the chat, and ticks and opens a task', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    [$quote, $call] = array_map(function (string $title) use ($user, $workspace): Task {
        $task = Task::factory()->for($workspace)->create(['title' => $title]);
        $task->assignees()->attach($user);

        return $task;
    }, ['Send the quote', 'Call Ada']);
    $home = "/app/{$workspace->slug}";

    $page = visitAs($user, $home, 1440, 900)
        ->assertNoJavaScriptErrors()
        ->click(byRole('checkbox', "Mark complete: {$quote->title}"))
        ->assertSee('Task completed')
        ->assertDontSee($quote->title)
        ->click(byRole('button', 'Undo'))
        ->assertSee($quote->title)
        ->click($call->title)
        ->assertSee("Edit {$call->title}")
        ->assertScript('location.search', "?task={$call->id}")
        ->keys(byRole('dialog', "Edit {$call->title}"), 'Escape')
        ->assertDontSee("Edit {$call->title}")
        ->assertScript('location.search', '');

    $page->script('document.querySelector("[data-chat-composer] [contenteditable]").focus()');
    $page->typeSlowly('[data-chat-composer] [contenteditable]', 'Which deals close this month?', 5)
        ->click(byRole('button', 'Send message'))
        ->assertPathBeginsWith("{$home}/chats")
        ->assertSee('Which deals close this month?');
});
