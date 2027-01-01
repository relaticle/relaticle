<?php

declare(strict_types=1);

use App\Data\TableStateData;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Actions\OpenTableView;
use App\Domain\Records\Actions\SaveRecordTable;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\Task;
use App\Models\User;
use App\Services\FilterBar\FilterRules;
use App\Web\Records\Controllers\RecordTableController;
use Illuminate\Support\Facades\DB;

mutates(
    RecordTableController::class,
    OpenRecordTable::class,
    OpenTableView::class,
    SaveRecordTable::class,
    RecordTable::class,
    FilterRules::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    openOpportunitiesOnTheList($this->user, $this->workspace);
});

function storedCompanyTable(CrmEntity $entity = CrmEntity::Company): TablePreference
{
    return TablePreference::query()->withoutGlobalScopes()->where('entity', $entity)->sole();
}

function filterBarLegacyCase(string $case, User $user): array
{
    $rule = fn (string $field, string $condition, array $value): array => ['field' => $field, 'condition' => $condition, 'value' => $value];

    switch ($case) {
        case 'creation source':
            filterBarScenario('sources', $user);

            return ['companies', CrmEntity::Company, ['creation_source' => ['values' => ['api']]], [$rule('creation_source', 'is_any_of', ['api'])], ['Called']];
        case 'assigned to me':
            filterBarRecord($user, Task::class, 'Mine')->assignees()->attach($user);
            filterBarRecord($user, Task::class, 'Theirs');

            return ['tasks', CrmEntity::Task, ['assigned_to_me' => ['isActive' => true]], [$rule('assignees', 'is_any_of', ['@me'])], ['Mine']];
        case 'assignees':
            $mate = filterBarMember($user);
            filterBarRecord($user, Task::class, 'Mine')->assignees()->attach($user);
            filterBarRecord($user, Task::class, 'Theirs')->assignees()->attach($mate);

            return ['tasks', CrmEntity::Task, ['assignees' => ['values' => [$mate->getKey()]]], [$rule('assignees', 'is_any_of', [$mate->getKey()])], ['Theirs']];
        case 'single choice':
            filterBarScenario('stages', $user);
            $first = filterBarOptionId($user, 'opportunity', 'stage', 0);

            return ['opportunities', CrmEntity::Opportunity, ['custom_attributes' => ['stage' => ['values' => [$first]]]], [$rule('custom_attributes.stage', 'is_any_of', [$first])], ['First']];
        case 'flat custom attribute key':
            filterBarScenario('stages', $user);
            $first = filterBarOptionId($user, 'opportunity', 'stage', 0);

            return ['opportunities', CrmEntity::Opportunity, ['custom_attributes.stage' => ['values' => [$first]]], [$rule('custom_attributes.stage', 'is_any_of', [$first])], ['First']];
        case 'multi choice':
            filterBarScenario('tags', $user);
            $blue = filterBarOptionId($user, 'company', 'palette', 1);

            return ['companies', CrmEntity::Company, ['custom_attributes' => ['palette' => ['values' => [$blue]]]], [$rule('custom_attributes.palette', 'has_any_of', [$blue])], ['Blue']];
        case 'tags':
            filterBarField($user, 'company', 'labels', CustomAttributeType::TAGS_INPUT->value);
            filterBarRecord($user, Company::class, 'Vip', values: ['labels' => ['vip']]);
            filterBarRecord($user, Company::class, 'Plain');

            return ['companies', CrmEntity::Company, ['custom_attributes' => ['labels' => ['values' => ['vip']]]], [$rule('custom_attributes.labels', 'has_any_of', ['vip'])], ['Vip']];
        default:
            filterBarField($user, 'opportunity', 'partner', CustomAttributeType::RECORD->value, lookup: 'company');
            $acme = filterBarRecord($user, Company::class, 'Acme');
            filterBarRecord($user, Opportunity::class, 'With Acme', values: ['partner' => [$acme->getKey()]]);
            filterBarRecord($user, Opportunity::class, 'Alone');

            return ['opportunities', CrmEntity::Opportunity, ['custom_attributes' => ['partner' => ['values' => [$acme->getKey()]]]], [$rule('custom_attributes.partner', 'has_any_of', [$acme->getKey()])], ['With Acme']];
    }
}

it('opens each filter of the old popover as the rule it becomes', function (string $case, string $how): void {
    [$records, $entity, $legacy, $rules, $names] = filterBarLegacyCase($case, $this->user);

    $opened = tableOpenedWith($how, $records, $entity, $legacy);

    expect($opened['rules'])->toBe($rules)
        ->and($opened['names'])->toBe($names);
})->with(['creation source', 'assigned to me', 'assignees', 'single choice', 'flat custom attribute key', 'multi choice', 'tags', 'record'])->with(['view', 'url']);

it('drops an old filter that is switched off, empty or unknown', function (): void {
    $legacy = [
        'assigned_to_me' => ['isActive' => false],
        'assignees' => ['values' => []],
        'creation_source' => ['values' => 'api'],
        'something_gone' => ['values' => ['x']],
        'custom_attributes' => ['gone' => ['values' => ['x']]],
        'company' => ['values' => ['x']],
    ];

    expect(tableOpenedWith('view', 'tasks', CrmEntity::Task, $legacy)['rules'])->toBe([])
        ->and(storedCompanyTable(CrmEntity::Task)->state->filters)->toEqual(['conditions' => ['match' => 'all', 'rules' => []], 'trashed' => ['value' => null]]);
});

it('reaches one stored state however the keys of a rule are ordered', function (): void {
    setTableRules('companies', [['field' => 'name', 'condition' => 'contains', 'value' => 'glo']], 'only')->assertRedirect();
    $ordered = json_encode(storedCompanyTable()->state->filters);

    setTableRules('companies', [['value' => 'glo', 'condition' => 'contains', 'field' => 'name']], 'only')->assertRedirect();

    expect(json_encode(storedCompanyTable()->state->filters))->toBe($ordered);
});

it('stores only the fields of a rule and the value its condition takes', function (): void {
    setTableRules('companies', [
        ['field' => 'name', 'condition' => 'is_empty', 'value' => 'ignored', 'extra' => 1],
        ['field' => 'created_at', 'condition' => 'this', 'value' => ['unit' => 'weeks', 'amount' => 3, 'extra' => 1], 'id' => 'x'],
    ])->assertRedirect();

    expect(storedCompanyTable()->state->filters['conditions']['rules'])->toEqual([
        ['field' => 'name', 'condition' => 'is_empty'],
        ['field' => 'created_at', 'condition' => 'this', 'value' => ['unit' => 'weeks']],
    ]);
});

it('stores only the valid rules a member sends and clears every rule on request', function (): void {
    $good = ['field' => 'name', 'condition' => 'contains', 'value' => 'glo'];
    filterBarScenario('companies', $this->user);

    expect(filteredNames('companies', [['field' => 'nope', 'condition' => 'is_empty'], $good], 'only'))->toBe([])
        ->and(storedCompanyTable()->state->filters['conditions']['rules'])->toEqual([$good]);

    expect(filteredNames('companies', []))->toBe(['Acme Robotics', 'Globex', 'Initech'])
        ->and(storedCompanyTable()->state->filters)->toEqual(['conditions' => ['match' => 'all', 'rules' => []], 'trashed' => ['value' => null]]);
});

dataset('stored filter shapes', [
    'legacy keys only' => [['creation_source' => ['values' => ['api']]]],
    'the old popover filled with its defaults' => [['assigned_to_me' => ['isActive' => false], 'assignees' => ['values' => []], 'creation_source' => ['values' => ['api']], 'trashed' => ['value' => null], 'custom_attributes' => []]],
    'a stale rule next to a good one' => [filterBarRulesState([['field' => 'creation_source', 'condition' => 'is_any_of', 'value' => ['bogus']], ['field' => 'name', 'condition' => 'contains', 'value' => 'a']])],
    'keys in another order' => [['trashed' => ['value' => null], 'conditions' => ['rules' => [['value' => 'a', 'condition' => 'contains', 'field' => 'name']], 'match' => 'all']]],
]);

it('writes nothing to a view however its filters were stored, when it opens and on the next visits', function (array $filters, string $how): void {
    filterBarScenario('companies', $this->user);
    $stored = new TableStateData(columns: [['type' => 'column', 'name' => 'name', 'isToggled' => true]], filters: $filters);
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company, 'state' => $stored]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    if ($how === 'stored') {
        TablePreference::factory()->for($this->user)->for($this->workspace)->create([
            'entity' => CrmEntity::Company,
            'active_view_id' => $view->getKey(),
            'applied_view_hash' => $stored->withoutWidths()->hash(),
            'state' => new TableStateData(columns: $stored->columns, filters: [...$filters, 'custom_attributes.gone' => ['values' => ['x']]]),
        ]);
    } else {
        $this->get(tableListUrl('companies', ['view' => $view->getKey()]))->assertRedirect();
    }

    expect($this->get(tableListUrl('companies'))->inertiaProps('views.active'))->toBe($view->getKey());
    $this->get(tableListUrl('companies'))->assertOk();

    expect($view->refresh()->updated_at)->toEqual($updatedAt);
})->with('stored filter shapes')->with(['apply', 'stored']);

it('leaves a view alone and shows the stored copy, whether the copy differs from it or only its old filter shape does', function (string $source): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: [['type' => 'column', 'name' => 'name', 'isToggled' => true]], filters: ['creation_source' => ['values' => ['api']]]),
    ]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'active_view_id' => $view->getKey(),
        'applied_view_hash' => $view->state->withoutWidths()->hash(),
        'state' => new TableStateData(columns: $view->state->columns, filters: ['creation_source' => ['values' => [$source]], 'custom_attributes.gone' => ['values' => ['x']]]),
    ]);

    $page = $this->get(tableListUrl('companies'));

    expect($page->inertiaProps('views.active'))->toBe($view->getKey())
        ->and($page->inertiaProps('table.rules.0.value'))->toBe([$source])
        ->and($view->refresh()->updated_at)->toEqual($updatedAt);
})->with([
    'the copy equals the view' => ['api'],
    'the copy differs' => ['import'],
]);

it('leaves a view alone and shows the stored copy when a stored preference predates the conditions filter', function (bool $changed): void {
    filterBarScenario('companies', $this->user);
    $before = new TableStateData(
        columns: [['type' => 'column', 'name' => 'created_at', 'isToggled' => true]],
        sort: 'created_at:desc',
        filters: ['assigned_to_me' => ['isActive' => false], 'creation_source' => ['values' => ['api']], 'trashed' => ['value' => null]],
    );
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company, 'state' => $before]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'active_view_id' => $view->getKey(),
        'applied_view_hash' => $before->withoutWidths()->hash(),
        'state' => $changed ? new TableStateData(columns: $before->columns, sort: 'created_at:asc', filters: $before->filters) : $before,
    ]);

    $page = $this->get(tableListUrl('companies'));
    $this->get(tableListUrl('companies'))->assertOk();

    expect($page->inertiaProps('views.active'))->toBe($view->getKey())
        ->and($page->inertiaProps('table.sort'))->toBe($changed ? 'created_at:asc' : 'created_at:desc')
        ->and($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and(tableListRules('companies'))->toBe([['field' => 'creation_source', 'condition' => 'is_any_of', 'value' => ['api']]]);
})->with([
    'a clean copy' => [false],
    'a changed copy' => [true],
]);

it('keeps a view with a relative period unchanged when a day passes, and moves its records', function (): void {
    $this->travelTo('2026-03-18 12:00:00');
    filterBarRecord($this->user, Company::class, 'Far', ['created_at' => '2026-04-20 10:00:00']);
    filterBarRecord($this->user, Company::class, 'Near', ['created_at' => '2026-04-01 10:00:00']);
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(filters: filterBarRulesState([['field' => 'created_at', 'condition' => 'in_the_next', 'value' => ['amount' => 30, 'unit' => 'days']]])),
    ]);
    $updatedAt = $view->updated_at;
    $this->get(tableListUrl('companies', ['view' => $view->getKey()]))->assertRedirect();
    $before = tableListNames('companies');

    $this->travelTo('2026-03-28 12:00:00');

    expect($before)->toBe(['Near'])
        ->and(tableListNames('companies'))->toBe(['Far', 'Near'])
        ->and($view->refresh()->updated_at)->toEqual($updatedAt);
});

it('stores a rule added to an open view on the view', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company, 'state' => new TableStateData(filters: filterBarRulesState([]))]);
    $this->get(tableListUrl('companies', ['view' => $view->getKey()]))->assertRedirect();

    putTableState('companies', ['rules' => [['field' => 'name', 'condition' => 'contains', 'value' => 'a']]], $view->getKey())->assertRedirect();

    expect($view->refresh()->state->filters['conditions']['rules'][0])->toMatchArray(['field' => 'name', 'condition' => 'contains', 'value' => 'a']);
});

it('resolves the records of a field with one query however many rules name them', function (): void {
    $companies = [filterBarRecord($this->user, Company::class, 'One'), filterBarRecord($this->user, Company::class, 'Two'), filterBarRecord($this->user, Company::class, 'Three')];
    $lookups = function (array $companies): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        setTableRules('people', array_map(fn (Company $company): array => ['field' => 'company', 'condition' => 'is_any_of', 'value' => [$company->getKey()]], $companies))->assertRedirect();
        $count = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with((string) $query['query'], 'select "id" from "companies"'))->count();
        DB::disableQueryLog();

        return $count;
    };

    expect($lookups($companies))->toBe($lookups([$companies[0]]))
        ->and(storedCompanyTable(CrmEntity::People)->state->filters['conditions']['rules'])->toHaveCount(1);

    $lookups($companies);
    expect(storedCompanyTable(CrmEntity::People)->state->filters['conditions']['rules'])->toHaveCount(3);
});

it('reads a deleted state stored on a view as one mode however it is written', function (mixed $written, ?string $mode): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(filters: ['trashed' => ['value' => $written]]),
    ]);

    $this->get(tableListUrl('companies', ['view' => $view->getKey()]))->assertRedirect();

    expect($this->get(tableListUrl('companies'))->inertiaProps('table.deleted'))->toBe($mode);
})->with([
    'true' => [true, 'included'],
    'the string one' => ['1', 'included'],
    'the word true' => ['true', 'included'],
    'false' => [false, 'only'],
    'the string zero' => ['0', 'only'],
    'junk' => ['x', null],
    'an array' => [['x'], null],
]);

it('hides deleted records for a junk deleted state in the url and shows only them for the only state', function (): void {
    filterBarRecord($this->user, Company::class, 'Live');
    filterBarRecord($this->user, Company::class, 'Gone')->delete();
    $names = fn (mixed $value): array => tableListNames('companies', ['filters' => ['trashed' => ['value' => $value]]]);

    expect($names('x'))->toBe(['Live'])
        ->and($names('0'))->toBe(['Gone'])
        ->and($names('true'))->toBe(['Gone', 'Live']);
});

it('keeps a text value that reads like a boolean or null', function (string $word, string $how): void {
    filterBarRecord($this->user, Company::class, "The {$word} company");
    filterBarRecord($this->user, Company::class, 'Other');
    $rules = [['field' => 'name', 'condition' => 'contains', 'value' => $word]];
    $state = new TableStateData(columns: [['type' => 'column', 'name' => 'created_at', 'isToggled' => true]], filters: filterBarRulesState($rules));

    if ($how === 'default') {
        $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company, 'state' => $state]);
        TablePreference::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company, 'view_order' => [$view->getKey()]]);
    }

    if ($how === 'own table') {
        TablePreference::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company, 'state' => $state]);
    }

    $query = $how === 'url' ? ['filters' => filterBarRulesState($rules)] : ($how === 'default' ? [] : ['page' => 1]);

    expect(tableListRules('companies', $query))->toBe($rules)
        ->and(tableListNames('companies', $query))->toBe(["The {$word} company"]);
})->with(['true', 'false', 'null'])->with(['default', 'own table', 'url']);

it('lists live records by default, both with deleted included, and deleted alone with only', function (string $records, string $model): void {
    filterBarDeletedPair($this->user, $model);
    filterBarRecord($this->user, $model, 'Globex');

    expect(filteredNames($records, [], 'included'))->toBe(['Acme', 'Acme', 'Globex'])
        ->and($this->get(tableListUrl($records))->inertiaProps('table.deleted'))->toBe('included')
        ->and(filteredNames($records, [], 'only'))->toBe(['Acme'])
        ->and(filteredNames($records, [], null))->toBe(['Acme', 'Globex']);
})->with('table lists');

it('treats any other deleted mode as the default', function (string $records, string $model, string $mode): void {
    filterBarDeletedPair($this->user, $model);

    expect(filteredNames($records, [], $mode))->toBe(['Acme'])
        ->and($this->get(tableListUrl($records))->inertiaProps('table.deleted'))->toBeNull();
})->with('table lists')->with(['junk', '', '1', 'Included', 'true']);

it('offers the deleted records to every member, a viewer too', function (string $records, string $model): void {
    filterBarDeletedPair($this->user, $model);
    $viewer = savedViewMember(WorkspaceRole::Viewer);

    $this->actingAs($viewer);

    expect(filteredNames($records, [], 'only'))->toBe(['Acme']);
})->with('table lists');
