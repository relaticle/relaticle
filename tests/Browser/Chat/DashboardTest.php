<?php

declare(strict_types=1);

use App\Models\CustomAttributeValue;
use App\Models\Task;
use App\Models\User;
use App\Web\Home\Controllers\HomeController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

mutates(HomeController::class);

it('can load the dashboard with chat input', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    visitAs($user, "/app/{$workspace->slug}")
        ->assertSourceHas('placeholder="Ask anything..."');
});

it('uses a white composer surface in light mode', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = visitAs($user, "/app/{$workspace->slug}")
        ->assertNoJavaScriptErrors();

    $colors = json_decode((string) $page->script(<<<'JS'
        (() => {
            const root = document.documentElement;
            const composer = document.querySelector('[data-chat-context=dashboard] [data-chat-composer]');
            const startedDark = root.classList.contains('dark');

            root.classList.remove('dark');
            const light = getComputedStyle(composer).backgroundColor;
            root.classList.add('dark');
            const dark = getComputedStyle(composer).backgroundColor;
            root.classList.toggle('dark', startedDark);

            return JSON.stringify({ light, dark });
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    expect($colors['light'])->toBe('rgb(255, 255, 255)')
        ->and($colors['dark'])->not->toBe($colors['light']);
});

it('keeps paragraphs in the chat composer flush', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = visitAs($user, "/app/{$workspace->slug}")
        ->assertNoJavaScriptErrors();

    $gap = $page->script(<<<'JS'
        (() => {
            const surface = document.querySelector('[data-chat-context=dashboard] [contenteditable="true"]');

            surface.editor.commands.setContent('<p>Find my open opportunities</p><p>Sort them by close date</p>');

            const [first, second] = surface.querySelectorAll(':scope > p');

            return second.getBoundingClientRect().top - first.getBoundingClientRect().bottom;
        })();
    JS);

    expect($gap)->toEqualWithDelta(0, 0.5);
});

it('shows greeting on the dashboard', function (): void {
    $user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $workspace = $user->ownedWorkspaces()->first();

    visitAs($user, "/app/{$workspace->slug}")
        ->assertSee('Good');
});

it('seeds the chat composer from the ask_rela checklist step without sending', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = visitAs($user, "/app/{$workspace->slug}")
        ->click('[data-step="ask_rela"] a')
        ->assertPathBeginsWith("/app/{$workspace->slug}/chats")
        ->assertSeeIn('[data-chat-context="conversation"] [contenteditable="true"]', __('filament/pages/dashboard.activation.steps.ask_rela.prompt_empty'))
        ->assertNoJavaScriptErrors();

    $shown = $page->script(<<<'JS'
        (() => ({
            text: document.querySelector('[data-chat-context="conversation"] [contenteditable="true"]').editor.getText(),
            messages: document.querySelectorAll('[data-user-bubble], [data-assistant-bubble]').length,
        }))();
    JS);

    expect($shown)->toBe([
        'text' => __('filament/pages/dashboard.activation.steps.ask_rela.prompt_empty'),
        'messages' => 0,
    ]);
});

it('keeps a task due date inside its row however long the title is', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $task = Task::factory()->for($workspace)->create([
        'title' => str_repeat('Laravel wave: Laravel News link, emails to Eric, Povilas and PHP Weekly, directories ', 3),
    ]);
    $task->assignees()->attach($user);
    CustomAttributeValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'task',
        'entity_id' => $task->id,
        'custom_attribute_id' => DB::table('custom_attributes')->where('tenant_id', $workspace->id)->where('entity_type', 'task')->where('code', 'due_date')->value('id'),
        'tenant_id' => $workspace->id,
        'datetime_value' => now()->addDays(3),
    ]);

    $page = visitAs($user, "/app/{$workspace->slug}");

    foreach ([[1280, 800], [390, 844]] as [$width, $height]) {
        $page->resize($width, $height);

        $overflow = $page->script(<<<'JS'
            (() => {
                const due = document.querySelector('[data-slot=home] li time');
                const row = due.closest('li');
                return [due.getBoundingClientRect().right - row.getBoundingClientRect().right, document.documentElement.scrollWidth - window.innerWidth];
            })();
        JS);

        expect(max($overflow))->toBeLessThanOrEqual(0);
    }
});
