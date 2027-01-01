<?php

declare(strict_types=1);

use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Enums\MediaCollection;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\FilterTree;
use App\Services\FilterBar\FilterField;
use App\Services\FilterBar\FilterFieldCatalog;
use App\Services\FilterBar\FilterRuleCompiler;
use App\Services\FilterBar\FilterRules;
use App\Support\CurrentWorkspace;
use App\Web\Records\Controllers\RecordFilterOptionController;
use App\Web\Records\Controllers\RecordTableController;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

mutates(
    RecordTableController::class,
    RecordTableRequest::class,
    RecordFilterOptionController::class,
    OpenRecordTable::class,
    RecordTable::class,
    FilterField::class,
    FilterFieldCatalog::class,
    FilterRuleCompiler::class,
    FilterRules::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    openOpportunitiesOnTheList($this->user, $this->workspace);
});

it('shows every record for a date rule that compiles to nothing', function (mixed $condition, mixed $value): void {
    $this->travelTo('2026-03-18 12:00:00');
    $records = filterBarCreatedAtRecords($this->user);

    expect(filteredNames('companies', [['field' => 'created_at', 'condition' => $condition, 'value' => $value]]))->toHaveCount(count($records))
        ->and(tableListRules('companies'))->toBe([]);
})->with([
    'a time of day' => ['is', '2026-03-18T10:00:00Z'],
    'text' => ['before', 'yesterday'],
    'a day that does not exist' => ['after', '2026-02-30'],
    'no value' => ['before', null],
    'a list' => ['is', ['2026-03-18']],
    'no amount' => ['in_the_past', ['unit' => 'days']],
    'a zero amount' => ['in_the_past', ['amount' => 0, 'unit' => 'days']],
    'an amount past the maximum' => ['in_the_next', ['amount' => 3651, 'unit' => 'days']],
    'a fractional amount' => ['in_the_next', ['amount' => 1.5, 'unit' => 'days']],
    'an unknown unit' => ['in_the_past', ['amount' => 3, 'unit' => 'fortnights']],
    'no unit' => ['this', []],
    'a scalar period' => ['in_the_past', '30'],
]);

it('keeps a month end from overflowing when it counts months back', function (): void {
    $this->travelTo('2026-03-31 12:00:00');
    filterBarRecord($this->user, Company::class, 'Feb28', ['created_at' => '2026-02-28 10:00:00']);
    filterBarRecord($this->user, Company::class, 'Feb27', ['created_at' => '2026-02-27 10:00:00']);

    expect(filteredNames('companies', [['field' => 'created_at', 'condition' => 'in_the_past', 'value' => ['amount' => 1, 'unit' => 'months']]]))->toBe(['Feb28']);
});

it('filters a date custom attribute by a day and by a period as the api does', function (): void {
    $this->travelTo('2026-03-18 12:00:00');
    $soon = filterBarRecord($this->user, Opportunity::class, 'Soon', values: ['close_date' => '2026-03-25']);
    $later = filterBarRecord($this->user, Opportunity::class, 'Later', values: ['close_date' => '2026-06-25']);
    filterBarRecord($this->user, Opportunity::class, 'Unset');
    $compile = fn (array $rules): array => (new FilterRuleCompiler)->compile($rules, FilterFieldCatalog::for(CrmEntity::Opportunity, $this->user), $this->user, 'UTC');
    $next = [['field' => 'custom_attributes.close_date', 'condition' => 'in_the_next', 'value' => ['amount' => 14, 'unit' => 'days']]];
    $exact = [['field' => 'custom_attributes.close_date', 'condition' => 'is', 'value' => '2026-06-25']];

    $nextShown = filteredNames('opportunities', $next);
    $exactShown = filteredNames('opportunities', $exact);

    actingWithToken($this->user);

    expect($nextShown)->toBe(['Soon'])
        ->and(filterBarApiIds($this, 'opportunities', $compile($next)))->toBe([$soon->getKey()])
        ->and($exactShown)->toBe(['Later'])
        ->and(filterBarApiIds($this, 'opportunities', $compile($exact)))->toBe([$later->getKey()]);
});

function filterBarLinkedPeople(User $user): array
{
    $acme = filterBarRecord($user, Company::class, 'Acme');
    $globex = filterBarRecord($user, Company::class, 'Globex');

    return [
        $acme,
        $globex,
        filterBarRecord($user, People::class, 'At Acme', ['company_id' => $acme->getKey()]),
        filterBarRecord($user, People::class, 'At Globex', ['company_id' => $globex->getKey()]),
        filterBarRecord($user, People::class, 'Freelance'),
    ];
}

it('filters a relation by record ids as the api does', function (string $condition, array $expected): void {
    [$acme] = $records = filterBarLinkedPeople($this->user);
    $rules = [['field' => 'company', 'condition' => $condition, 'value' => [$acme->getKey()]]];
    $tree = (new FilterRuleCompiler)->compile($rules, FilterFieldCatalog::for(CrmEntity::People, $this->user), $this->user, 'UTC');
    $expectedIds = collect($records)->filter(fn (Model $record): bool => in_array($record->name, $expected, true))->map->getKey()->sort()->values()->all();

    $shown = filteredNames('people', $rules);

    actingWithToken($this->user);

    expect($shown)->toBe(collect($expected)->sort()->values()->all())
        ->and(filterBarApiIds($this, 'people', $tree))->toBe($expectedIds);
})->with([
    'is any of' => ['is_any_of', ['At Acme']],
    'is none of keeps the unlinked' => ['is_none_of', ['At Globex', 'Freelance']],
]);

it('filters assignees by member ids and by me, as the api does', function (): void {
    $colleague = filterBarMember($this->user);
    $mine = filterBarRecord($this->user, Task::class, 'Mine');
    $theirs = filterBarRecord($this->user, Task::class, 'Theirs');
    $nobodys = filterBarRecord($this->user, Task::class, 'Nobodys');
    $mine->assignees()->attach($this->user);
    $theirs->assignees()->attach($colleague);
    $compile = fn (array $rules): array => (new FilterRuleCompiler)->compile($rules, FilterFieldCatalog::for(CrmEntity::Task, $this->user), $this->user, 'UTC');
    $me = [['field' => 'assignees', 'condition' => 'is_any_of', 'value' => ['@me']]];
    $notThem = [['field' => 'assignees', 'condition' => 'is_none_of', 'value' => [$colleague->getKey()]]];

    $meShown = filteredNames('tasks', $me);
    $notThemShown = filteredNames('tasks', $notThem);

    actingWithToken($this->user);

    expect($meShown)->toBe(['Mine'])
        ->and($notThemShown)->toBe(['Mine', 'Nobodys'])
        ->and(filterBarApiIds($this, 'tasks', $compile($me)))->toBe([$mine->getKey()])
        ->and(filterBarApiIds($this, 'tasks', $compile($notThem)))->toBe(collect([$mine, $nobodys])->map->getKey()->sort()->values()->all());
});

it('gives each member their own records for the same me rule', function (): void {
    $colleague = filterBarMember($this->user);
    filterBarRecord($this->user, Company::class, 'By owner');
    filterBarRecord($this->user, Company::class, 'By colleague', ['creator_id' => $colleague->getKey()]);
    $rules = [['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['@me']]];

    $owner = filteredNames('companies', $rules);

    $this->actingAs($colleague);

    expect($owner)->toBe(['By owner'])
        ->and(filteredNames('companies', $rules))->toBe(['By colleague']);
});

it('filters a record custom attribute by record ids as the api does', function (string $condition, array $expected): void {
    filterBarField($this->user, 'opportunity', 'partner', CustomAttributeType::RECORD->value, lookup: 'company');
    $acme = filterBarRecord($this->user, Company::class, 'Acme');
    $globex = filterBarRecord($this->user, Company::class, 'Globex');
    $records = [
        filterBarRecord($this->user, Opportunity::class, 'With Acme', values: ['partner' => [$acme->getKey()]]),
        filterBarRecord($this->user, Opportunity::class, 'With Globex', values: ['partner' => [$globex->getKey()]]),
        filterBarRecord($this->user, Opportunity::class, 'Alone'),
    ];
    $rules = [['field' => 'custom_attributes.partner', 'condition' => $condition, 'value' => [$acme->getKey()]]];
    $tree = (new FilterRuleCompiler)->compile($rules, FilterFieldCatalog::for(CrmEntity::Opportunity, $this->user), $this->user, 'UTC');
    $expectedIds = collect($records)->filter(fn (Model $record): bool => in_array($record->name, $expected, true))->map->getKey()->sort()->values()->all();

    $shown = filteredNames('opportunities', $rules);

    actingWithToken($this->user);

    expect($shown)->toBe(collect($expected)->sort()->values()->all())
        ->and(filterBarApiIds($this, 'opportunities', $tree))->toBe($expectedIds);
})->with([
    'has any of' => ['has_any_of', ['With Acme']],
    'has none of keeps the empty' => ['has_none_of', ['With Globex', 'Alone']],
]);

it('treats a record custom attribute link to a deleted record as no link', function (string $condition, string $values, array $expected): void {
    filterBarField($this->user, 'opportunity', 'partner', CustomAttributeType::RECORD->value, lookup: 'company', settings: ['allow_multiple' => true]);
    $live = filterBarRecord($this->user, Company::class, 'Live');
    $gone = filterBarRecord($this->user, Company::class, 'Gone');
    filterBarRecord($this->user, Opportunity::class, 'Orphaned', values: ['partner' => [$gone->getKey()]]);
    filterBarRecord($this->user, Opportunity::class, 'Mixed', values: ['partner' => [$live->getKey(), $gone->getKey()]]);
    filterBarRecord($this->user, Opportunity::class, 'Alone');
    $gone->delete();
    $ids = ['none' => [], 'live' => [$live->getKey()], 'gone' => [$gone->getKey()], 'gone and live' => [$gone->getKey(), $live->getKey()]][$values];

    expect(filteredNames('opportunities', [['field' => 'custom_attributes.partner', 'condition' => $condition, 'value' => $ids]]))->toBe($expected);
})->with([
    'is empty' => ['is_empty', 'none', ['Alone', 'Orphaned']],
    'is not empty' => ['is_not_empty', 'none', ['Mixed']],
    'has any of a live record' => ['has_any_of', 'live', ['Mixed']],
    'has any of a deleted record' => ['has_any_of', 'gone', []],
    'has none of a deleted record' => ['has_none_of', 'gone', ['Alone', 'Mixed', 'Orphaned']],
    'has none of a deleted and a live record' => ['has_none_of', 'gone and live', ['Alone', 'Orphaned']],
]);

it('shows every record for a link rule whose ids are not usable', function (string $field, mixed $value): void {
    filterBarLinkedPeople($this->user);

    expect(filteredNames('people', [['field' => $field, 'condition' => 'is_any_of', 'value' => $value]]))->toHaveCount(3)
        ->and(tableListRules('people'))->toBe([]);
})->with([
    'a string' => ['company', 'x'],
    'an empty list' => ['company', []],
    'not a record id' => ['company', ['nope']],
    'me on a relation' => ['company', ['@me']],
    'too many ids' => ['company', array_fill(0, 101, '01J8Z4Y6T5Q2M9N3B7K1W0X8VD')],
    'nested lists' => ['company', [['01J8Z4Y6T5Q2M9N3B7K1W0X8VD']]],
]);

it('bounds a relation filter by the workspace the member opened', function (): void {
    $first = filterBarLinkedPeople($this->user);
    $second = Workspace::factory()->create(['personal_workspace' => false, 'user_id' => $this->user->id]);
    $this->user->ownedWorkspaces()->save($second);
    $this->user->switchWorkspace($second);
    resolve(CurrentWorkspace::class)->set($second);
    $this->workspace = $second;
    $user = $this->user->refresh();
    $inSecond = Company::factory()->recycle([$user, $second])->create(['name' => 'Second Co']);
    People::factory()->recycle([$user, $second])->create(['name' => 'At Second', 'company_id' => $inSecond->getKey()]);
    People::factory()->recycle([$user, $second])->create(['name' => 'Lone Second']);

    $none = filteredNames('people', [['field' => 'company', 'condition' => 'is_none_of', 'value' => [$inSecond->getKey()]]]);
    $foreign = tableOpenedWith('set', 'people', CrmEntity::People, ['conditions' => ['rules' => [['field' => 'company', 'condition' => 'is_any_of', 'value' => [$first[0]->getKey()]]]]]);
    $mixed = tableOpenedWith('set', 'people', CrmEntity::People, ['conditions' => ['rules' => [['field' => 'company', 'condition' => 'is_any_of', 'value' => [$first[0]->getKey(), $inSecond->getKey()]]]]]);

    expect($none)->toBe(['Lone Second'])
        ->and($foreign['names'])->toBe(['At Second', 'Lone Second'])
        ->and($foreign['rules'])->toBe([])
        ->and($foreign['content'])->not->toContain($first[0]->name)
        ->and($mixed['rules'][0]['value'])->toBe([$inSecond->getKey()])
        ->and($mixed['names'])->toBe(['At Second']);
});

function filterBarForeignCompany(string $name): Company
{
    $stranger = User::factory()->withWorkspace()->create();

    return Company::withoutEvents(fn (): Company => Company::factory()->create([
        'name' => $name,
        'workspace_id' => $stranger->currentWorkspace->getKey(),
        'account_owner_id' => $stranger->getKey(),
    ]));
}

/**
 * @return list<array<string, mixed>>
 */
function filterBarSearch(string $records, string $field, string $search = ''): array
{
    return test()->getJson(tableBaseUrl($records).'/table/options?'.http_build_query(['field' => $field, 'search' => $search]))->assertOk()->json();
}

it('searches the records of a relation field by name inside the workspace', function (): void {
    filterBarRecord($this->user, Company::class, 'Acme Local');
    filterBarRecord($this->user, Company::class, 'Globex');
    filterBarForeignCompany('Acme Foreign');

    $found = filterBarSearch('people', 'company', 'acme');

    expect(array_column($found, 'label'))->toBe(['Acme Local'])
        ->and(array_keys($found[0]))->toBe(['id', 'label', 'image', 'icon', 'circular'])
        ->and(array_column(filterBarSearch('people', 'company'), 'label'))->toBe(['Acme Local', 'Globex']);
});

it('keeps a lookup inside the workspace of the address and hides the options of a workspace the member is not in', function (string $records, string $field): void {
    filterBarField($this->user, 'opportunity', 'partner', CustomAttributeType::RECORD->value, lookup: 'company');
    $other = Workspace::factory()->create(['personal_workspace' => false]);
    Company::withoutEvents(fn (): Company => Company::factory()->create(['name' => 'Zeta Foreign', 'workspace_id' => $other->getKey()]));

    expect(filterBarSearch($records, $field, 'zeta'))->toBe([]);

    $this->getJson(route("app.{$records}.index", $other).'/table/options?'.http_build_query(['field' => $field, 'search' => 'zeta']))->assertNotFound();
})->with([
    'a relation field' => ['people', 'company'],
    'a record custom attribute' => ['opportunities', 'custom_attributes.partner'],
]);

it('searches members of this workspace and no one else', function (): void {
    $colleague = filterBarMember($this->user);
    $colleague->update(['name' => 'Casey Colleague']);
    User::factory()->withWorkspace()->create(['name' => 'Casey Stranger']);

    expect(filterBarSearch('companies', 'creator', 'casey'))->toBe([[
        'id' => $colleague->getKey(),
        'label' => 'Casey Colleague',
        'image' => $colleague->getFilamentAvatarUrl(),
        'icon' => null,
        'circular' => true,
    ]]);
});

it('leaves the viewer out of a member search because the me entry stands for them', function (): void {
    $colleague = filterBarMember($this->user);
    $colleague->update(['name' => "{$this->user->name} Junior"]);

    expect(array_column(filterBarSearch('companies', 'creator', $this->user->name), 'id'))->toBe([$colleague->getKey()])
        ->and(array_column(filterBarSearch('companies', 'creator'), 'id'))->not->toContain($this->user->getKey());
});

it('marks a company with its logo or the company icon and a person with the person icon', function (): void {
    $logo = filterBarRecord($this->user, Company::class, 'Acme Logo');
    $logo->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
    filterBarRecord($this->user, Company::class, 'Acme Plain');
    filterBarRecord($this->user, People::class, 'Acme Person');
    filterBarField($this->user, 'opportunity', 'contact_pick', CustomAttributeType::RECORD->value, lookup: 'people');

    $companies = collect(filterBarSearch('people', 'company', 'acme'))->keyBy('label');
    $people = filterBarSearch('opportunities', 'custom_attributes.contact_pick', 'acme');

    expect($companies['Acme Logo'])->toMatchArray(['image' => $logo->fresh()->logo, 'icon' => CrmEntity::Company->iconPath(), 'circular' => false])
        ->and($companies['Acme Plain'])->toMatchArray(['image' => null, 'icon' => CrmEntity::Company->iconPath(), 'circular' => false])
        ->and($people[0])->toMatchArray(['label' => 'Acme Person', 'image' => null, 'icon' => CrmEntity::People->iconPath(), 'circular' => true]);
});

/**
 * @return list<string>
 */
function filterBarQueries(callable $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return $queries;
}

it('looks up company logos without a query per company', function (): void {
    foreach (range(1, 6) as $number) {
        filterBarRecord($this->user, Company::class, "Logo {$number}")
            ->addMediaFromString(onePixelPng())->usingFileName("logo-{$number}.png")->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
    }
    $found = [];

    $queries = filterBarQueries(function () use (&$found): void {
        $found = filterBarSearch('people', 'company', 'logo');
    });

    expect($found)->toHaveCount(6)
        ->and(array_filter($queries, fn (string $query): bool => str_contains($query, 'from "media"')))->toHaveCount(1);
});

it('reads only the columns and the logo collection a company option needs', function (): void {
    filterBarRecord($this->user, Company::class, 'Logo Co')
        ->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);

    $queries = collect(filterBarQueries(fn (): array => filterBarSearch('people', 'company', 'logo')));

    expect($queries->first(fn (string $query): bool => str_contains($query, 'from "companies"')))
        ->toContain('select "companies"."id", "companies"."name", "companies"."deleted_at", "companies"."workspace_id" from "companies"')
        ->and($queries->first(fn (string $query): bool => str_contains($query, 'from "media"')))
        ->toContain('"collection_name" = ?');
});

it('reads media in at most one query when searching linked records', function (string $records, string $entity, string $lookup, string $related, int $mediaQueries): void {
    Storage::fake('local');
    filterBarField($this->user, $entity, 'pick', CustomAttributeType::RECORD->value, lookup: $lookup);
    foreach (range(1, 3) as $number) {
        $record = filterBarRecord($this->user, $related, "Logo {$number}");

        if ($record instanceof People) {
            $record->addMedia(UploadedFile::fake()->image('face.jpg', 300, 300))->toMediaCollection(MediaCollection::Avatar->value);
        }
    }
    $found = [];

    $queries = filterBarQueries(function () use (&$found, $records): void {
        $found = filterBarSearch($records, 'custom_attributes.pick', 'logo');
    });

    expect($found)->toHaveCount(3)
        ->and(array_filter($queries, fn (string $query): bool => str_contains($query, '"media"')))->toHaveCount($mediaQueries);
})->with([
    'people on an opportunity' => ['opportunities', 'opportunity', 'people', People::class, 1],
    'opportunities on a person' => ['people', 'people', 'opportunity', Opportunity::class, 0],
]);

it('searches the lookup records of a record custom attribute', function (): void {
    filterBarField($this->user, 'opportunity', 'partner', CustomAttributeType::RECORD->value, lookup: 'company');
    filterBarRecord($this->user, Company::class, 'Acme Local');
    filterBarForeignCompany('Acme Foreign');

    expect(array_column(filterBarSearch('opportunities', 'custom_attributes.partner', 'acme'), 'label'))->toBe(['Acme Local']);
});

it('caps a search at twenty options', function (): void {
    Company::factory()->count(25)->recycle([$this->user, $this->workspace])->create();

    expect(filterBarSearch('people', 'company'))->toHaveCount(20);
});

it('treats a search term as text and not as a pattern', function (string $term, array $expected): void {
    foreach (['A_B', 'AXB', '100%', 'Plain'] as $name) {
        filterBarRecord($this->user, Company::class, $name);
    }

    expect(array_column(filterBarSearch('people', 'company', $term), 'label'))->toBe($expected);
})->with([
    'an underscore' => ['A_B', ['A_B']],
    'a percent sign' => ['%', ['100%']],
    'a backslash' => ['\\', []],
    'a null byte' => ["A\0B", []],
]);

it('returns nothing for a field that holds no records', function (string $field): void {
    filterBarRecord($this->user, Company::class, 'Acme');

    expect(filterBarSearch('people', $field, 'a'))->toBe([]);
})->with([
    'unknown' => ['nope'],
    'text' => ['name'],
    'date' => ['created_at'],
    'choice' => ['creation_source'],
    'a field of another entity' => ['stale_days'],
    'a custom attribute prefix alone' => ['custom_attributes.'],
]);

it('drops a phone value the shared filter would reject', function (string $value): void {
    [$records, $names] = filterBarScenario('phones', $this->user);

    expect(filteredNames($records, [['field' => 'custom_attributes.mobile', 'condition' => 'is', 'value' => $value]]))->toHaveCount(count($names));
})->with(['+abc', '+1 (555)', '+', '++1415', '+1415555019x', '+1234567890123456789']);

it('still narrows by a full phone number', function (): void {
    filterBarScenario('phones', $this->user);

    expect(filteredNames('people', [['field' => 'custom_attributes.mobile', 'condition' => 'is', 'value' => '+1 415 555 0100']]))->toBe(['Cell']);
});

it('never gives a field a raw lang key for a label', function (string $records): void {
    foreach (tableListFields($records) as $field) {
        expect($field['label'])->not->toStartWith('filament/')->not->toBeEmpty();
    }
})->with('table lists');

dataset('unusable rules', [
    'unknown field' => [['field' => 'nope', 'condition' => 'is_empty']],
    'unknown condition' => [['field' => 'name', 'condition' => 'nope', 'value' => 'x']],
    'condition the field does not offer' => [['field' => 'name', 'condition' => 'is_checked']],
    'value of the wrong shape' => [['field' => 'name', 'condition' => 'contains', 'value' => ['x']]],
    'unknown creation source' => [['field' => 'creation_source', 'condition' => 'is_any_of', 'value' => ['bogus']]],
    'one hundred and one values' => [['field' => 'creation_source', 'condition' => 'is_any_of', 'value' => array_map(fn (int $i): string => "v{$i}", range(1, 101))]],
    'empty string in a list' => [['field' => 'creation_source', 'condition' => 'is_any_of', 'value' => ['', 'api']]],
    'three thousand characters' => [['field' => 'name', 'condition' => 'contains', 'value' => str_repeat('a', 3000)]],
]);

it('drops a rule that cannot apply and keeps the others, from a view, the url and a change of the member', function (mixed $unusable, string $how): void {
    filterBarScenario('companies', $this->user);
    $good = ['field' => 'name', 'condition' => 'contains', 'value' => 'glo'];

    $opened = tableOpenedWith($how, 'companies', CrmEntity::Company, filterBarRulesState([$unusable, $good]));

    expect($opened['names'])->toBe(['Globex'])
        ->and($opened['rules'])->toBe([$good]);
})->with('unusable rules')->with(['view', 'url', 'set']);

it('drops a rule that is not a rule from a view and the url and refuses it from a change of the member', function (string $how): void {
    filterBarScenario('companies', $this->user);
    $good = ['field' => 'name', 'condition' => 'contains', 'value' => 'glo'];

    $opened = tableOpenedWith($how, 'companies', CrmEntity::Company, filterBarRulesState(['x', $good]));

    expect($opened['names'])->toBe(['Globex'])
        ->and($opened['rules'])->toBe([$good]);

    $stored = tableListRules('companies');
    setTableRules('companies', ['x'])->assertJsonValidationErrorFor('state.rules.0');
    expect(tableListRules('companies'))->toBe($stored);
})->with(['view', 'url']);

it('drops a text value past the cap on a multi text field and still renders', function (string $how): void {
    filterBarRecord($this->user, People::class, 'Ann', values: ['emails' => ['ann@acme.com']]);
    $long = ['field' => 'custom_attributes.emails', 'condition' => 'contains', 'value' => str_repeat('a', 300)];
    $good = ['field' => 'custom_attributes.emails', 'condition' => 'contains', 'value' => 'acme'];

    $opened = tableOpenedWith($how, 'people', CrmEntity::People, filterBarRulesState([$long, $good]));

    expect($opened['rules'])->toBe([$good])
        ->and($opened['names'])->toBe(['Ann']);
})->with(['view', 'url', 'set']);

it('drops text that holds a nul byte', function (string $how): void {
    filterBarScenario('companies', $this->user);
    $good = ['field' => 'name', 'condition' => 'contains', 'value' => 'glo'];
    $nul = ['field' => 'name', 'condition' => 'contains', 'value' => "a\0b"];

    $opened = tableOpenedWith($how, 'companies', CrmEntity::Company, filterBarRulesState([$nul, $good]));

    expect($opened['names'])->toBe(['Globex'])
        ->and($opened['rules'])->toBe([$good]);
})->with(['url', 'set']);

it('drops a stale option id from a list and the rule when none remain', function (string $how): void {
    filterBarScenario('stages', $this->user);
    $first = filterBarOptionId($this->user, 'opportunity', 'stage', 0);
    $stale = '01J8Z4Y6T5Q2M9N3B7K1W0X8VD';
    $rules = [
        ['field' => 'custom_attributes.stage', 'condition' => 'is_none_of', 'value' => [$stale]],
        ['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => [$stale, $first]],
    ];

    $opened = tableOpenedWith($how, 'opportunities', CrmEntity::Opportunity, filterBarRulesState($rules));

    expect($opened['names'])->toBe(['First'])
        ->and($opened['rules'])->toBe([['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => [$first]]]);
})->with(['view', 'url', 'set']);

it('drops a member who left the workspace and keeps me', function (string $how): void {
    $stranger = User::factory()->create();
    filterBarRecord($this->user, Task::class, 'Mine')->assignees()->attach($this->user);
    filterBarRecord($this->user, Task::class, 'Nobodys');
    $rules = [['field' => 'assignees', 'condition' => 'is_any_of', 'value' => [$stranger->getKey(), '@me']]];

    $opened = tableOpenedWith($how, 'tasks', CrmEntity::Task, filterBarRulesState($rules));

    expect($opened['names'])->toBe(['Mine'])
        ->and($opened['rules'][0]['value'])->toBe(['@me']);
})->with(['view', 'url', 'set']);

it('drops a record of another workspace and never prints its name', function (string $how): void {
    $foreign = filterBarForeignCompany('Hostile Holdings');
    filterBarRecord($this->user, People::class, 'Local Lead');
    $rules = [['field' => 'company', 'condition' => 'is_any_of', 'value' => [$foreign->getKey()]]];

    $opened = tableOpenedWith($how, 'people', CrmEntity::People, filterBarRulesState($rules));

    expect($opened['names'])->toBe(['Local Lead'])
        ->and($opened['rules'])->toBe([])
        ->and($opened['content'])->not->toContain('Hostile Holdings');
})->with(['view', 'url', 'set']);

it('keeps the same rule on a free text tags field without looking its values up', function (): void {
    filterBarField($this->user, 'company', 'labels', CustomAttributeType::TAGS_INPUT->value);
    filterBarRecord($this->user, Company::class, 'Vip', values: ['labels' => ['vip']]);
    filterBarRecord($this->user, Company::class, 'Plain');
    $rules = [['field' => 'custom_attributes.labels', 'condition' => 'has_any_of', 'value' => ['vip']]];

    expect(filteredNames('companies', $rules))->toBe(['Vip'])
        ->and(tableListRules('companies'))->toBe($rules);
});

it('reads the distinct stored tags once when the company list renders', function (): void {
    filterBarField($this->user, 'company', 'labels', CustomAttributeType::TAGS_INPUT->value);
    filterBarRecord($this->user, Company::class, 'Vip', values: ['labels' => ['vip']]);

    $queries = filterBarQueries(fn () => $this->get(tableListUrl('companies'))->assertOk());

    expect(array_filter($queries, fn (string $query): bool => str_contains($query, 'select distinct on (lower(btrim(element)))')))->toHaveCount(1);
});

it('searches member options without reading the stored tags of any attribute', function (): void {
    filterBarField($this->user, 'company', 'labels', CustomAttributeType::TAGS_INPUT->value);
    filterBarRecord($this->user, Company::class, 'Vip', values: ['labels' => ['vip']]);

    $queries = filterBarQueries(fn (): array => filterBarSearch('companies', 'accountOwner', 'a'));

    expect(array_filter($queries, fn (string $query): bool => str_contains($query, 'select distinct on (lower(btrim(element)))')))->toHaveCount(0);
});

it('keeps the first twenty conditions and drops the rest', function (): void {
    filterBarScenario('companies', $this->user);
    $rule = ['field' => 'name', 'condition' => 'contains', 'value' => 'o'];

    $fromUrl = tableOpenedWith('url', 'companies', CrmEntity::Company, filterBarRulesState(array_fill(0, 500, $rule)));

    expect($fromUrl['rules'])->toHaveCount(FilterTree::MAX_CONDITIONS)
        ->and($fromUrl['names'])->toBe(['Acme Robotics', 'Globex'])
        ->and(filteredNames('companies', array_fill(0, FilterRules::MAX_EXAMINED_RULES, $rule)))->toBe(['Acme Robotics', 'Globex'])
        ->and(tableListRules('companies'))->toHaveCount(FilterTree::MAX_CONDITIONS);

    setTableRules('companies', array_fill(0, FilterRules::MAX_EXAMINED_RULES + 1, $rule))->assertJsonValidationErrorFor('state.rules');
});

it('counts a relative period as two conditions', function (): void {
    $rules = array_map(
        fn (int $amount): array => ['field' => 'created_at', 'condition' => 'in_the_past', 'value' => ['amount' => $amount, 'unit' => 'days']],
        range(1, 11),
    );
    filterBarRecord($this->user, Company::class, 'Today');

    expect(filteredNames('companies', $rules))->toBe(['Today'])
        ->and(array_column(array_column(tableListRules('companies'), 'value'), 'amount'))->toBe(range(1, 10));
});

it('renders a list for a hostile query string', function (string $query): void {
    $this->get(route('app.companies.index', $this->workspace).'?'.$query)->assertSuccessful();
})->with([
    'conditions a string' => 'filters[conditions]=x',
    'rules a string' => 'filters[conditions][rules]=x',
    'a rule a string' => 'filters[conditions][rules][0]=x',
    'a value as a deep array' => 'filters[conditions][rules][0][field]=name&filters[conditions][rules][0][condition]=contains&filters[conditions][rules][0][value][a][b][c]=x',
]);

it('refuses a change whose rules or deleted mode have the wrong type and keeps the stored state', function (string $records, string $model, array $state, string $error): void {
    $rule = ['field' => 'creation_source', 'condition' => 'is_any_of', 'value' => ['api']];
    setTableRules($records, [$rule], 'included')->assertRedirect();

    putTableState($records, $state)->assertJsonValidationErrorFor($error);

    expect(tableListRules($records))->toBe([$rule])
        ->and($this->get(tableListUrl($records))->inertiaProps('table.deleted'))->toBe('included');
})->with('table lists')->with([
    'rules a string' => [['rules' => 'x'], 'state.rules'],
    'rules missing' => [['rules' => null], 'state.rules'],
    'a rule a string' => [['rules' => ['x']], 'state.rules.0'],
    'deleted mode an array' => [['deleted' => ['x']], 'state.deleted'],
]);
