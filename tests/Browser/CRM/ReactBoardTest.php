<?php

declare(strict_types=1);

use App\Domain\Boards\Actions\MoveCard;
use App\Models\Opportunity;
use App\Models\User;
use App\Web\Boards\Controllers\BoardPageController;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(BoardPageController::class, MoveCard::class);
pest()->group('webkit');

const COLUMNS_ON_THE_BOARD = <<<'JS'
    Object.fromEntries([...document.querySelectorAll('section[data-column]')].slice(0, 3)
        .map((column) => [column.getAttribute('aria-label'), [...column.querySelectorAll('[data-card-title]')].map((title) => title.textContent)]))
    JS;

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $stages = WorkspaceCustomAttribute::byCode($workspace->id, 'opportunity', 'stage')->load('options')->options;

    foreach ([['Figma', 'Prospecting', '10'], ['Canva', 'Qualification', '10'], ['Stripe', 'Qualification', '20']] as [$name, $stage, $position]) {
        Opportunity::factory()->for($workspace)->create([
            'name' => $name,
            'order_column' => $position,
            'custom_attributes' => ['stage' => $stages->firstWhere('name', $stage)->getKey()],
        ]);
    }

    $this->address = "/app/{$workspace->slug}/opportunities/board";
});

it('drags a card between two others and a stage to another place, and keeps both', function (): void {
    $page = visitAs($this->user, $this->address, 1440, 900)->assertVisible('[data-card] >> internal:has-text="Stripe"');
    $drag = fn (string $from, string $to) => $page->page()->locator($from)->dragTo($page->page()->locator($to), ['steps' => 20]);

    $drag('[data-card] >> internal:has-text="Figma"', '[data-card] >> internal:has-text="Stripe"');
    $page->assertScript(COLUMNS_ON_THE_BOARD, ['Prospecting' => [], 'Qualification' => ['Canva', 'Figma', 'Stripe'], 'Needs Analysis' => []])
        ->assertPathIs($this->address);

    $drag('section[aria-label="Needs Analysis"] [data-column-handle]', 'section[aria-label="Prospecting"] [data-column-handle]');
    $moved = ['Needs Analysis' => [], 'Prospecting' => [], 'Qualification' => ['Canva', 'Figma', 'Stripe']];

    $page->assertScript(COLUMNS_ON_THE_BOARD, $moved)
        ->wait(1)
        ->navigate($this->address)
        ->assertVisible('[data-card] >> internal:has-text="Stripe"')
        ->assertScript(COLUMNS_ON_THE_BOARD, $moved)
        ->assertNoJavaScriptErrors();
});

it('moves a card to another stage from its row on a phone and takes it back', function (): void {
    $rows = 'Object.fromEntries([...document.querySelectorAll("section:has(> div h2)")].slice(0, 3).map((part) => [part.getAttribute("aria-label"), [...part.querySelectorAll("li a > span:first-child")].map((title) => title.textContent)]))';

    visitAs($this->user, $this->address, 393, 852)
        ->click(byRole('button', 'Actions for Canva'))
        ->click(byRole('menuitem', 'Needs Analysis'))
        ->assertScript($rows, ['Prospecting' => ['Figma'], 'Qualification' => ['Stripe'], 'Needs Analysis' => ['Canva']])
        ->click(byRole('button', 'Undo'))
        ->assertScript($rows, ['Prospecting' => ['Figma'], 'Qualification' => ['Canva', 'Stripe'], 'Needs Analysis' => []])
        ->assertNoJavaScriptErrors();
});

it('saves the moves made right before a click on a link, in their order, and stays on the page of the link', function (): void {
    $page = visitAs($this->user, $this->address, 1440, 900)->assertVisible('[data-card] >> internal:has-text="Stripe"');
    $page->script(slowRequest('PUT', '', answerAfter: 1500));
    $drag = fn (string $card, string $column) => $page->page()->locator("[data-card] >> internal:has-text=\"{$card}\"")->dragTo($page->page()->locator("section[aria-label=\"{$column}\"]"), ['steps' => 20]);

    $drag('Canva', 'Prospecting');
    $drag('Stripe', 'Prospecting');
    $drag('Stripe', 'Needs Analysis');
    $drag('Figma', 'Qualification');

    $page->click('aside a[href$="/notes"]')
        ->assertPathEndsWith('/notes')
        ->wait(4)
        ->assertPathEndsWith('/notes')
        ->assertMissing('[data-card]')
        ->navigate($this->address)
        ->assertVisible('[data-card] >> internal:has-text="Stripe"')
        ->assertScript(COLUMNS_ON_THE_BOARD, ['Prospecting' => ['Canva'], 'Qualification' => ['Figma'], 'Needs Analysis' => ['Stripe']])
        ->assertNoJavaScriptErrors();
});
