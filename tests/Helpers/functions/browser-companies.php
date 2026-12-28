<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Support\Selector;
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
        config()->set('relaticle.features.react_companies', [$user->currentWorkspace->getKey()]);
    }

    return visitAs($user, "/app/{$user->currentWorkspace->slug}/companies{$query}", $width, $height)
        ->assertVisible(byRole('button', 'Add filter'))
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

function companyRow(string $name, string $inner = ''): string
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
    $scope = $within === null ? 'document' : "[...document.querySelectorAll('[role]')].find((element) => element.checkVisibility() && element.getAttribute('aria-label') === ".json_encode($within).')';

    return "(() => [...({$scope})?.querySelectorAll('[role=\"{$role}\"]') ?? []].filter((element) => element.checkVisibility()).map((element) => (element.getAttribute('aria-label') ?? element.innerText).trim().replace(/\\s+/g, ' ')))()";
}

function visibleMenus(): string
{
    return '(() => [...document.querySelectorAll("[role=menu]")].filter((menu) => menu.checkVisibility()).map((menu) => [...menu.querySelectorAll("[role=menuitem]")].filter((item) => item.closest("[role=menu]") === menu && item.checkVisibility()).map((item) => item.innerText.trim().replace(/\s+/g, " "))))()';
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
