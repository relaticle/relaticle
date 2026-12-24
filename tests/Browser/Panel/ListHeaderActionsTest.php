<?php

declare(strict_types=1);

use App\Models\User;

it('keeps the list Import / Export menu inside the viewport', function (int $width, int $height, bool $isPhone): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $panelFits = '(() => { const r = [...document.querySelectorAll(".fi-header .fi-dropdown-panel")].find((p) => p.getClientRects().length > 0).getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; })()';

    $page = visitAs($user, "/app/{$workspace->slug}/opportunities?view=all", $width, $height);
    $isPhone ? openPhoneTool($page, 'transfer') : $page->click('.fi-header button.fi-ac-btn-group:visible');

    $page->assertSee(__('filament/resources/opportunity.pages.list.actions.import.label'))
        ->assertScript($panelFits, true)
        ->assertNoJavaScriptErrors();
})->with([
    'phone' => [393, 852, true],
    'desktop' => [1440, 900, false],
]);

it('keeps the top bar buttons of a list on screen and 44px on a phone', function (string $page): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $actionsFit = '(() => { const boxes = [...document.querySelectorAll(".fi-topbar .fi-phone-bar-btn")].filter((button) => button.checkVisibility()).map((button) => button.getBoundingClientRect()); return boxes.length === 2 && boxes.every((box) => box.width >= 44 && box.height >= 44 && box.right <= innerWidth); })()';

    visitAs($user, "/app/{$workspace->slug}/{$page}", 320, 568)
        ->assertVisible('[data-phone-tools]')
        ->assertScript($actionsFit, true)
        ->assertNoJavaScriptErrors();
})->with(['opportunities', 'notes?view=cards']);
