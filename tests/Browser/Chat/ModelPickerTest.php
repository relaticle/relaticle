<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Home\Controllers\HomeController;

mutates(HomeController::class);
pest()->group('webkit');

it('closes the model picker when the user presses Escape, and opens it again after that', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $picker = byRole('button', 'Select AI model');
    $models = byRole('listbox', 'AI model options');

    visitAs($user, "/app/{$user->currentWorkspace->slug}", 1440, 900)
        ->click($picker)
        ->assertVisible($models)
        ->keys($picker, 'Escape')
        ->assertMissing($models)
        ->click($picker)
        ->assertVisible($models)
        ->assertNoJavaScriptErrors();
});

it('shows a provider icon on the model picker button for a named model and on every option', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $picker = byRole('button', 'Select AI model');
    $iconSizes = "(() => [...document.querySelectorAll('[role=listbox][aria-label=\"AI model options\"] [role=option]')].map((option) => { const icon = option.querySelector('svg'); const { width, height } = icon ? getComputedStyle(icon) : {}; return [width, height]; }))()";

    $page = visitAs($user, "/app/{$user->currentWorkspace->slug}", 1440, 900)
        ->assertSeeIn($picker, 'Auto')
        ->assertCount("{$picker} >> svg", 1)
        ->click($picker)
        ->assertVisible(byRole('listbox', 'AI model options'));

    $sizes = $page->script($iconSizes);

    expect($sizes)->not->toBeEmpty()
        ->and(array_unique($sizes, SORT_REGULAR))->toBe([['16px', '16px']]);

    $page->click('[role="option"][aria-disabled="false"] >> nth=1')
        ->assertMissing(byRole('listbox', 'AI model options'))
        ->assertDontSeeIn($picker, 'Auto')
        ->assertCount("{$picker} >> svg", 2)
        ->assertVisible("{$picker} >> svg >> nth=0")
        ->assertNoJavaScriptErrors();
});
