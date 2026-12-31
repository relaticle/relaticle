<?php

declare(strict_types=1);

use App\Actions\Task\NotifyTaskAssignees;
use App\Models\Task;
use App\Models\User;
use App\Web\Inbox\Controllers\InboxController;

mutates(InboxController::class);

it('shows a notification that came without a live connection as soon as the inbox opens', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $teammate = User::factory()->create(['name' => 'Dana Reyes']);
    $workspace->users()->attach($teammate, ['role' => 'member']);
    $task = Task::factory()->for($workspace)->create(['title' => 'Call Ada']);

    $page = visitAs($user, "/app/{$workspace->slug}/companies", 1440, 900)
        ->click(byRole('button', 'Open inbox'))
        ->assertSee('You are all caught up')
        ->keys(byRole('dialog', 'Inbox'), 'Escape')
        ->assertDontSee('You are all caught up');

    resolve(NotifyTaskAssignees::class)->execute($task, [$user->getKey()], $teammate);

    $page->click('[data-inbox-trigger]')
        ->assertSeeIn('[data-inbox-main]', 'Call Ada')
        ->assertNoJavaScriptErrors();
});
