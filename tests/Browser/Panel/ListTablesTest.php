<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Workspaces\Controllers\ActivityController;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Controllers\ImportHistoryController;
use Relaticle\ImportWizard\Models\Import;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(RecordPageController::class, ActivityController::class, ImportHistoryController::class);

const LONG_COMPANY_NAME = 'Northwind Traders International Holdings Group';

const TEXT_CUT_OFF = <<<'JS'
((text) => {
    const texts = document.createTreeWalker(document.querySelector('main'), NodeFilter.SHOW_TEXT)
    const range = document.createRange()
    const clips = []

    while (texts.nextNode() && texts.currentNode.data.trim() !== text) {}

    range.selectNodeContents(texts.currentNode)

    for (let box = texts.currentNode.parentElement; box; box = box.parentElement) {
        if (getComputedStyle(box).overflowX !== 'visible') {
            clips.push(box.getBoundingClientRect())
        }
    }

    const word = range.getBoundingClientRect()

    return { left: Math.round(Math.max(0, ...clips.map((clip) => clip.left - word.left))), right: Math.round(Math.max(0, word.right - innerWidth, ...clips.map((clip) => word.right - clip.right))) }
})
JS;

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Alexandra Whitfield-Montgomery']);
    $this->workspace = $this->user->currentWorkspace;
    $this->owned = [$this->user, $this->workspace];
    $this->home = "/app/{$this->workspace->slug}";
    $this->inWorkspace = fn (Closure $seed): mixed => resolve(CurrentWorkspace::class)->within($this->workspace, $seed);
});

function lastOptionOf(AwaitableWebpage $page, string $list): array
{
    return $page->script(<<<JS
        (() => {
            const list = [...document.querySelectorAll('[role=listbox]')].find((element) => element.checkVisibility() && element.getAttribute('aria-label') === '{$list}');
            const options = [...list.querySelectorAll('[role=option]')];
            const last = options.at(-1);
            const isScrolled = last.getBoundingClientRect().bottom > innerHeight;

            last.scrollIntoView({ block: 'nearest' });

            const box = last.getBoundingClientRect();

            return {
                options: options.length,
                startsBelowTheScreen: isScrolled,
                isReachable: box.top >= 0 && box.bottom <= innerHeight && last.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2)),
            };
        })()
        JS);
}

it('shows each list row as two lines so no column sits off a phone screen', function (): void {
    $company = Company::factory()->recycle($this->owned)->create(['name' => LONG_COMPANY_NAME]);
    People::factory()->recycle($this->owned)->create(['company_id' => $company->getKey()]);
    Task::factory()->recycle($this->owned)->create()->companies()->attach($company);
    ($this->inWorkspace)(fn (): Opportunity => Opportunity::factory()->recycle($this->owned)->create(['custom_attributes' => [OpportunityField::AMOUNT->value => 5000]]));
    Import::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->user->getKey(), 'status' => ImportStatus::Completed]);

    $page = visitAs($this->user, $this->home, 390, 844);
    $rows = '(() => { const rows = [...document.querySelectorAll("main ul[aria-label] > li")]; return { areTwoLines: rows.length > 0 && rows.every((row) => row.offsetHeight >= 64 && row.offsetHeight <= 72), areInside: rows.every((row) => [...row.querySelectorAll("*")].every((part) => part.getBoundingClientRect().right <= innerWidth)), sideways: document.documentElement.scrollWidth - innerWidth }; })()';
    $shown = [];

    foreach (['tasks' => LONG_COMPANY_NAME, 'companies' => 'ago', 'people' => LONG_COMPANY_NAME, 'opportunities?view=all' => '$5,000.00', 'import-history' => 'Completed'] as $path => $value) {
        $page->navigate("{$this->home}/{$path}")->assertSeeIn('main ul[aria-label] > li', $value);
        $shown[$path] = $page->script($rows);
    }

    expect($shown)->each->toBe(['areTwoLines' => true, 'areInside' => true, 'sideways' => 0]);

    $search = boxOf($page, 'main [data-slot=input-group]');
    $filter = boxOf($page, 'main >> '.byRole('button', 'Filter'));

    expect($search['x'])->toBe(16.0)
        ->and($filter['x'] - $search['x'] - $search['width'])->toBeLessThanOrEqual(8.0)
        ->and($filter['x'] + $filter['width'])->toBeGreaterThanOrEqual(374.0);
    $page->assertNoJavaScriptErrors();
});

it('shows the bulk bar only while a record is selected, and the rows stay put', function (): void {
    Company::factory()->recycle($this->owned)->create();
    $bar = byRole('toolbar', 'Actions for the selected records');
    $row = 'table tbody > tr';

    $page = visitAs($this->user, "{$this->home}/companies", 1440, 900)
        ->assertVisible($row)
        ->assertMissing($bar);
    $top = boxOf($page, $row)['y'];

    $page->click("{$row} >> [role=checkbox]")
        ->assertVisible("{$bar} >> ".byRole('button', '1 selected. Clear selection'));

    expect(boxOf($page, $row)['y'])->toBe($top);

    $page->click("{$bar} >> ".byRole('button', 'More'))
        ->assertVisible(byRole('menuitem', 'Delete selected'))
        ->wait(0.3);
    $menu = boxOf($page, byRole('menu', 'More'));

    expect($menu['y'] + $menu['height'])->toBeLessThanOrEqual(boxOf($page, $bar)['y']);

    $page->keys(':focus', 'Escape')
        ->assertMissing(byRole('menu', 'More'))
        ->click("{$bar} >> ".byRole('button', '1 selected. Clear selection'))
        ->assertMissing($bar)
        ->assertScript('document.activeElement.matches("thead [data-page-checkbox]")')
        ->assertNoJavaScriptErrors();
});

it('stays on the page of the second link when the list of the first one answers later', function (): void {
    Company::factory()->recycle($this->owned)->create();
    Task::factory()->recycle($this->owned)->create(['title' => 'Send the proposal']);

    $page = visitAs($this->user, "{$this->home}/people", 1440, 900);
    $page->script(slowRequest('GET', '/companies', answerAfter: 1500));

    $page->click('#sidebar >> '.byRole('link', 'Companies'))
        ->click('#sidebar >> '.byRole('link', 'Tasks'))
        ->assertPathIs("{$this->home}/tasks")
        ->assertSee('Send the proposal')
        ->wait(2)
        ->assertPathIs("{$this->home}/tasks")
        ->assertSee('Send the proposal')
        ->assertNoJavaScriptErrors();
});

it('says so when the connection drops on the way to a list, and opens it on the next click', function (string $drop): void {
    config(['app.debug' => false]);
    Company::factory()->recycle($this->owned)->create(['name' => 'Atlas Freight']);

    $page = visitAs($this->user, "{$this->home}/people", 1440, 900);
    $page->script(<<<JS
        (() => {
            const { open, send } = XMLHttpRequest.prototype;
            const text = Object.getOwnPropertyDescriptor(XMLHttpRequest.prototype, 'responseText').get;
            window.isDown = true;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.isList = new URL(url, location.href).pathname.endsWith('/companies');
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (!window.isDown || !this.isList) { return send.call(this, body); }
                if ('{$drop}' === 'refused') { return setTimeout(() => this.onerror(), 50); }
                const { onload } = this;
                this.onload = () => {
                    const whole = text.call(this);
                    Object.defineProperty(this, 'responseText', { value: whole.slice(0, whole.length / 2) });
                    onload.call(this);
                };
                return send.call(this, body);
            };
        })()
        JS);

    $page->click('#sidebar >> '.byRole('link', 'Companies'))
        ->assertSee(__('filament-panels::error-notifications.title'))
        ->assertPathIs("{$this->home}/people");
    $page->script('window.isDown = false');

    $page->click('#sidebar >> '.byRole('link', 'Companies'))
        ->assertPathIs("{$this->home}/companies")
        ->assertSee('Atlas Freight');
})->with(['before its answer' => 'refused', 'and the browser accepts half an answer' => 'half']);

it('keeps a long record name inside its phone row, clear of its checkbox', function (): void {
    $name = 'Long Name Industries International Holdings Limited';
    Company::factory()->recycle($this->owned)->create(['name' => $name]);
    $row = inRole('list', 'companies', 'li');

    $page = visitAs($this->user, "{$this->home}/companies", 320, 568)->assertVisible($row);
    openPhoneTool($page, 'select')->assertVisible("{$row} >> [role=checkbox]");

    $tick = boxOf($page, "{$row} >> [role=checkbox]");
    $title = boxOf($page, "{$row} >> ".byRole('button', $name));

    expect($title['x'])->toBeGreaterThanOrEqual($tick['x'] + $tick['width'])
        ->and($title['x'] + $title['width'])->toBeLessThanOrEqual(320.0);
    $page->assertNoJavaScriptErrors();
});

it('shortens a long company name before the status beside it on a narrow phone', function (): void {
    $company = Company::factory()->recycle($this->owned)->create(['name' => LONG_COMPANY_NAME]);
    $status = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'task', TaskField::STATUS->value);
    $options = $status->options()->withoutGlobalScopes()->get();
    $waiting = 'Waiting for the customer to answer';
    $options->firstWhere('name', 'In progress')->update(['name' => $waiting]);

    foreach (['To do', $waiting] as $name) {
        ($this->inWorkspace)(fn (): Task => Task::factory()->recycle($this->owned)->create([
            'custom_attributes' => [TaskField::STATUS->value => $options->firstWhere('name', $name)->getKey(), TaskField::DUE_DATE->value => now()->addYear()->toDateTimeString()],
        ]))->companies()->attach($company);
    }

    visitAs($this->user, "{$this->home}/tasks", 360, 780)
        ->assertVisible(inRole('list', 'tasks', 'li >> nth=0'))
        ->assertScript(TEXT_CUT_OFF.'("To do")', ['left' => 0, 'right' => 0])
        ->assertScript(TEXT_CUT_OFF."('{$waiting}').left", 0)
        ->assertScript(TEXT_CUT_OFF."('".LONG_COMPANY_NAME."').right > 0")
        ->assertNoJavaScriptErrors();
});

it('gives a stage with no second field beside it the whole line, and a record without values none, on a narrow phone', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', OpportunityField::STAGE->value);
    $name = 'Proposal/Price Quote';
    ($this->inWorkspace)(fn (): Opportunity => Opportunity::factory()->recycle($this->owned)->create([
        'custom_attributes' => [OpportunityField::STAGE->value => $stage->options()->withoutGlobalScopes()->firstWhere('name', $name)->getKey(), OpportunityField::AMOUNT->value => 19800],
    ]));
    People::factory()->recycle($this->owned)->create(['name' => 'Dana Reyes', 'company_id' => null]);

    visitAs($this->user, "{$this->home}/opportunities?view=all", 320, 568)
        ->assertSeeIn(inRole('list', 'opportunities', 'li'), '$19,800.00')
        ->assertScript(TEXT_CUT_OFF."('{$name}')", ['left' => 0, 'right' => 0])
        ->navigate("{$this->home}/people")
        ->assertVisible(inRole('list', 'people', 'li'))
        ->assertScript('document.querySelector("ul[aria-label=people] > li").innerText.trim()', 'Dana Reyes')
        ->assertNoJavaScriptErrors();
});

it('shortens a long member name before the event beside it in the phone activity log', function (): void {
    $this->actingAs($this->user);
    Company::factory()->recycle($this->owned)->create(['name' => 'Zoom'])->update(['name' => LONG_COMPANY_NAME]);

    visitAs($this->user, "{$this->home}/workspace/activity", 360, 780)
        ->assertVisible('main li[data-row] >> nth=0')
        ->assertScript(TEXT_CUT_OFF.'("Created")', ['left' => 0, 'right' => 0])
        ->assertScript(TEXT_CUT_OFF.'("Updated")', ['left' => 0, 'right' => 0])
        ->assertScript('[...document.querySelectorAll("main li[data-row] span[title]")].some((change) => change.scrollWidth > change.clientWidth && getComputedStyle(change).textOverflow === "ellipsis")')
        ->assertNoJavaScriptErrors();
});

it('leaves the creation date out of a phone row and shows its column from sm up', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    Company::factory()->recycle($this->owned)->create(['created_at' => now()->subMonths(3)]);
    rememberCompaniesTable($this->user, ['columns' => array_map(static fn (string $name): array => ['type' => 'column', 'name' => $name, 'isToggled' => true], ['name', 'created_at'])]);

    visitAs($this->user, "{$this->home}/companies", 390, 844)
        ->assertVisible(inRole('list', 'companies', 'li'))
        ->assertDontSeeIn(inRole('list', 'companies', 'li'), 'Aug')
        ->resize(1440, 900)
        ->assertVisible('th[data-column=created_at]')
        ->assertSeeIn('td[data-column=created_at]', 'Aug')
        ->assertNoJavaScriptErrors();
});

it('keeps the last field and the last option of long lists inside the phone filter sheet', function (): void {
    Company::factory()->recycle($this->owned)->create();
    companyAttribute($this->user, 'tier', 'Tier', 'select', array_map(static fn (int $number): string => "Tier {$number}", range(1, 14)));

    foreach (range(1, 12) as $number) {
        companyAttribute($this->user, "note_{$number}", "Note {$number}", 'text');
    }

    $page = visitAs($this->user, "{$this->home}/companies", 390, 664);
    openPhoneTool($page, 'filter')
        ->assertVisible(inRole('listbox', 'Add filter', byRole('option', 'Tier')));

    $fields = lastOptionOf($page, 'Add filter');

    $page->click(inRole('listbox', 'Add filter', byRole('option', 'Tier')))
        ->click(inRole('listbox', 'Conditions for Tier', byRole('option', 'is any of')))
        ->assertVisible(inRole('listbox', 'Value for Tier is any of', byRole('option', 'Tier 1')))
        ->wait(0.3);

    expect($fields['options'])->toBeGreaterThanOrEqual(13)
        ->and($fields)->toMatchArray(['startsBelowTheScreen' => true, 'isReachable' => true])
        ->and(lastOptionOf($page, 'Value for Tier is any of'))->toBe(['options' => 14, 'startsBelowTheScreen' => true, 'isReachable' => true]);
    $page->assertNoJavaScriptErrors();
});

it('keeps the bulk bar on screen on a phone while rows are ticked', function (): void {
    Company::factory()->count(15)->recycle($this->owned)->create();
    $last = inRole('list', 'companies', 'li >> nth=14');
    $bar = byRole('toolbar', 'Actions for the selected records');

    $page = visitAs($this->user, "{$this->home}/companies", 390, 664)->assertVisible($last);
    openPhoneTool($page, 'select')
        ->click("{$last} >> [role=checkbox]")
        ->assertVisible($bar);

    expect($page->script('scrollY'))->toBeGreaterThan(0)
        ->and($box = boxOf($page, $bar))->toMatchArray(['x' => 0.0, 'width' => 390.0])
        ->and($box['y'] + $box['height'])->toBe(664.0);

    $page->click("{$bar} >> ".byRole('button', 'More'))
        ->assertVisible(byRole('menuitem', 'Delete selected'))
        ->assertNoJavaScriptErrors();
});
