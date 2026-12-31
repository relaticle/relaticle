<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\TaskField;
use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Concerns\HasRecordPageLayout;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(HasRecordPageLayout::class, RecordOverview::class);

pest()->group('webkit');

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->company = seedCompanies($this->owner, ['Northwind Traders'])['Northwind Traders'];
    $this->slug = $this->owner->currentWorkspace->slug;
});

function phoneTaskIsDone(Task $task): bool
{
    $status = WorkspaceCustomAttribute::byCode($task->workspace_id, 'task', TaskField::STATUS->value);
    $done = $status->optionsInCategory(OptionCategory::Completed)->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all();
    $value = DB::table('custom_attribute_values')->where('entity_id', $task->getKey())->where('custom_attribute_id', $status->getKey())->value('string_value');

    return in_array((string) $value, $done, true);
}

it('puts the star and More actions in the top bar and opens the actions as a sheet', function (): void {
    $page = openCompanyRecord($this->owner, $this->company, '', 393, 852)
        ->assertVisible(inRole('navigation', 'Topbar', byRole('link', 'Companies')))
        ->assertVisible(byRole('link', 'Compose email Email'))
        ->assertVisible(byRole('button', 'New note'))
        ->assertVisible(byRole('button', 'New task'));

    $more = boxOf($page, inRole('navigation', 'Topbar', byRole('button', 'More actions')));
    $star = boxOf($page, inRole('navigation', 'Topbar', byRole('button', 'Add to favorites')));

    expect($star['x'] + $star['width'])->toBeLessThanOrEqual($more['x'] + 1)
        ->and($more['x'] + $more['width'])->toBeLessThanOrEqual(393.0);

    $page->click(byRole('button', 'More actions'))
        ->assertScript(visibleMenus().'.flat()', ['Edit', 'Ask Rela about this', 'Add to favorites', 'Copy page URL', 'Copy record ID', 'Delete record'])
        ->click(byRole('menuitem', 'Edit'))
        ->assertVisible(inRole('dialog', 'Edit Northwind Traders', byRole('heading', 'Edit Northwind Traders')))
        ->assertNoJavaScriptErrors();
});

it('leads the overview with the next task and details, and opens every detail in a sheet', function (): void {
    companyTask($this->owner, $this->company, 'Send the contract', now()->addDays(5));
    companyTask($this->owner, $this->company, 'Book the demo', now()->addDay());
    companyNote($this->owner, $this->company, 'Kickoff notes');
    $quiet = seedCompanies($this->owner, ['Quiet Corp'])['Quiet Corp'];
    Opportunity::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create(['name' => 'Northwind renewal', 'company_id' => $this->company->getKey()]);
    $sheetLink = byRole('button', 'See and edit all details');

    $page = openCompanyRecord($this->owner, $this->company, '', 393, 852)
        ->assertVisible(byRole('heading', 'Next task'))
        ->assertVisible(byRole('checkbox', 'Mark "Book the demo" as done'))
        ->assertVisible(byRole('heading', 'Details'))
        ->assertScript(termValues('Next due task'), [])
        ->assertMissing('internal:role=heading[name=/^Notes/]')
        ->assertMissing('internal:role=heading[name=/^Tasks/]')
        ->click($sheetLink)
        ->assertVisible(inRole('dialog', 'Details', byRole('heading', 'Communication Intelligence')))
        ->assertVisible(inRole('dialog', 'Details', byRole('heading', 'Record info')))
        ->assertVisible(inRole('dialog', 'Details', byRole('button', 'Edit')))
        ->keys(inRole('dialog', 'Details', byRole('heading', 'Record info')), 'Escape')
        ->assertMissing(inRole('dialog', 'Details', byRole('heading', 'Record info')))
        ->assertScript(focusedName(), 'See and edit all details');

    $page->script('window.scrollTo(0, document.body.scrollHeight)');
    $page->assertVisible(byRole('link', 'Northwind renewal'));

    $page->navigate("/app/{$this->slug}/companies/{$quiet->getKey()}")
        ->assertVisible(byRole('heading', 'Quiet Corp'))
        ->assertMissing(byRole('heading', 'Next task'));

    $page->script('window.scrollTo(0, document.body.scrollHeight)');
    $page->assertMissing('internal:role=heading[name=/^Opportunities/]')
        ->assertNoJavaScriptErrors();
});

it('ticks a task off from the next task card and from the Tasks tab, and undoes it', function (): void {
    $demo = companyTask($this->owner, $this->company, 'Book the demo', now()->addDay());
    $contract = companyTask($this->owner, $this->company, 'Send the contract', now()->addDays(5));

    $page = openCompanyRecord($this->owner, $this->company, '', 393, 852)
        ->click(byRole('checkbox', 'Mark "Book the demo" as done'))
        ->assertSee('Task completed')
        ->assertVisible(byRole('checkbox', 'Mark "Send the contract" as done'));

    waitForDatabase($page, fn (): bool => phoneTaskIsDone($demo));

    expect(phoneTaskIsDone($demo))->toBeTrue();

    $page->navigate("/app/{$this->slug}/companies/{$this->company->getKey()}?relation=2")
        ->click(byRole('checkbox', 'Mark complete: Send the contract'))
        ->assertSee('Task completed')
        ->assertScript(struckThrough('Send the contract'), true);

    waitForDatabase($page, fn (): bool => phoneTaskIsDone($contract));

    expect(phoneTaskIsDone($contract))->toBeTrue();

    $page->click(byRole('button', 'Undo'))
        ->assertScript(struckThrough('Send the contract'), false)
        ->assertNoJavaScriptErrors();

    waitForDatabase($page, fn (): bool => ! phoneTaskIsDone($contract));

    expect(phoneTaskIsDone($contract))->toBeFalse();
});

it('marks a deleted company with a bar and brings it back with Restore', function (): void {
    $this->company->delete();

    openCompanyRecord($this->owner, $this->company, '', 393, 852)
        ->assertSee('This record is deleted.')
        ->assertMissing(byRole('button', 'Add to favorites'))
        ->assertMissing(byRole('button', 'New note'))
        ->assertMissing(byRole('button', 'New task'))
        ->click(byRole('button', 'More actions'))
        ->assertScript('(() => '.visibleMenus().'.flat().filter((item) => /favorites|Delete record/.test(item)))()', [])
        ->keys(byRole('menuitem', 'Copy page URL'), 'Escape')
        ->assertScript(visibleMenus(), [])
        ->click(byRole('button', 'Restore'))
        ->click(inRole('alertdialog', 'Restore Northwind Traders', byRole('button', 'Restore')))
        ->assertDontSee('This record is deleted.')
        ->assertVisible(byRole('button', 'Add to favorites'))
        ->assertVisible(byRole('button', 'New note'))
        ->assertNoJavaScriptErrors();

    expect(Company::query()->withoutGlobalScopes()->find($this->company->getKey())?->trashed())->toBeFalse();
});

it('opens the composer to an address that is tapped in the details', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $this->owner->getKey(),
        'workspace_id' => $this->owner->currentWorkspace->getKey(),
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));
    setCompanyAttribute($this->owner, $this->company, companyAttribute($this->owner, 'billing_email', 'Billing email', 'email'), ['billing@northwind.example']);

    openCompanyRecord($this->owner, $this->company, '', 393, 852)
        ->click(byRole('button', 'See and edit all details'))
        ->click(inRole('dialog', 'Details', byRole('link', 'billing@northwind.example')))
        ->waitForText('New email')
        ->assertVisible(byRole('textbox', 'Subject'))
        ->assertSee('billing@northwind.example')
        ->assertMissing(byRole('dialog', 'Details'))
        ->assertNoJavaScriptErrors();
});
