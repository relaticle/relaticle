<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Data\TableStateData;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Actions\SaveRecordTable;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\SavedView;
use App\Models\User;
use App\Services\FilterBar\FilterRuleDisplay;
use App\Services\FilterBar\FilterRules;
use App\Services\FilterBar\SortList;
use App\Support\IconPath;
use App\Web\Records\Controllers\RecordTableController;
use App\Web\Records\Presenters\RecordTableProps;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Once;
use Relaticle\CustomAttributes\Data\CustomAttributeOptionSettingsData;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(
    RecordTableController::class,
    OpenRecordTable::class,
    SaveRecordTable::class,
    RecordTable::class,
    RecordTableProps::class,
    RecordTableQuery::class,
    FilterRuleDisplay::class,
    FilterRules::class,
    SortList::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    openOpportunitiesOnTheList($this->user, $this->workspace);
});

/**
 * @param  list<array<string, mixed>>  $rules
 * @return list<array<string, mixed>>
 */
function describedRules(string $records, array $rules): array
{
    setTableRules($records, $rules)->assertRedirect();

    return test()->get(tableListUrl($records))->inertiaProps('table.rules');
}

/**
 * @return array<string, array<string, mixed>>
 */
function tableColumns(string $records): array
{
    return collect(test()->get(tableListUrl($records))->inertiaProps('table.columns'))->keyBy('name')->all();
}

it('reads a view that includes deleted records as unchanged and stores the mode on it when it switches', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(filters: ['trashed' => ['value' => 1]]),
    ]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    $this->get(tableListUrl('companies', ['view' => $view->getKey()]))->assertRedirect();
    expect($this->get(tableListUrl('companies'))->inertiaProps('table.deleted'))->toBe('included')
        ->and($view->refresh()->updated_at)->toEqual($updatedAt);

    putTableState('companies', ['deleted' => 'only'], $view->getKey())->assertRedirect();
    expect($view->refresh()->state->filters['trashed']['value'])->toBe(0);

    putTableState('companies', ['deleted' => 'included'], $view->getKey())->assertRedirect();
    expect($view->refresh()->state->filters['trashed']['value'])->toBe(1);
});

it('lists neither the live nor the deleted record when a negated title rule matches both', function (string $records, string $model): void {
    [$live] = filterBarDeletedPair($this->user, $model);
    filterBarRecord($this->user, $model, 'Globex');
    $field = CrmEntity::tryFromModel($live)->titleColumn();

    expect(filteredNames($records, [['field' => $field, 'condition' => 'does_not_contain', 'value' => 'Acme']], 'included'))->toBe(['Globex']);
})->with('table lists');

it('applies a positive rule to the deleted records and to the live and deleted records', function (string $records, string $model): void {
    [$live] = filterBarDeletedPair($this->user, $model);
    tap(filterBarRecord($this->user, $model, 'Globex'))->delete();
    $rules = [['field' => CrmEntity::tryFromModel($live)->titleColumn(), 'condition' => 'contains', 'value' => 'Acme']];

    expect(filteredNames($records, $rules, 'only'))->toBe(['Acme'])
        ->and(filteredNames($records, $rules, 'included'))->toBe(['Acme', 'Acme']);
})->with('table lists');

it('applies a negated rule to the deleted records, to the live and deleted records and to the live ones', function (string $records, string $model): void {
    [$live] = filterBarDeletedPair($this->user, $model);
    filterBarRecord($this->user, $model, 'Globex');
    tap(filterBarRecord($this->user, $model, 'Globex Gone'))->delete();
    $rules = [['field' => CrmEntity::tryFromModel($live)->titleColumn(), 'condition' => 'does_not_contain', 'value' => 'Acme']];

    expect(filteredNames($records, $rules, 'only'))->toBe(['Globex Gone'])
        ->and(filteredNames($records, $rules, 'included'))->toBe(['Globex', 'Globex Gone'])
        ->and(filteredNames($records, $rules))->toBe(['Globex']);
})->with('table lists');

it('keeps a deleted record that is not checked and drops one that is, when deleted records are included', function (): void {
    filterBarScenario('icp', $this->user);
    collect([
        filterBarRecord($this->user, Company::class, 'Marked gone', values: ['icp' => true]),
        filterBarRecord($this->user, Company::class, 'Unmarked gone', values: ['icp' => false]),
        filterBarRecord($this->user, Company::class, 'Never gone'),
    ])->each->delete();

    expect(filteredNames('companies', [['field' => 'custom_attributes.icp', 'condition' => 'is_not_checked']], 'included'))->toBe(['Never', 'Never gone', 'Unmarked', 'Unmarked gone']);
});

it('keeps a deleted record whose number differs and drops one that equals it, when deleted records are included', function (): void {
    collect([
        filterBarRecord($this->user, Opportunity::class, 'Equal gone', values: ['amount' => 1000]),
        filterBarRecord($this->user, Opportunity::class, 'Other gone', values: ['amount' => 100]),
        filterBarRecord($this->user, Opportunity::class, 'Blank gone'),
    ])->each->delete();
    filterBarRecord($this->user, Opportunity::class, 'Equal live', values: ['amount' => 1000]);
    filterBarRecord($this->user, Opportunity::class, 'Other live', values: ['amount' => 5000]);

    expect(filteredNames('opportunities', [['field' => 'custom_attributes.amount', 'condition' => 'is_not', 'value' => 1000]], 'included'))->toBe(['Blank gone', 'Other gone', 'Other live']);
});

it('hands the filter bar every field with its conditions', function (): void {
    $fields = tableListFields('companies');

    expect($fields['name'])->toMatchArray(['label' => 'Company', 'kind' => 'text'])
        ->and(array_column($fields['name']['conditions'], 'value'))->toBe(['contains', 'does_not_contain', 'starts_with', 'ends_with', 'is', 'is_not', 'is_empty', 'is_not_empty'])
        ->and($fields['name']['conditions'][0])->toBe(['value' => 'contains', 'label' => 'contains', 'takesValue' => true, 'shape' => 'text'])
        ->and($fields['name']['icon'])->not->toBeEmpty();
});

it('hands the filter bar the options of a choice field and offers the viewer as the only member option', function (): void {
    filterBarField($this->user, 'opportunity', 'stage_pick', 'select', ['Won', 'Lost']);

    $fields = tableListFields('opportunities');

    expect(array_column($fields['custom_attributes.stage_pick']['options'], 'label'))->toBe(['Won', 'Lost'])
        ->and(array_column($fields['custom_attributes.stage_pick']['options'], 'color'))->toBe([null, null])
        ->and($fields['creator']['options'])->toBe([[
            'id' => '@me',
            'label' => "{$this->user->name} (me)",
            'image' => $this->user->getFilamentAvatarUrl(),
            'icon' => null,
            'circular' => true,
            'color' => null,
        ]])
        ->and($fields['company']['options'])->toBe([]);
});

it('hands the filter bar the known tags of a tags field as the text a rule stores', function (): void {
    filterBarField($this->user, 'company', 'labels', CustomAttributeType::TAGS_INPUT->value);
    filterBarRecord($this->user, Company::class, 'Vip', values: ['labels' => ['vip', 'lead']]);

    $options = tableListFields('companies')['custom_attributes.labels']['options'];

    expect(array_column($options, 'id'))->toEqualCanonicalizing(['vip', 'lead'])
        ->and(array_column($options, 'label'))->toEqualCanonicalizing(['vip', 'lead']);
});

it('hands the filter bar option colours only when the field shows them', function (): void {
    filterBarField($this->user, 'opportunity', 'stage_pick', 'select', ['Won', 'Lost']);
    $field = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage_pick');
    $field->options->each(fn ($option) => $option->update(['settings' => new CustomAttributeOptionSettingsData(color: '#ff0000')]));
    $colors = fn (): array => array_column(tableListFields('opportunities')['custom_attributes.stage_pick']['options'], 'color');

    expect($colors())->toBe([null, null]);

    $field->update(['settings' => new CustomAttributeSettingsData(enable_option_colors: true)]);
    Once::flush();

    expect($colors())->toBe(['#ff0000', '#ff0000']);
});

it('resolves a named colour of a native option to the colour the theme draws', function (): void {
    $colors = array_column(tableListFields('companies')['creation_source']['options'], 'color', 'id');

    expect($colors['web'])->toBe(FilamentColor::getColors()['info'][500])
        ->and($colors['api'])->toBe(Color::Purple[500])
        ->and($colors['chat'])->toBe(Color::Indigo[500])
        ->and(array_filter($colors, is_null(...)))->toBe([]);
});

it('offers every tag once whatever its case, including one whose option is gone, and narrows by it', function (): void {
    filterBarField($this->user, 'company', 'labels', CustomAttributeType::TAGS_INPUT->value);
    filterBarRecord($this->user, Company::class, 'Vip', values: ['labels' => ['VIP', 'old']]);
    filterBarRecord($this->user, Company::class, 'Vip lower', values: ['labels' => ['vip']]);
    filterBarRecord($this->user, Company::class, 'Plain');
    WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'company', 'labels')->options()->where('name', 'old')->delete();

    expect(array_column(tableListFields('companies')['custom_attributes.labels']['options'], 'id'))->toEqualCanonicalizing(['VIP', 'old'])
        ->and(filteredNames('companies', [['field' => 'custom_attributes.labels', 'condition' => 'has_any_of', 'value' => ['old']]]))->toBe(['Vip']);
});

it('offers no tag that only a deleted record holds', function (): void {
    filterBarField($this->user, 'company', 'labels', CustomAttributeType::TAGS_INPUT->value);
    filterBarRecord($this->user, Company::class, 'Live', values: ['labels' => ['kept', 'shared']]);
    filterBarRecord($this->user, Company::class, 'Gone', values: ['labels' => ['dropped', 'shared']])->delete();
    WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'company', 'labels')->options()->delete();

    expect(array_column(tableListFields('companies')['custom_attributes.labels']['options'], 'id'))->toEqualCanonicalizing(['kept', 'shared']);
});

it('narrows the list by a tag whatever the case it was stored in', function (): void {
    filterBarField($this->user, 'company', 'labels', CustomAttributeType::TAGS_INPUT->value);
    filterBarRecord($this->user, Company::class, 'Upper', values: ['labels' => ['VIP']]);
    filterBarRecord($this->user, Company::class, 'Lower', values: ['labels' => ['vip']]);
    filterBarRecord($this->user, Company::class, 'Other', values: ['labels' => ['lead']]);

    expect(filteredNames('companies', [['field' => 'custom_attributes.labels', 'condition' => 'has_any_of', 'value' => ['VIP']]]))->toBe(['Lower', 'Upper'])
        ->and(filteredNames('companies', [['field' => 'custom_attributes.labels', 'condition' => 'has_none_of', 'value' => ['vip']]]))->toBe(['Other']);
});

it('hands the filter bar a label for every stored id, naming a deleted record', function (): void {
    $companies = collect(['Aa', 'Bb', 'Cc'])->map(fn (string $name): Model => filterBarRecord($this->user, Company::class, $name));
    $companies->last()->delete();

    $shown = describedRules('opportunities', [
        ['field' => 'company', 'condition' => 'is_any_of', 'value' => $companies->map->getKey()->all()],
        ['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['@me', (string) $this->user->getKey()]],
        ['field' => 'name', 'condition' => 'contains', 'value' => 'x'],
    ]);

    expect(array_column($shown[0]['labels'], 'label'))->toBe(['Aa', 'Bb', 'Cc (deleted)'])
        ->and(array_column($shown[0]['labels'], 'id'))->toBe($companies->map(fn (Model $company): string => (string) $company->getKey())->all())
        ->and(array_column($shown[1]['labels'], 'label'))->toBe(["{$this->user->name} (me)"])
        ->and($shown[1]['display'])->toBe("{$this->user->name} (me)")
        ->and($shown[1]['labels'][0]['image'])->toBe($this->user->getFilamentAvatarUrl())
        ->and($shown[0]['labels'][0])->toMatchArray(['image' => null, 'icon' => CrmEntity::Company->iconPath(), 'circular' => false])
        ->and($shown[2]['labels'])->toBe([]);
});

it('carries the mark of every stored record in the rule labels and gives a deleted company the icon', function (): void {
    $logo = filterBarRecord($this->user, Company::class, 'Logo Co');
    $logo->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
    $gone = filterBarRecord($this->user, Company::class, 'Gone Co');
    $gone->addMediaFromString(onePixelPng())->usingFileName('gone.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
    $gone->delete();
    $colleague = filterBarMember($this->user);

    $shown = describedRules('opportunities', [
        ['field' => 'company', 'condition' => 'is_any_of', 'value' => [$logo->getKey(), $gone->getKey()]],
        ['field' => 'creator', 'condition' => 'is_any_of', 'value' => [$colleague->getKey()]],
    ]);

    expect($shown[0]['labels'][0])->toMatchArray(['image' => $logo->fresh()->logo, 'icon' => CrmEntity::Company->iconPath(), 'circular' => false])
        ->and($shown[0]['labels'][1])->toMatchArray(['label' => 'Gone Co (deleted)', 'image' => null, 'icon' => CrmEntity::Company->iconPath()])
        ->and($shown[1]['labels'][0])->toMatchArray(['image' => $colleague->getFilamentAvatarUrl(), 'icon' => null, 'circular' => true]);
});

it('reads a rule as the chip shows it', function (): void {
    $shown = describedRules('companies', [
        ['field' => 'name', 'condition' => 'contains', 'value' => 'acme'],
        ['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['@me']],
        ['field' => 'name', 'condition' => 'is_empty'],
    ]);

    expect(array_column($shown, 'display'))->toBe(['acme', "{$this->user->name} (me)", '']);
});

it('reads me as the name of whoever opens the list', function (): void {
    $colleague = filterBarMember($this->user);
    $colleague->update(['name' => 'Casey Colleague']);
    $rules = [['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['@me']]];

    expect(describedRules('companies', $rules)[0]['display'])->toBe("{$this->user->name} (me)");

    $this->actingAs($colleague);

    expect(describedRules('companies', $rules)[0]['display'])->toBe('Casey Colleague (me)');
});

it('shows the viewer once, as me, whichever way a rule stores them', function (): void {
    $viewer = (string) $this->user->getKey();
    $shown = fn (array $value): array => describedRules('companies', [['field' => 'creator', 'condition' => 'is_any_of', 'value' => $value]])[0];

    expect($this->get(tableListUrl('companies'))->inertiaProps('viewerId'))->toBe($viewer)
        ->and($shown(['@me', $viewer]))->toMatchArray(['display' => "{$this->user->name} (me)"])
        ->and(array_column($shown(['@me', $viewer])['labels'], 'id'))->toBe(['@me'])
        ->and($shown([$viewer])['display'])->toBe("{$this->user->name} (me)")
        ->and($shown([$viewer])['labels'][0])->toMatchArray(['id' => $viewer, 'label' => "{$this->user->name} (me)", 'image' => $this->user->getFilamentAvatarUrl()]);
});

it('names a deleted company in a rule instead of showing a blank or an id', function (): void {
    $live = filterBarRecord($this->user, Company::class, 'Initech');
    $gone = filterBarRecord($this->user, Company::class, 'Globex');
    $gone->delete();

    $shown = describedRules('opportunities', [['field' => 'company', 'condition' => 'is_any_of', 'value' => [$gone->getKey(), $live->getKey()]]]);

    expect($shown)->toHaveCount(1)
        ->and($shown[0]['display'])->toBe('Globex (deleted), Initech');
});

it('summarises a long list of values with a count of the rest', function (): void {
    $companies = collect(['Aa', 'Bb', 'Cc', 'Dd'])->map(fn (string $name): Model => filterBarRecord($this->user, Company::class, $name));

    expect(describedRules('opportunities', [['field' => 'company', 'condition' => 'is_any_of', 'value' => $companies->map->getKey()->all()]])[0]['display'])->toBe('Aa, Bb +2');
});

it('writes a currency value with its symbol and decimals and a plain number with grouping, and keeps the stored value raw', function (): void {
    resolve(CreateCustomAttribute::class)->execute($this->user, [
        'entity_type' => 'opportunity',
        'name' => 'Budget',
        'code' => 'budget',
        'type' => 'currency',
        'settings' => ['currency_code' => 'USD', 'display_type' => 'symbol', 'decimal_places' => 0],
    ]);
    filterBarField($this->user, 'opportunity', 'seats', 'number');
    resolve(CreateCustomAttribute::class)->execute($this->user, [
        'entity_type' => 'opportunity',
        'name' => 'Fee',
        'code' => 'fee',
        'type' => 'currency',
        'settings' => ['currency_code' => 'EUR', 'display_type' => 'symbol', 'decimal_places' => 2],
    ]);

    $shown = describedRules('opportunities', [
        ['field' => 'custom_attributes.budget', 'condition' => 'greater_than', 'value' => 20000],
        ['field' => 'custom_attributes.seats', 'condition' => 'greater_than', 'value' => 10000],
        ['field' => 'custom_attributes.fee', 'condition' => 'less_than', 'value' => 1234.5],
    ]);

    expect(array_column($shown, 'display'))->toBe(['$20,000', '10,000', '€1,234.50'])
        ->and(array_column($shown, 'value'))->toBe([20000, 10000, 1234.5]);
});

it('writes the relative period of a date rule in words', function (): void {
    filterBarField($this->user, 'opportunity', 'closes', 'date');

    $shown = describedRules('opportunities', [
        ['field' => 'custom_attributes.closes', 'condition' => 'in_the_next', 'value' => ['amount' => 30, 'unit' => 'days']],
        ['field' => 'custom_attributes.closes', 'condition' => 'this', 'value' => ['unit' => 'months']],
        ['field' => 'custom_attributes.closes', 'condition' => 'is', 'value' => '@today'],
    ]);

    expect(array_column($shown, 'display'))->toBe(['30 days', 'month', 'today']);
});

it('composes a this-period chip that reads right in each language', function (string $locale, array $expected): void {
    $this->user->forceFill(['locale' => $locale])->save();
    filterBarField($this->user, 'opportunity', 'closes', 'date');
    setTableRules('opportunities', array_map(
        fn (string $unit): array => ['field' => 'custom_attributes.closes', 'condition' => 'this', 'value' => ['unit' => $unit]],
        ['days', 'weeks', 'months', 'quarters', 'years'],
    ))->assertRedirect();

    $page = $this->get(tableListUrl('opportunities'));
    app()->setLocale($locale);
    $chips = array_map(fn (array $rule): string => __('filament/panel.tables.filters.conditions.this').' '.$rule['display'], $page->inertiaProps('table.rules'));

    expect($chips)->toBe($expected)
        ->and(collect($page->inertiaProps('periodUnits'))->firstWhere('value', 'days')['singular'])->toBe($locale === 'en' ? 'day' : ['de' => 'Tag', 'es' => 'día', 'fr' => 'jour'][$locale]);
})->with([
    'en' => ['en', ['this day', 'this week', 'this month', 'this quarter', 'this year']],
    'de' => ['de', ['liegt heute', 'liegt in dieser Woche', 'liegt in diesem Monat', 'liegt in diesem Quartal', 'liegt in diesem Jahr']],
    'es' => ['es', ['cae hoy', 'cae esta semana', 'cae este mes', 'cae este trimestre', 'cae este año']],
    'fr' => ['fr', ['tombe aujourd\'hui', 'tombe cette semaine', 'tombe ce mois-ci', 'tombe ce trimestre', 'tombe cette année']],
]);

it('reads a number rule of a view as unchanged when the number comes back as text', function (int|float $saved, string $written): void {
    filterBarScenario('amounts', $this->user);
    $rule = fn (mixed $value): array => [['field' => 'custom_attributes.amount', 'condition' => 'greater_than', 'value' => $value]];
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Opportunity,
        'state' => new TableStateData(filters: filterBarRulesState($rule($saved))),
    ]);
    $this->get(tableListUrl('opportunities', ['view' => $view->getKey()]))->assertRedirect();
    $state = $this->get(tableListUrl('opportunities'))->inertiaProps('table');
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    putTableState('opportunities', ['columns' => array_map(fn (array $column): array => ['name' => $column['name'], 'isToggled' => $column['shown']], $state['columns']), 'rules' => $rule($written), 'perPage' => $state['perPage']], $view->getKey())->assertRedirect();

    expect($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and(tableListRules('opportunities')[0]['value'])->toBe($saved);
})->with([
    'whole' => [1000, '1000'],
    'decimal' => [1000.5, '1000.5'],
    'negative' => [-5, '-5'],
]);

it('sorts by a sortable column in either direction and stops sorting on request', function (string $records): void {
    $column = collect(tableColumns($records))->firstWhere('sortable', true)['name'];
    $sort = fn (?string $sort): ?string => putTableState($records, ['sort' => $sort])->assertRedirect() ? $this->get(tableListUrl($records))->inertiaProps('table.sort') : null;

    expect($sort("{$column}:desc"))->toBe("{$column}:desc")
        ->and($sort("{$column}:asc"))->toBe("{$column}:asc")
        ->and($sort(null))->toBeNull();
})->with('table lists');

it('drops a sort the table does not hold or names in no direction it knows', function (string $records): void {
    $column = collect(tableColumns($records))->firstWhere('sortable', true)['name'];

    putTableState($records, ['sort' => "no_such_column:desc,id:desc,:desc,{$column}:sideways,{$column}"])->assertRedirect();

    expect($this->get(tableListUrl($records))->inertiaProps('table.sort'))->toBe("{$column}:asc");
})->with('table lists');

it('orders by each sort in turn and breaks ties with the next one', function (): void {
    $older = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme', 'created_at' => now()->subDays(3)]);
    $newer = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme', 'created_at' => now()->subDay()]);
    $other = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Beta', 'created_at' => now()->subDays(5)]);
    $order = function (string $sort): array {
        putTableState('companies', ['sort' => $sort])->assertRedirect();

        return array_column($this->get(tableListUrl('companies'))->inertiaProps('rows.data'), 'id');
    };

    expect($order('name:asc,created_at:asc'))->toBe([$older->getKey(), $newer->getKey(), $other->getKey()])
        ->and($order('name:asc,created_at:desc'))->toBe([$newer->getKey(), $older->getKey(), $other->getKey()])
        ->and($order('created_at:asc,name:asc'))->toBe([$other->getKey(), $older->getKey(), $newer->getKey()]);
});

it('sorts by every sortable column at once, relations and custom attributes included', function (string $records, string $model): void {
    $record = $model::factory()->recycle([$this->user, $this->workspace])->create();
    $sortable = array_keys(array_filter(tableColumns($records), fn (array $column): bool => $column['sortable'] && $column['shown']));
    $sort = implode(',', array_map(fn (string $column): string => "{$column}:desc", $sortable));

    putTableState($records, ['sort' => $sort])->assertRedirect();
    $page = $this->get(tableListUrl($records));

    expect(array_column($page->inertiaProps('rows.data'), 'id'))->toBe([$record->getKey()])
        ->and($page->inertiaProps('table.sort'))->toBe($sort);
})->with('table lists');

it('lists the groups a table declares and stores the grouping the member picks', function (): void {
    $grouping = function (?string $grouping): ?string {
        putTableState('tasks', ['grouping' => $grouping])->assertRedirect();

        return $this->get(tableListUrl('tasks'))->inertiaProps('table.grouping');
    };

    expect(array_column($this->get(tableListUrl('tasks'))->inertiaProps('groups'), 'key'))->toBe(['status_group', 'priority_group'])
        ->and($this->get(tableListUrl('tasks'))->inertiaProps('table.grouping'))->toBeNull()
        ->and($grouping('priority_group:desc'))->toBe('priority_group:desc')
        ->and($grouping('nonsense:asc'))->toBeNull()
        ->and($grouping('status_group'))->toBe('status_group')
        ->and($grouping(null))->toBeNull();
});

it('declares no groups on the lists that group nothing', function (string $records): void {
    expect($this->get(tableListUrl($records))->inertiaProps('groups'))->toBe([]);
})->with(['companies', 'people', 'opportunities', 'notes']);

it('stores a grouping set on an open view on the view and opens the view with it', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Task, 'state' => new TableStateData]);
    $this->get(tableListUrl('tasks', ['view' => $view->getKey()]))->assertRedirect();

    expect($view->refresh()->state->grouping)->toBeNull();

    putTableState('tasks', ['grouping' => 'status_group:desc'], $view->getKey())->assertRedirect();

    expect($view->refresh()->state->grouping)->toBe('status_group:desc');

    $this->get(tableListUrl('tasks', ['view' => 'all']))->assertRedirect();
    $this->get(tableListUrl('tasks', ['view' => $view->getKey()]))->assertRedirect();

    expect($this->get(tableListUrl('tasks'))->inertiaProps('table.grouping'))->toBe('status_group:desc');
});

it('gives the sort and group controls an icon for each column that has one', function (): void {
    expect(tableColumns('companies')['name']['icon'])->not->toBeEmpty()
        ->and(collect($this->get(tableListUrl('tasks'))->inertiaProps('groups'))->keyBy('key')['status_group']['icon'])->not->toBeEmpty();
});

it('draws every custom attribute icon from the app own outline set, in the filter picker and the header', function (): void {
    filterBarField($this->user, 'opportunity', 'budget', 'currency');
    filterBarField($this->user, 'opportunity', 'pick', 'select', ['Won', 'Lost']);
    filterBarField($this->user, 'opportunity', 'due', 'date');
    filterBarField($this->user, 'opportunity', 'flag', 'toggle');

    $fields = tableListFields('opportunities');
    $columns = tableColumns('opportunities');

    foreach (['budget' => CustomAttributeType::CURRENCY, 'pick' => CustomAttributeType::SELECT, 'due' => CustomAttributeType::DATE, 'flag' => CustomAttributeType::TOGGLE] as $code => $type) {
        expect($fields["custom_attributes.{$code}"]['icon'])->toBe(IconPath::for($type->icon()))
            ->and($columns["custom_attributes.{$code}"]['icon'])->toBe(IconPath::for($type->icon()));
    }
});

it('labels a renamed custom attribute the same in the header and the filter picker', function (): void {
    filterBarField($this->user, 'company', 'fit_score', CustomAttributeType::NUMBER->value);

    putTableState('companies', ['labels' => ['custom_attributes.fit_score' => 'Ideal customer fit']])->assertRedirect();

    expect(tableListFields('companies')['custom_attributes.fit_score']['label'])->toBe('Ideal customer fit')
        ->and(tableColumns('companies')['custom_attributes.fit_score']['label'])->toBe('Ideal customer fit');
});
