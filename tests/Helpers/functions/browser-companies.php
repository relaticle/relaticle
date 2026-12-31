<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Support\Selector;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Tests\Helpers\WorkspaceCustomAttribute;

function companiesUiIsReact(): bool
{
    $ui = getenv('COMPANIES_UI');

    return match ($ui === false || $ui === '' ? 'filament' : $ui) {
        'filament' => false,
        'react' => true,
        default => throw new InvalidArgumentException("COMPANIES_UI must be filament or react, got {$ui}."),
    };
}

function companiesOwner(string $timezone = 'UTC'): User
{
    return User::factory()->withWorkspace()->create([
        'name' => 'Avery Owner',
        'email' => 'avery.owner@example.com',
        'timezone' => $timezone,
    ]);
}

function companiesMember(User $owner, WorkspaceRole $role, string $name, string $email): User
{
    $member = User::factory()->create([
        'name' => $name,
        'email' => $email,
        'current_workspace_id' => $owner->currentWorkspace->getKey(),
    ]);
    $owner->currentWorkspace->users()->attach($member, ['role' => $role->value]);

    return $member;
}

/**
 * @param  array<int, string>  $names
 * @return array<string, Company>
 */
function seedCompanies(User $owner, array $names): array
{
    $companies = [];

    foreach ($names as $name) {
        $companies[$name] = Company::factory()->recycle([$owner, $owner->currentWorkspace])->create(['name' => $name]);
    }

    return $companies;
}

/**
 * @param  array<int, string>  $options
 */
function companyAttribute(User $owner, string $code, string $name, string $type, array $options = []): CustomAttribute
{
    resolve(CreateCustomAttribute::class)->execute($owner, [
        'entity_type' => 'company',
        'name' => $name,
        'code' => $code,
        'type' => $type,
        ...($options === [] ? [] : ['options' => array_map(static fn (string $option): array => ['name' => $option], $options)]),
    ]);

    return WorkspaceCustomAttribute::byCode($owner->currentWorkspace->getKey(), 'company', $code);
}

function companyAttributeOption(CustomAttribute $attribute, string $name): string
{
    return (string) $attribute->options()->withoutGlobalScopes()->where('name', $name)->sole()->getKey();
}

function setCompanyAttribute(User $owner, Company $company, CustomAttribute $attribute, mixed $value): void
{
    resolve(CurrentWorkspace::class)->within($owner->currentWorkspace, fn (): mixed => $company->saveCustomAttributeValue($attribute, $value));
}

function companyTask(User $owner, Company $company, string $title, ?CarbonImmutable $due = null, bool $done = false): Task
{
    $task = Task::factory()->recycle([$owner, $owner->currentWorkspace])->create(['title' => $title, 'creator_id' => $owner->getKey()]);
    $company->tasks()->attach($task);
    $workspaceId = $owner->currentWorkspace->getKey();

    resolve(CurrentWorkspace::class)->within($owner->currentWorkspace, function () use ($task, $due, $done, $workspaceId): void {
        if ($due instanceof CarbonImmutable) {
            $task->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($workspaceId, 'task', TaskField::DUE_DATE->value), $due);
        }

        if ($done) {
            $status = WorkspaceCustomAttribute::byCode($workspaceId, 'task', TaskField::STATUS->value);
            $task->saveCustomAttributeValue($status, $status->optionsInCategory(OptionCategory::Completed)->firstOrFail()->getKey());
        }
    });

    return $task;
}

function companyNote(User $owner, Company $company, string $title): Note
{
    $note = Note::factory()->recycle([$owner, $owner->currentWorkspace])->create(['title' => $title, 'creator_id' => $owner->getKey()]);
    $company->notes()->attach($note);

    return $note;
}

/**
 * @param  array<string, mixed>  $state
 * @param  array<string, mixed>  $attributes
 */
function rememberCompaniesTable(User $user, array $state, array $attributes = []): TablePreference
{
    return TablePreference::factory()->for($user)->for($user->currentWorkspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(...['columns' => [['type' => 'column', 'name' => 'name', 'isToggled' => true]], ...$state]),
        ...$attributes,
    ]);
}

function openCompaniesList(User $user, string $query = '', int $width = 1440, int $height = 900): AwaitableWebpage
{
    test()->withVite();

    if (companiesUiIsReact()) {
        config()->set('relaticle.features.react_pages', [$user->currentWorkspace->getKey()]);
    }

    return visitAs($user, "/app/{$user->currentWorkspace->slug}/companies{$query}", $width, $height)
        ->assertVisible('internal:role=button[name="Add filter"s][include-hidden=true]')
        ->assertScript("document.querySelector('script[data-page], [data-page]:not([data-page-heading])') !== null", companiesUiIsReact());
}

function openCompanyRecord(User $user, Company $company, string $query = '', int $width = 1440, int $height = 900): AwaitableWebpage
{
    test()->withVite();

    if (companiesUiIsReact()) {
        config()->set('relaticle.features.react_pages', [$user->currentWorkspace->getKey()]);
    }

    return visitAs($user, "/app/{$user->currentWorkspace->slug}/companies/{$company->getKey()}{$query}", $width, $height)
        ->assertVisible('internal:role=heading[name='.json_encode($company->name).'s] >> nth=0')
        ->assertScript("document.querySelector('script[data-page], [data-page]:not([data-page-heading])') !== null", companiesUiIsReact());
}

/**
 * @param  array<string, mixed>  $filters
 */
function companiesFilterQuery(array $filters): string
{
    return '?'.http_build_query(['filters' => $filters]);
}

/**
 * @param  array<int, array<string, mixed>>  $rules
 * @return array<string, mixed>
 */
function companiesRules(array $rules): array
{
    return ['conditions' => ['match' => 'all', 'rules' => $rules]];
}

function byRole(string $role, string $name): string
{
    return Selector::getByRoleSelector($role, ['name' => $name, 'exact' => true]);
}

function inRole(string $role, string $name, string $inner): string
{
    return byRole($role, $name).' >> '.$inner;
}

function viewActions(string $view): string
{
    return byRole(companiesUiIsReact() ? 'menuitem' : 'button', "Actions for {$view}");
}

function companyListRow(string $name, string $inner = ''): string
{
    return 'internal:role=row >> internal:has-text='.json_encode($name).'i'.($inner === '' ? '' : " >> {$inner}");
}

function byPlaceholder(string $placeholder): string
{
    return Selector::getByPlaceholderSelector($placeholder, true);
}

/**
 * @param  array<int, string>  $candidates
 */
function companiesShownIn(array $candidates, bool $inOrder = false): string
{
    $names = json_encode($candidates);
    $order = $inOrder ? '' : '.sort()';

    return "(() => [...document.querySelectorAll('table tbody tr')].filter((row) => row.checkVisibility()).map((row) => {$names}.find((name) => row.innerText.includes(name))).filter(Boolean){$order})()";
}

function visibleNamesOf(string $role, ?string $within = null): string
{
    $scope = $within === null ? 'document' : "[...document.querySelectorAll('[role]')].find((element) => element.checkVisibility() && element.querySelector('[role=\"{$role}\"]') && element.getAttribute('aria-label') === ".json_encode($within).')';

    return "(() => [...({$scope})?.querySelectorAll('[role=\"{$role}\"]') ?? []].filter((element) => element.checkVisibility()).map((element) => (element.getAttribute('aria-label') ?? element.innerText).trim().replace(/\\s+/g, ' ')))()";
}

function visibleMenus(): string
{
    return '(() => [...document.querySelectorAll("[role=menu]")].filter((menu) => menu.checkVisibility()).map((menu) => [...menu.querySelectorAll("[role=menuitem]")].filter((item) => item.closest("[role=menu]") === menu && item.checkVisibility()).map((item) => item.innerText.trim().replace(/\s+/g, " ")).filter((text) => text !== "")))()';
}

/**
 * @param  array<string, mixed>  $state
 */
function companiesView(User $owner, string $name, array $state = []): SavedView
{
    return SavedView::factory()->for($owner)->for($owner->currentWorkspace)->create([
        'name' => $name,
        'state' => new TableStateData(...$state),
    ]);
}

function buttonsIn(string $group): string
{
    return '(() => [...[...document.querySelectorAll("[role=group]")].find((element) => element.getAttribute("aria-label") === '.json_encode($group).')?.querySelectorAll("button") ?? []].filter((button) => button.checkVisibility()).map((button) => (button.getAttribute("aria-label") ?? button.innerText).trim().replace(/\s+/g, " ")))()';
}

function addCompaniesChip(AwaitableWebpage $page, string $field, string $condition): AwaitableWebpage
{
    return $page->click(byRole('button', 'Add filter'))
        ->click(inRole('listbox', 'Add filter', byRole('option', $field)))
        ->click(inRole('listbox', "Conditions for {$field}", byRole('option', $condition)));
}

function removeCompaniesChip(AwaitableWebpage $page, string $chip): AwaitableWebpage
{
    return $page->click(byRole('button', "More options for {$chip}"))
        ->click(inRole('menu', "Options for {$chip}", byRole('menuitem', 'Remove filter')));
}

function buttonText(string $name): string
{
    return '(() => [...document.querySelectorAll("button")].find((button) => button.checkVisibility() && (button.getAttribute("aria-label") ?? button.innerText.trim()) === '.json_encode($name).')?.innerText.trim().replace(/\s+/g, " "))()';
}

function queryValue(string $key): string
{
    return '(() => new URLSearchParams(location.search).get('.json_encode($key).'))()';
}

function termValues(string $term): string
{
    return '(() => { const shown = [...document.querySelectorAll("dt, dd, [role=term], [role=definition]")].filter((element) => element.checkVisibility()); const values = []; shown.forEach((element, index) => { if (element.matches("dt, [role=term]") && element.innerText.trim() === '.json_encode($term).') { const value = shown.slice(index + 1).find((next) => next.matches("dd, [role=definition]")); values.push((value?.innerText ?? "").trim().replace(/\s+/g, " ")); } }); return values; })()';
}

function termsBetween(string $fromHeading, string $toHeading): string
{
    return '(() => { const shown = [...document.querySelectorAll("h1, h2, h3, h4, [role=heading], dt, [role=term]")].filter((element) => element.checkVisibility()); const from = shown.findIndex((element) => element.matches("h1, h2, h3, h4, [role=heading]") && element.innerText.trim() === '.json_encode($fromHeading).'); const to = shown.findIndex((element, index) => index > from && element.matches("h1, h2, h3, h4, [role=heading]") && element.innerText.trim() === '.json_encode($toHeading).'); return from < 0 || to < 0 ? null : shown.slice(from + 1, to).filter((element) => element.matches("dt, [role=term]")).map((element) => element.innerText.trim()); })()';
}

function itemsUnder(string $heading): string
{
    return '(() => { const shown = [...document.querySelectorAll("h1, h2, h3, h4, [role=heading], li, [role=listitem]")].filter((element) => element.checkVisibility()); const from = shown.findIndex((element) => element.matches("h1, h2, h3, h4, [role=heading]") && element.innerText.trim().replace(/\s+/g, " ") === '.json_encode($heading).'); if (from < 0) { return null; } const to = shown.findIndex((element, index) => index > from && element.matches("h1, h2, h3, h4, [role=heading]")); return shown.slice(from + 1, to < 0 ? undefined : to).filter((element) => element.matches("li, [role=listitem]")).map((element) => element.innerText.trim().replace(/\s+/g, " ")); })()';
}

function tabPanel(string $tab, string $inner): string
{
    return 'internal:role=tabpanel[name=/^'.preg_quote($tab, '/').'( \d+)?$/] >> '.$inner;
}

function struckThrough(string $text): string
{
    return '(() => [...document.querySelectorAll("body *")].filter((element) => element.checkVisibility() && element.children.length === 0 && (element.innerText ?? "").trim() === '.json_encode($text).').some((element) => element.closest("del, s") !== null || getComputedStyle(element).textDecorationLine.includes("line-through")))()';
}

function emptyValue(): string
{
    return "\u{2014}";
}

function visibleTabs(): string
{
    return '(() => [...document.querySelectorAll("[role=tab]")].filter((tab) => tab.checkVisibility()).map((tab) => tab.innerText.trim().replace(/\s+/g, " ")))()';
}

function focusedName(): string
{
    return "(() => { const element = document.activeElement; return (element?.getAttribute('aria-label') ?? element?.innerText ?? '').trim(); })()";
}

/**
 * @return array{x: float, y: float, width: float, height: float}
 */
function boxOf(AwaitableWebpage $page, string $selector): array
{
    return $page->page()->locator($selector)->boundingBox();
}

function waitForDatabase(AwaitableWebpage $page, Closure $done): void
{
    for ($attempt = 0; $attempt < 50 && ! $done(); $attempt++) {
        $page->wait(0.1);
    }
}
