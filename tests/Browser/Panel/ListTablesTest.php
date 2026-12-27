<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\CustomAttributeType;
use App\Filament\Components\Tables\RecordChipColumn;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Providers\Filament\AppPanelProvider;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;

mutates(AppPanelProvider::class, RecordChipColumn::class);

const ROWS_ARE_TWO_LINES = '[...document.querySelectorAll(".fi-ta-row")].every((row) => row.getBoundingClientRect().height >= 64 && row.getBoundingClientRect().height <= 72)';

const ROWS_STACKED = '[...document.querySelectorAll(".fi-ta-row")].every((row) => getComputedStyle(row).display !== "table-row")';

const SEARCH_FILLS_TOOLBAR = '(() => { const toolbar = document.querySelector(".fi-ta-header-toolbar"); const style = getComputedStyle(toolbar); const start = toolbar.getBoundingClientRect().left + parseFloat(style.paddingLeft); const width = toolbar.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight); const group = toolbar.querySelector(":scope > :has(> .fi-ta-search-field)"); const used = [...toolbar.children].filter((child) => child.getBoundingClientRect().width > 0).reduce((sum, child) => sum + child.getBoundingClientRect().width + parseFloat(getComputedStyle(child).marginInlineStart) + parseFloat(getComputedStyle(child).marginInlineEnd), 0); return Math.round(group.getBoundingClientRect().left) === Math.round(start) && Math.round(used) === Math.round(width); })()';

const TABLE_SCROLLS_SIDEWAYS = '(() => { const content = document.querySelector(".fi-ta-content-ctn"); return content.scrollWidth > content.clientWidth; })()';

function seedListRows(User $user): void
{
    $workspace = $user->ownedWorkspaces()->first();

    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Northwind Traders International Holdings Group']);
    People::factory()->recycle([$user, $workspace])->create(['company_id' => $company->getKey()]);
    $opportunity = Opportunity::factory()->recycle([$user, $workspace])->create();
    $task = Task::factory()->recycle([$user, $workspace])->create();
    $task->companies()->attach($company);

    TenantContextService::setTenantId($workspace->getKey());
    $amount = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::AMOUNT->value)->firstOrFail();
    $opportunity->saveCustomAttributeValue($amount, 5000);
    TenantContextService::setTenantId(null);

    Import::factory()->create([
        'workspace_id' => (string) $workspace->getKey(),
        'user_id' => (string) $user->getKey(),
        'status' => ImportStatus::Completed,
    ]);
}

it('shows each list row as two lines so no column sits off a phone screen', function (string $path, string $filledColumn, bool $searchable): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    seedListRows($user);

    visitAs($user, "/app/{$workspace->slug}/{$path}", 390, 844)
        ->assertVisible('.fi-ta-row')
        ->assertScript(ROWS_STACKED, true)
        ->assertScript(ROWS_ARE_TWO_LINES, true)
        ->assertScript("(() => { const cell = document.querySelector('.fi-ta-row [class~=\"fi-ta-cell-{$filledColumn}\"]'); const box = cell.getBoundingClientRect(); return cell.checkVisibility() && box.width > 0 && box.right <= innerWidth; })()", true)
        ->assertScript(TABLE_SCROLLS_SIDEWAYS, false)
        ->assertScript($searchable ? SEARCH_FILLS_TOOLBAR : 'document.querySelector(".fi-ta-search-field") === null', true)
        ->assertNoJavaScriptErrors();
})->with([
    'tasks' => ['tasks', 'relations', false],
    'companies' => ['companies', 'updated-at', false],
    'people' => ['people', 'company.name', false],
    'opportunities' => ['opportunities?view=all', 'custom-attributes.amount', false],
    'import-history' => ['import-history', 'status', true],
]);

it('shows the bulk bar only while a record is selected, and the rows stay put', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    seedListRows($user);

    $firstRowTop = 'Math.round(document.querySelector(".fi-ta-row").getBoundingClientRect().top)';

    $page = visitAs($user, "/app/{$workspace->slug}/companies", 1440, 900)
        ->assertVisible('[data-filter-bar]')
        ->assertMissing('.fi-bulk-bar');

    $before = $page->script($firstRowTop);

    $page->click('.fi-ta-record-checkbox')
        ->assertVisible('.fi-bulk-bar')
        ->assertSeeIn('.fi-bulk-bar-count', '1')
        ->assertSeeIn('.fi-bulk-bar-selection', 'Selected')
        ->assertMissing('.fi-ta-selection-indicator')
        ->assertScript($firstRowTop, $before)
        ->click('.fi-bulk-bar-selection')
        ->assertMissing('.fi-bulk-bar')
        ->assertNoJavaScriptErrors();
});

it('moves focus to the select all checkbox when the selection is cleared from the bulk bar', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    seedListRows($user);

    visitAs($user, "/app/{$workspace->slug}/companies", 1440, 900)
        ->click('.fi-ta-record-checkbox')
        ->assertVisible('.fi-bulk-bar')
        ->click('.fi-bulk-bar-selection')
        ->assertMissing('.fi-bulk-bar')
        ->assertScript('document.activeElement === document.querySelector(".fi-ta-table thead .fi-ta-selection-cell input[type=checkbox]")', true)
        ->assertNoJavaScriptErrors();
});

it('deletes a selected record from the bulk bar\'s More menu, which opens above the bar', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Atlas Freight']);

    $menuAboveBar = <<<'JS'
        (() => {
            const panel = [...document.querySelectorAll('.fi-dropdown-panel')].find((candidate) => candidate.style.display === 'block');

            return Math.round(panel.getBoundingClientRect().bottom) <= Math.round(document.querySelector('.fi-bulk-bar').getBoundingClientRect().top);
        })();
    JS;

    visitAs($user, "/app/{$workspace->slug}/companies", 1440, 900)
        ->click('.fi-ta-record-checkbox')
        ->click('.fi-bulk-bar .fi-dropdown-trigger')
        ->assertScript($menuAboveBar, true)
        ->click('Delete selected')
        ->click('.fi-modal-open .fi-modal-footer-actions button.fi-color-danger')
        ->assertDontSee('Atlas Freight')
        ->assertMissing('.fi-bulk-bar')
        ->assertNoJavaScriptErrors();

    expect($company->fresh()->trashed())->toBeTrue();
});

it('keeps the list table header row on desktop', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    seedListRows($user);

    visitAs($user, "/app/{$workspace->slug}/tasks", 1440, 900)
        ->assertVisible('.fi-ta-header-cell.fi-ta-header-cell-title')
        ->assertScript('[...document.querySelectorAll(".fi-ta-row .fi-ta-cell-label")].some((label) => label.offsetParent !== null)', false)
        ->assertNoJavaScriptErrors();
});

it('drops a table load that is still running when the member opens another page', function (string $hold): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    seedListRows($user);

    $page = visitAs($user, "/app/{$workspace->slug}/people", 1440, 900)
        ->assertVisible('.fi-ta-row');

    $page->script(<<<JS
        (() => {
            const held = [];
            const send = window.fetch;
            const hold = (start, signal) => new Promise((resolve, reject) => {
                signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
                const release = () => start().then(resolve, reject);
                window.fetch === send ? release() : held.push(release);
            });
            const holdBody = async (url, options) => {
                const response = await send(url, options);
                const text = response.text.bind(response);
                response.text = () => hold(text, options.signal);
                return response;
            };
            window.fetch = (url, options = {}) => {
                if (! String(options.body ?? '').includes('"loadTable"')) return send(url, options);
                return '{$hold}' === 'body' ? holdBody(url, options) : hold(() => send(url, options), options.signal);
            };
            window.tableLoadsHeld = () => held.length;
            window.releaseTableLoads = () => {
                window.fetch = send;
                held.splice(0).forEach((release) => release());
            };
        })();
    JS);

    $page->click("a.fi-sidebar-item-btn[href$='/app/{$workspace->slug}/companies']")
        ->assertPathIs("/app/{$workspace->slug}/companies")
        ->assertVisible('.fi-ta-skeleton')
        ->assertScript('window.tableLoadsHeld()', 1)
        ->click("a.fi-sidebar-item-btn[href$='/app/{$workspace->slug}/tasks']")
        ->assertPathIs("/app/{$workspace->slug}/tasks");

    $page->script('window.releaseTableLoads()');

    $page->wait(1)
        ->assertMissing('.fi-ta-skeleton')
        ->assertNoJavaScriptErrors();
})->with(['before its answer' => 'answer', 'while its answer arrives' => 'body']);

it('offers to load a table again when the connection drops', function (string $drop): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    seedListRows($user);

    $page = visitAs($user, "/app/{$workspace->slug}/people", 1440, 900)
        ->assertVisible('.fi-ta-row');

    $page->script(<<<JS
        (() => {
            const send = window.fetch;
            const drop = () => Promise.reject(new TypeError('Failed to fetch'));
            window.fetch = async (url, options = {}) => {
                if (! String(options.body ?? '').includes('"loadTable"')) return send(url, options);
                window.fetch = send;
                if ('{$drop}' === 'refused') return drop();
                const response = await send(url, options);
                const answer = await response.text();
                response.text = () => '{$drop}' === 'cut' ? drop() : Promise.resolve(answer.slice(0, answer.length / 2));
                return response;
            };
        })();
    JS);

    $page->click("a.fi-sidebar-item-btn[href$='/app/{$workspace->slug}/companies']")
        ->assertPathIs("/app/{$workspace->slug}/companies")
        ->assertSee('This list could not be loaded')
        ->assertMissing('.fi-ta-skeleton')
        ->click('Try again')
        ->assertVisible('.fi-ta-record-checkbox')
        ->assertDontSee('This list could not be loaded');
})->with([
    'before its answer' => 'refused',
    'while its answer arrives' => 'cut',
    'and the browser accepts half an answer' => 'half',
]);

it('keeps a linked company chip inside its cell link', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    seedListRows($user);

    visitAs($user, "/app/{$workspace->slug}/people")
        ->assertScript('document.querySelector(\'[class~="fi-ta-cell-company.name"] a.fi-ta-col .fi-record-chip\') !== null', true)
        ->assertNoJavaScriptErrors();
});

it('keeps a long record name inside its phone row, clear of its checkbox', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    Company::factory()->recycle([$user, $workspace])->create(['name' => 'Long Name Industries International Holdings Limited']);

    $titleClearOfCheckbox = <<<'JS'
        (() => {
            const row = document.querySelector('.fi-ta-row');
            const range = document.createRange();
            range.selectNodeContents(row.querySelector('.fi-ta-cell-content .fi-record-chip, .fi-ta-cell-content .fi-ta-text-item'));

            return Math.floor(range.getBoundingClientRect().left) >= Math.ceil(row.querySelector('.fi-ta-record-checkbox').getBoundingClientRect().right)
                && row.querySelector('td[data-column-title]').getBoundingClientRect().right <= innerWidth;
        })();
    JS;

    $page = visitAs($user, "/app/{$workspace->slug}/companies", 320, 568)
        ->assertVisible('.fi-ta-row');

    openPhoneTool($page, 'select')
        ->assertVisible('.fi-ta-record-checkbox')
        ->assertScript($titleClearOfCheckbox, true)
        ->assertNoJavaScriptErrors();
});

it('shortens a long company name before the status beside it on a narrow phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Northwind Traders International Holdings Group']);

    TenantContextService::setTenantId($workspace->getKey());
    $fields = CustomAttribute::query()->with('options')->forEntity(Task::class)->get()->keyBy('code');
    $status = $fields[TaskField::STATUS->value];
    $status->options->firstWhere('name', 'In progress')->update(['name' => 'Waiting for the customer to answer']);

    foreach (['To do', 'Waiting for the customer to answer'] as $label) {
        $task = Task::factory()->recycle([$user, $workspace])->create();
        $task->companies()->attach($company);
        $task->saveCustomAttributeValue($status, $status->options->firstWhere('name', $label)->getKey());
        $task->saveCustomAttributeValue($fields[TaskField::DUE_DATE->value], now()->addYear());
    }
    TenantContextService::setTenantId(null);

    $cutFromStatus = <<<'JS'
        ((status, side) => {
            const badge = [...document.querySelectorAll('.fi-ta-row [class~="fi-ta-cell-custom-attributes.status"] .fi-badge')].find((badge) => badge.textContent.trim() === status);
            const word = document.createRange();
            word.selectNodeContents(badge);
            const cut = word.getBoundingClientRect()[side] - badge.getBoundingClientRect()[side];

            return Math.round(Math.max(0, side === 'left' ? -cut : cut));
        })
    JS;

    visitAs($user, "/app/{$workspace->slug}/tasks", 360, 780)
        ->assertVisible('.fi-ta-row >> nth=0')
        ->assertScript("{$cutFromStatus}('To do', 'left')", 0)
        ->assertScript("{$cutFromStatus}('To do', 'right')", 0)
        ->assertScript("{$cutFromStatus}('Waiting for the customer to answer', 'left')", 0)
        ->assertNoJavaScriptErrors();
});

it('gives a stage with no second field beside it the whole line on a narrow phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $opportunity = Opportunity::factory()->recycle([$user, $workspace])->create();

    TenantContextService::setTenantId($workspace->getKey());
    $fields = CustomAttribute::query()->with('options')->forEntity(Opportunity::class)->get()->keyBy('code');
    $stage = $fields[OpportunityField::STAGE->value];
    $opportunity->saveCustomAttributeValue($stage, $stage->options->firstWhere('name', 'Proposal/Price Quote')->getKey());
    $opportunity->saveCustomAttributeValue($fields[OpportunityField::AMOUNT->value], 19800);
    TenantContextService::setTenantId(null);

    visitAs($user, "/app/{$workspace->slug}/opportunities?view=all", 320, 568)
        ->assertVisible('.fi-ta-row')
        ->assertScript('((badge) => badge.scrollWidth - badge.clientWidth)(document.querySelector(\'.fi-ta-row [class~="fi-ta-cell-custom-attributes.stage"] .fi-badge\'))', 0)
        ->assertNoJavaScriptErrors();
});

it('shortens a long member name before the event beside it in the phone activity log', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create(['name' => 'Alexandra Whitfield-Montgomery']);
    $workspace = $user->ownedWorkspaces()->first();
    $this->actingAs($user);
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Zoom']);
    $company->update(['name' => 'Northwind Traders International Holdings Group']);

    $cutFromEvent = <<<'JS'
        ((event) => {
            const badge = [...document.querySelectorAll('.fi-ta-row .fi-ta-cell-event .fi-badge')].find((badge) => badge.textContent.trim() === event);

            return badge.scrollWidth - badge.clientWidth;
        })
    JS;

    $changeEndsInEllipsis = <<<'JS'
        (() => {
            const text = [...document.querySelectorAll('.fi-ta-row [data-phone-line] .fi-ta-text-item')].find((text) => text.scrollWidth > text.clientWidth);
            const style = getComputedStyle(text);

            return style.display === 'block' && style.textOverflow === 'ellipsis';
        })()
    JS;

    visitAs($user, "/app/{$workspace->slug}/workspace/activity", 360, 780)
        ->assertVisible('.fi-ta-row >> nth=0')
        ->assertScript("{$cutFromEvent}('Created')", 0)
        ->assertScript("{$cutFromEvent}('Updated')", 0)
        ->assertScript($changeEndsInEllipsis, true)
        ->assertNoJavaScriptErrors();
});

it('hides a column set visibleFrom sm in a phone card and shows it from sm up', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    Company::factory()->recycle([$user, $workspace])->create();

    $createdAtDisplayed = 'getComputedStyle(document.querySelector(\'.fi-ta-row [class~="fi-ta-cell-created-at"]\')).display !== "none"';

    $page = visitAs($user, "/app/{$workspace->slug}/companies", 390, 844)
        ->assertVisible('.fi-ta-row')
        ->assertScript($createdAtDisplayed, false);

    $page->resize(1440, 900)
        ->assertScript($createdAtDisplayed, true)
        ->assertNoJavaScriptErrors();
});

it('hides a phone card row whose value is empty', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    People::factory()->recycle([$user, $workspace])->create(['company_id' => null]);

    $emptyRowShown = 'getComputedStyle(document.querySelector(\'.fi-ta-row [class~="fi-ta-cell-company.name"]\')).display !== "none"';

    visitAs($user, "/app/{$workspace->slug}/people", 390, 844)
        ->assertVisible('.fi-ta-row')
        ->assertScript($emptyRowShown, false)
        ->assertNoJavaScriptErrors();
});

it('keeps every filter field option inside the phone filter sheet', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    Company::factory()->recycle([$user, $workspace])->create();

    foreach (range(1, 12) as $number) {
        resolve(CreateCustomAttribute::class)->execute($user, [
            'entity_type' => 'company',
            'name' => "Note {$number}",
            'code' => "note_{$number}",
            'type' => CustomAttributeType::TEXT->value,
        ]);
    }

    $page = visitAs($user, "/app/{$workspace->slug}/companies", 390, 664)
        ->assertVisible('.fi-ta-row');

    openPhoneTool($page, 'filter')
        ->assertVisible('[data-filter-bar] [data-pop-item] >> nth=0')
        ->assertNoJavaScriptErrors();

    $lastOptionReachable = <<<'JS'
        (() => {
            const sheet = [...document.querySelectorAll('[data-filter-bar] [data-pop]')].find((pop) => pop.checkVisibility());
            const options = [...sheet.querySelectorAll('[data-pop-item]')];
            const last = options.at(-1);

            last.scrollIntoView({ block: 'nearest' });

            const box = last.getBoundingClientRect();
            const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);

            return {
                listsEveryField: options.length >= 13,
                insideScreen: box.bottom <= innerHeight && box.top >= 0,
                reachable: last.contains(hit),
            };
        })();
    JS;

    expect($page->script($lastOptionReachable))->toBe(['listsEveryField' => true, 'insideScreen' => true, 'reachable' => true]);
});

it('keeps the bulk bar on screen on a phone while rows are ticked', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    Company::factory()->count(15)->recycle([$user, $workspace])->create();

    $barOnScreen = <<<'JS'
        (() => {
            const bar = document.querySelector('.fi-bulk-bar').getBoundingClientRect();
            const more = document.querySelector('.fi-bulk-bar .fi-dropdown-trigger button').getBoundingClientRect();

            return Math.round(bar.bottom) <= innerHeight
                && bar.left >= 0 && bar.right <= innerWidth
                && document.querySelector('.fi-bulk-bar').contains(document.elementFromPoint(more.left + more.width / 2, more.top + more.height / 2));
        })();
    JS;

    $page = visitAs($user, "/app/{$workspace->slug}/companies", 390, 664)
        ->assertVisible('.fi-ta-row >> nth=14');

    openPhoneTool($page, 'select')->script('window.scrollTo(0, document.documentElement.scrollHeight)');

    $page->click('.fi-ta-row >> nth=14')
        ->assertVisible('.fi-bulk-bar')
        ->assertScript($barOnScreen, true)
        ->assertNoJavaScriptErrors();
});

it('keeps the last option of a long choice list inside the phone filter sheet', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    Company::factory()->recycle([$user, $workspace])->create();

    resolve(CreateCustomAttribute::class)->execute($user, [
        'entity_type' => 'company',
        'name' => 'Tier',
        'code' => 'tier',
        'type' => CustomAttributeType::SELECT->value,
        'options' => array_map(static fn (int $number): array => ['name' => "Tier {$number}"], range(1, 14)),
    ]);

    $page = visitAs($user, "/app/{$workspace->slug}/companies", 390, 664)
        ->assertVisible('.fi-ta-row');

    openPhoneTool($page, 'filter')
        ->click('[data-pop-item][data-field="custom_attributes.tier"]')
        ->assertVisible('[data-filter-option] >> nth=0')
        ->assertNoJavaScriptErrors();

    $lastOptionReachable = <<<'JS'
        (() => {
            const sheet = [...document.querySelectorAll('[data-filter-bar] [data-pop]')].find((pop) => pop.checkVisibility());
            const options = [...sheet.querySelectorAll('[data-filter-option]')];
            const last = options.at(-1);

            last.scrollIntoView({ block: 'nearest' });

            const box = last.getBoundingClientRect();
            const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);

            return {
                listsEveryOption: options.length === 14,
                insideScreen: box.bottom <= innerHeight && box.top >= 0,
                reachable: last.contains(hit),
            };
        })();
    JS;

    expect($page->script($lastOptionReachable))->toBe(['listsEveryOption' => true, 'insideScreen' => true, 'reachable' => true]);
});
