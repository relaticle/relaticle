<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\Task;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordPreviewController;

mutates(RecordPageController::class, RecordPreviewController::class);

beforeEach(function (): void {
    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
});

it('gives a long record name a second line in the header on a phone', function (): void {
    $company = seedCompanies($this->owner, ['Long Name Industries International Europe'])['Long Name Industries International Europe'];
    $isWholeOnTwoLines = "(() => { const name = [...document.querySelectorAll('main p')].find((line) => line.checkVisibility() && line.innerText.trim() === ".json_encode($company->name).'); return name.scrollWidth <= name.clientWidth && name.scrollHeight <= name.clientHeight && name.clientHeight > parseFloat(getComputedStyle(name).lineHeight) * 1.5; })()';

    openCompanyRecord($this->owner, $company, '', 390, 844)
        ->assertScript($isWholeOnTwoLines, true)
        ->resize(320, 568)
        ->assertScript($isWholeOnTwoLines, true)
        ->assertNoJavaScriptErrors();
});

it('wraps a long label in the details and gives the record buttons a 44px target on a phone', function (): void {
    resolve(CreateCustomAttribute::class)->execute($this->owner, ['entity_type' => 'opportunity', 'name' => 'Preferred renewal conversation language', 'code' => 'renewal_language', 'type' => 'text']);
    $opportunity = Opportunity::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Northwind renewal']);
    $smallButtons = "[...document.querySelectorAll('main button, main a[data-slot=button], [role=dialog] button, [role=dialog] a[data-slot=button]')].filter((button) => button.checkVisibility() && ! button.hasAttribute('aria-expanded') && button.offsetHeight < 44 && ! (parseFloat(getComputedStyle(button, '::after').height) >= 44)).map((button) => button.ariaLabel || button.innerText)";

    $this->withVite();

    visitAs($this->owner, "/app/{$this->workspace->slug}/opportunities/{$opportunity->getKey()}", 390, 844)
        ->assertScript($smallButtons, [])
        ->click(byRole('button', 'See and edit all details'))
        ->assertVisible(inRole('dialog', 'Details', 'internal:text="Preferred renewal conversation language"s'))
        ->assertScript("[...document.querySelectorAll('[role=dialog] dt *')].filter((label) => label.checkVisibility() && label.scrollWidth > label.clientWidth && label.clientWidth > 0).map((label) => label.innerText)", [])
        ->assertScript($smallButtons, [])
        ->assertNoJavaScriptErrors();
});

it('opens the preview at once, lines up its buttons and says that it is busy on every step', function (): void {
    seedCompanies($this->owner, ['Atlas Freight', 'Harbor Logistics']);
    $preview = '[data-slot="record-preview"]';
    $rowButton = companyListRow('Atlas Freight', byRole('button', 'Open preview'));

    $page = openCompaniesList($this->owner, '?sort=name:asc');
    $page->script('(() => { const send = window.fetch; window.fetch = async (url, options) => { if (String(url).includes("/preview")) { await new Promise((done) => setTimeout(done, 800)); options?.signal?.throwIfAborted(); } return send(url, options); }; })()');

    $page->hover(companyListRow('Atlas Freight', 'internal:text="Atlas Freight"s'))
        ->click($rowButton)
        ->assertAttribute($preview, 'aria-busy', 'true')
        ->assertSeeIn($preview, '1 of 2 in Companies')
        ->assertAttribute($preview, 'aria-busy', 'false');

    $close = boxOf($page, "{$preview} >> ".byRole('button', 'Close'));
    $next = boxOf($page, "{$preview} >> ".byRole('button', 'Next record'));
    $open = boxOf($page, "{$preview} >> ".byRole('link', 'Open record'));
    $panel = boxOf($page, $preview);

    expect([$close['width'], $next['width'], $open['width']])->toBe(array_fill(0, 3, $close['width']))
        ->and([$close['y'], $next['y'], $open['y']])->toBe(array_fill(0, 3, $close['y']))
        ->and($panel['x'] + $panel['width'] - $open['x'] - $open['width'])->toBeLessThan(24.0);

    $page->click("{$preview} >> ".byRole('button', 'Next record'))
        ->assertAttribute($preview, 'aria-busy', 'true')
        ->assertSeeIn($preview, '2 of 2 in Companies')
        ->assertAttribute($preview, 'aria-busy', 'false')
        ->assertNoJavaScriptErrors();
});

it('keeps the preview open while a tab lists the rest of the assignees of a task', function (): void {
    $company = seedCompanies($this->owner, ['Atlas Freight'])['Atlas Freight'];
    $member = companiesMember($this->owner, WorkspaceRole::Member, 'Priya Raman', 'priya.raman@example.com');
    $task = Task::factory()->recycle([$this->owner, $this->workspace])->create(['title' => 'Book the demo']);
    $task->assignees()->attach([$this->owner->getKey(), $member->getKey()]);
    $company->tasks()->attach($task);
    $preview = byRole('dialog', 'Atlas Freight');

    openCompaniesList($this->owner)
        ->hover(companyListRow('Atlas Freight', 'internal:text="Atlas Freight"s'))
        ->click(companyListRow('Atlas Freight', byRole('button', 'Open preview')))
        ->click("{$preview} >> ".byRole('tab', 'Tasks 1'))
        ->click("{$preview} >> table [aria-haspopup=menu] >> internal:text=\"+1\"")
        ->click('[role=menu] >> internal:text="Priya Raman"s')
        ->assertVisible("{$preview} >> ".byRole('button', 'Next record'))
        ->keys('[role=menu] >> nth=0', 'Escape')
        ->assertDontSee('Priya Raman')
        ->assertVisible("{$preview} >> ".byRole('button', 'Next record'))
        ->assertNoJavaScriptErrors();
});
