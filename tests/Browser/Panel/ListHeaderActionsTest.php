<?php

declare(strict_types=1);

use App\Models\User;

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->list = "/app/{$this->user->currentWorkspace->slug}";
});

it('keeps the list Import / Export menu inside the viewport', function (int $width, int $height, bool $isPhone): void {
    $page = visitAs($this->user, "{$this->list}/opportunities?view=all", $width, $height);
    $isPhone ? openPhoneTool($page, 'transfer') : $page->click(IMPORT_AND_EXPORT);

    $page->assertVisible(inRole('menu', 'Import / Export', byRole('menuitem', 'Import opportunities')))
        ->assertVisible(inRole('menu', 'Import / Export', byRole('menuitem', 'Export opportunities')))
        ->assertScript('(() => { const { left, right, top, bottom } = document.querySelector("[role=menu][aria-label=\"Import / Export\"]").getBoundingClientRect(); return left >= 0 && right <= innerWidth && top >= 0 && bottom <= innerHeight; })()', true)
        ->assertNoJavaScriptErrors();
})->with([
    'phone' => [393, 852, true],
    'desktop' => [1440, 900, false],
]);

it('keeps the top bar buttons of a list on screen and 44px on a phone', function (string $list, array $names): void {
    visitAs($this->user, "{$this->list}/{$list}", 320, 568)
        ->assertVisible(byRole('button', $names[0]))
        ->assertScript(<<<'JS'
            [...document.querySelectorAll('[data-slot="topbar"] button')]
                .filter((button) => button.checkVisibility() && button.getBoundingClientRect().left > innerWidth / 2)
                .map((button) => [button.getAttribute('aria-label'), button.getBoundingClientRect()])
                .map(([name, { width, height, right }]) => [name, width >= 44 && height >= 44 && right <= innerWidth])
            JS, array_map(fn (string $name): array => [$name, true], $names))
        ->assertNoJavaScriptErrors();
})->with([
    'opportunities' => ['opportunities', ['View and filter', 'New opportunity']],
    'note cards' => ['notes?view=cards', ['Import / Export', 'New note']],
]);
