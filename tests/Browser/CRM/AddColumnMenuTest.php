<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\User;
use App\Web\Records\Controllers\RecordTableController;
use Pest\Browser\Api\AwaitableWebpage;

pest()->group('webkit');

mutates(RecordTableController::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    Company::factory()->recycle([$this->user, $this->workspace])->count(3)->create();
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'creator.name', 'custom_attributes.linkedin');
});

function openAddColumnMenu(AwaitableWebpage $page): AwaitableWebpage
{
    return $page->click(byRole('button', 'Add column'))
        ->assertVisible(byRole('group', 'Add column'));
}

function addColumnSearch(): string
{
    return inRole('group', 'Add column', byPlaceholder('Search company attributes…'));
}

it('closes the Add column menu once a hidden attribute is picked, shows its column and focuses the button, also for a second pick', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    foreach (['Created By' => 'creator.name', 'LinkedIn' => 'custom_attributes.linkedin'] as $label => $column) {
        openAddColumnMenu($page)
            ->click(byRole('button', "Add {$label} column"))
            ->assertMissing(byRole('group', 'Add column'))
            ->assertScript(headerOrder().'.at(-1)', $column)
            ->assertFocused(byRole('button', 'Add column'));
    }

    $page->assertNoJavaScriptErrors();
});

it('closes the Add column menu once the table scrolls its button away', function (): void {
    $page = openAddColumnMenu(companiesTable($this->user, $this->workspace->slug)->resize(1100, 700));
    $page->script('document.querySelector("[data-table-box]").scrollLeft = 0');

    $page->assertMissing(byRole('group', 'Add column'))
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('focuses the search box when the Add column menu opens, so Escape closes it from the keyboard', function (): void {
    openAddColumnMenu(companiesTable($this->user, $this->workspace->slug))
        ->assertFocused(addColumnSearch())
        ->keys(addColumnSearch(), 'Escape')
        ->assertMissing(byRole('group', 'Add column'))
        ->assertFocused(byRole('button', 'Add column'))
        ->assertNoJavaScriptErrors();
});

it('opens the Add column menu under its button, inside the window and as wide as View settings', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug))->wait(0.3);
    $settings = boxOf($page, byRole('group', 'View settings'));
    $page->keys(':focus', 'Escape')->assertMissing(byRole('group', 'View settings'));

    foreach ([1920, 1280] as $width) {
        openAddColumnMenu($page->resize($width, 900))->wait(0.3);
        $button = boxOf($page, byRole('button', 'Add column'));
        $menu = boxOf($page, byRole('group', 'Add column'));
        $gap = $menu['y'] - $button['y'] - $button['height'];

        expect($menu['width'])->toBe($settings['width'])
            ->and($gap)->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(8.0)
            ->and($menu['x'])->toBeGreaterThanOrEqual(0.0)
            ->and($menu['x'] + $menu['width'])->toBeLessThanOrEqual((float) $width);
        $page->keys(addColumnSearch(), 'Escape')->assertMissing(byRole('group', 'Add column'));
    }

    $page->assertNoJavaScriptErrors();
});
