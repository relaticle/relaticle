<?php

declare(strict_types=1);

use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\SavedView;
use App\Models\Task;
use Illuminate\Testing\TestResponse;

dataset('table lists', [
    'companies' => ['companies', Company::class],
    'people' => ['people', People::class],
    'opportunities' => ['opportunities', Opportunity::class],
    'tasks' => ['tasks', Task::class],
    'notes' => ['notes', Note::class],
]);

function tableBaseUrl(string $records): string
{
    return route("app.{$records}.index", test()->workspace);
}

function tableListUrl(string $records, array $query = ['page' => 1]): string
{
    $url = $records === 'notes' ? route('app.notes.list', test()->workspace) : tableBaseUrl($records);

    return $query === [] ? $url : $url.'?'.http_build_query($query);
}

/**
 * @param  array<string, mixed>  $state
 * @return array<string, mixed>
 */
function tableState(array $state = []): array
{
    return [...['columns' => [], 'sort' => null, 'rules' => [], 'deleted' => null, 'grouping' => null, 'perPage' => 100, 'widths' => [], 'labels' => [], 'pinned' => []], ...$state];
}

/**
 * @param  array<string, mixed>  $state
 */
function putTableState(string $records, array $state = [], ?string $view = null): TestResponse
{
    return test()->putJson(tableBaseUrl($records).'/table', ['view' => $view, 'state' => tableState($state)]);
}

function setTableRules(string $records, mixed $rules, ?string $deleted = null): TestResponse
{
    return putTableState($records, ['rules' => $rules, 'deleted' => $deleted]);
}

/**
 * @return list<string>
 */
function tableListNames(string $records, array $query = ['page' => 1]): array
{
    $column = in_array($records, ['tasks', 'notes'], true) ? 'title' : 'name';

    return collect(test()->get(tableListUrl($records, $query))->assertOk()->inertiaProps('rows.data'))
        ->pluck("cells.{$column}.text")
        ->sort()
        ->values()
        ->all();
}

/**
 * @return list<array<string, mixed>>
 */
function tableListRules(string $records, array $query = ['page' => 1]): array
{
    return array_map(
        static fn (array $rule): array => array_intersect_key($rule, array_flip(['field', 'condition', 'value'])),
        test()->get(tableListUrl($records, $query))->assertOk()->inertiaProps('table.rules'),
    );
}

/**
 * @return array<string, array<string, mixed>>
 */
function tableListFields(string $records): array
{
    return collect(test()->get(tableListUrl($records))->assertOk()->inertiaProps('fields'))->keyBy('key')->all();
}

/**
 * @param  array<array-key, mixed>  $filters
 * @return array{names: list<string>, rules: list<array<string, mixed>>, content: string}
 */
function tableOpenedWith(string $how, string $records, CrmEntity $entity, array $filters): array
{
    $query = ['page' => 1];

    match ($how) {
        'view' => test()->get(tableListUrl($records, ['view' => SavedView::factory()->for(test()->user)->for(test()->workspace)->create([
            'entity' => $entity,
            'state' => new TableStateData(filters: $filters),
        ])->getKey()]))->assertRedirect(),
        'url' => $query = ['filters' => $filters],
        'set' => setTableRules($records, $filters['conditions']['rules'] ?? [])->assertRedirect(),
    };

    $response = test()->get(tableListUrl($records, $query))->assertOk();
    $column = in_array($records, ['tasks', 'notes'], true) ? 'title' : 'name';

    return [
        'names' => collect($response->inertiaProps('rows.data'))->pluck("cells.{$column}.text")->sort()->values()->all(),
        'rules' => array_map(static fn (array $rule): array => array_intersect_key($rule, array_flip(['field', 'condition', 'value'])), $response->inertiaProps('table.rules')),
        'content' => (string) $response->getContent(),
    ];
}

/**
 * @param  list<array<string, mixed>>  $rules
 */
function filteredNames(string $records, array $rules, ?string $deleted = null): array
{
    setTableRules($records, $rules, $deleted)->assertRedirect();

    return tableListNames($records);
}
