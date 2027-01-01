<?php

declare(strict_types=1);

use App\Models\Task;
use App\Models\User;

it('assigns members from the search box with the keyboard, lists the member first and opens from a chip', function (): void {
    $this->withVite();

    $owner = companiesOwner();
    $workspace = $owner->currentWorkspace;
    $members = User::factory()->count(3)->sequence(fn ($sequence): array => ['name' => "Maximilian Montgomery {$sequence->index}"])->create();
    $workspace->users()->attach($members, ['role' => 'member']);
    $task = Task::factory()->recycle([$owner, $workspace])->create(['title' => 'Send the proposal']);

    $field = '#field-assignee_ids';
    $search = 'input[role=combobox]:focus';
    $options = visibleNamesOf('option', 'Assignees');
    $chips = "[...document.querySelectorAll('{$field} ~ div li')].map((chip) => chip.textContent.trim())";

    $page = visitAs($owner, "/app/{$workspace->slug}/tasks?task={$task->getKey()}", 1440, 900)
        ->assertSeeIn($field, 'Assign a member')
        ->click($field)
        ->assertVisible($search)
        ->assertScript("{$options}[0]", 'Avery Owner (You)')
        ->assertScript("{$options}.length", 4)
        ->keys($search, ['ArrowDown', 'Enter']);

    foreach ([0, 1, 2] as $number) {
        $page->typeSlowly($search, "montgomery {$number}", 10)
            ->assertScript($options, ["Maximilian Montgomery {$number}"])
            ->keys($search, 'Enter')
            ->assertValue($search, '');
    }

    $page->assertScript($chips, ['Avery Owner (You)', 'Maximilian Montgomery 0', 'Maximilian Montgomery 1', 'Maximilian Montgomery 2'])
        ->keys($search, 'Escape')
        ->click(byRole('button', 'Save changes'))
        ->assertMissing(byRole('dialog', 'Edit Send the proposal'))
        ->assertNoJavaScriptErrors();

    expect($task->assignees()->pluck('users.id')->all())->toEqualCanonicalizing([$owner->getKey(), ...$members->modelKeys()]);

    $page->navigate("/app/{$workspace->slug}/tasks?task={$task->getKey()}")->assertVisible("{$field} ~ div li >> nth=0");
    $chip = boxOf($page, "{$field} ~ div li >> nth=0");

    $page->page()->locator('html')->click(['position' => ['x' => $chip['x'] + 20, 'y' => $chip['y'] + $chip['height'] / 2], 'force' => true]);
    $page->assertVisible($search)->assertNoJavaScriptErrors();
});
