<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Task;
use App\Models\User;

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    $this->company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $this->company->tasks()->attach(Task::factory()->recycle([$this->user, $this->workspace])->create());
});

it('keeps an item looking hovered while the menu opened from it is open', function (string $path, string $trigger, bool $dark = false, ?string $item = null, array $steps = [], array $extras = []): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/{$path}", 1440, 900);

    foreach ($steps as $step) {
        $page->click($step);
    }

    $page->assertVisible($trigger);

    expectHoverHeldWhileOpen($page, $item ?? $trigger, $trigger, $extras, $dark);

    $page->assertNoJavaScriptErrors();
})->with(function (): iterable {
    $bar = '[data-slot="records"] > header';
    $chip = 'companies'.nameFilter();
    $header = 'th[data-column="created_at"]';
    $record = fn (): string => "companies/{$this->company->getKey()}";
    $row = '[data-slot="related-table"] tbody tr';
    $relation = [$record, "{$row} button[aria-label=\"Actions\"]", 'item' => $row, 'steps' => ['internal:role=tab[name=/^Tasks/]']];
    $bulk = ['companies', '[role="toolbar"] button[aria-haspopup="menu"]', 'steps' => ['tbody [role="checkbox"] >> nth=0']];
    $workspace = ['companies', '#sidebar button:has(> img, > span[aria-hidden="true"])'];

    yield 'relation row' => [$relation[0], $relation[1], false, $row, $relation['steps']];
    yield 'relation row dark' => [$relation[0], $relation[1], true, $row, $relation['steps']];
    yield 'column header' => ['companies', "{$header} [data-column-menu-trigger]", false, $header, [], ["{$header} [data-column-resize]::before"]];

    foreach (['' => false, ' dark' => true] as $theme => $dark) {
        yield "bulk bar more{$theme}" => [$bulk[0], $bulk[1], $dark, null, $bulk['steps']];
        yield "import and export{$theme}" => ['companies', "{$bar} button[aria-haspopup=\"menu\"]", $dark];
        yield "filter add{$theme}" => ['companies', '[data-filter-add]', $dark];
        yield "notifications{$theme}" => ['companies', '[data-inbox-trigger]', $dark];
        yield "workspace menu{$theme}" => [$workspace[0], $workspace[1], $dark, null, [], ["{$workspace[1]} > svg"]];
    }

    yield 'view switcher' => ['companies', "{$bar} button[aria-label$=\", switch view\"]"];
    yield 'view settings' => ['companies', VIEW_SETTINGS];
    yield 'filter sort' => ['companies', 'button[aria-label="Sort"]'];
    yield 'filter field segment' => [$chip, '[data-filter-segment="field"]'];
    yield 'filter condition segment' => [$chip, '[data-filter-segment="condition"]'];
    yield 'filter value segment' => [$chip, '[data-filter-segment="value"]'];
    yield 'filter more segment' => [$chip, '[data-filter-chip] button[aria-label^="More options"]'];
    yield 'filter group' => ['tasks', '[data-filter-group]'];
    yield 'record actions' => [$record, 'button[aria-label="Actions"][aria-haspopup="menu"]'];
    yield 'activation checklist' => ['companies', 'button[aria-label="More actions"]'];
});
