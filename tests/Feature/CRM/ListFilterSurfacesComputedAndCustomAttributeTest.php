<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CreationSource;
use App\Enums\CustomAttributeType;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\BaseListTool;
use App\Mcp\Tools\Task\ListTasksTool;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Queries\CustomAttributeFilterSchema;
use App\Queries\EntityFilters;
use App\Queries\Filters\AssignedToMeFilter;
use App\Queries\Filters\CustomAttributeFilter;
use App\Queries\Filters\LogicFilter;
use App\Queries\Filters\NativeFilter;
use App\Queries\Filters\RelationFilter;
use App\Queries\Filters\StaleDaysFilter;
use App\Queries\FilterTree;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(
    AssignedToMeFilter::class,
    BaseListTool::class,
    CustomAttributeFilter::class,
    CustomAttributeFilterSchema::class,
    EntityFilters::class,
    FilterTree::class,
    LogicFilter::class,
    NativeFilter::class,
    RelationFilter::class,
    StaleDaysFilter::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
    Sanctum::actingAs($this->user);
    resolve(CurrentWorkspace::class)->set($this->workspace);
});

it('lists stale opportunities alike on the api and mcp', function (): void {
    $this->travelTo(now()->subDays(40));
    unlinkedRecord($this->user, 'opportunities', 'Forty Days Quiet');
    $this->travelTo(now()->addDays(30));
    unlinkedRecord($this->user, 'opportunities', 'Ten Days Quiet');
    $this->travelBack();
    unlinkedRecord($this->user, 'opportunities', 'Active');

    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        [['stale_days' => ['$gte' => 30]], ['Forty Days Quiet']],
        [['stale_days' => ['$gte' => 5]], ['Forty Days Quiet', 'Ten Days Quiet']],
        [['stale_days' => ['$gte' => 60]], []],
        [['stale_days' => ['$gte' => 1]], ['Forty Days Quiet', 'Ten Days Quiet']],
        [['stale_days' => ['$gte' => 3650]], []],
        [['stale_days' => ['$gte' => '30']], ['Forty Days Quiet']],
        [['$not' => ['stale_days' => ['$gte' => 5]]], ['Active']],
        [['stale_days' => ['$gte' => 5], 'name' => ['$contains' => 'Ten']], ['Ten Days Quiet']],
    ]);
});

it('never lists an opportunity younger than the window as stale, even with no activity logged for it', function (): void {
    $this->travelTo(now()->subDays(40));
    Model::withoutEvents(fn (): Model => unlinkedRecord($this->user, 'opportunities', 'Seeded Forty Days Ago'));
    $this->travelBack();
    Model::withoutEvents(fn (): Model => unlinkedRecord($this->user, 'opportunities', 'Seeded Today'));

    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        [['stale_days' => ['$gte' => 30]], ['Seeded Forty Days Ago']],
        [['stale_days' => ['$gte' => 1]], ['Seeded Forty Days Ago']],
        [['stale_days' => ['$gte' => 60]], []],
        [['$not' => ['stale_days' => ['$gte' => 30]]], ['Seeded Today']],
    ]);
});

it('lists the tasks assigned to the caller alike on the api and mcp', function (): void {
    $colleague = filterSurfaceMember($this->user);
    unlinkedRecord($this->user, 'tasks', 'Mine')->assignees()->attach($this->user);
    unlinkedRecord($this->user, 'tasks', 'Shared')->assignees()->attach([$this->user->id, $colleague->id]);
    unlinkedRecord($this->user, 'tasks', 'Theirs')->assignees()->attach($colleague);
    unlinkedRecord($this->user, 'tasks', 'Unassigned');

    expectTitlesOnEverySurface($this, $this->user, 'tasks', [
        [['assigned_to_me' => ['$eq' => true]], ['Mine', 'Shared']],
        [['$not' => ['assigned_to_me' => ['$eq' => true]]], ['Theirs', 'Unassigned']],
        [['assigned_to_me' => ['$eq' => true], 'assignees' => ['$in' => [$colleague->id]]], ['Shared']],
        [['assigned_to_me' => ['$eq' => true], 'assignees' => ['$not_in' => [$colleague->id]]], ['Mine']],
    ]);
});

it('rejects a computed filter outside its one shape on the api and mcp', function (string $route, array $filter, string $key, string $message): void {
    expectErrorOnEverySurface($this, $this->user, $route, $filter, $key, $message);
})->with([
    'stale_days below range' => ['opportunities', ['stale_days' => ['$gte' => 0]], 'filter.stale_days', 'whole days from 1 to 3650'],
    'stale_days above range' => ['opportunities', ['stale_days' => ['$gte' => 3651]], 'filter.stale_days', 'stale_days takes'],
    'stale_days fraction' => ['opportunities', ['stale_days' => ['$gte' => '1.5']], 'filter.stale_days', 'stale_days takes'],
    'stale_days other operator' => ['opportunities', ['stale_days' => ['$lte' => 30]], 'filter.stale_days', 'stale_days takes'],
    'stale_days two operators' => ['opportunities', ['stale_days' => ['$gte' => 30, '$eq' => 30]], 'filter.stale_days', 'stale_days takes'],
    'stale_days on another entity' => ['companies', ['stale_days' => ['$gte' => 30]], 'filter.stale_days', 'Unknown filter stale_days.'],
    'assigned_to_me false' => ['tasks', ['assigned_to_me' => ['$eq' => false]], 'filter.assigned_to_me', '{"$eq": true}'],
    'assigned_to_me other operator' => ['tasks', ['assigned_to_me' => ['$in' => [true]]], 'filter.assigned_to_me', 'assigned_to_me takes'],
    'assigned_to_me on another entity' => ['notes', ['assigned_to_me' => ['$eq' => true]], 'filter.assigned_to_me', 'Unknown filter assigned_to_me.'],
]);

it('filters a record custom attribute by linked record id alike on the api and mcp', function (): void {
    $partner = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'opportunity', 'name' => 'Partner', 'code' => 'partner', 'type' => 'record', 'lookup_type' => 'company', 'settings' => ['allow_multiple' => true]]);
    $acme = unlinkedRecord($this->user, 'companies', 'Acme');
    $globex = unlinkedRecord($this->user, 'companies', 'Globex');
    $stranger = User::factory()->withPersonalWorkspace()->create();
    $foreign = Company::factory()->for($stranger->personalWorkspace())->create(['name' => 'Foreign']);
    unlinkedRecord($this->user, 'opportunities', 'Low')->saveCustomAttributeValue($partner, [$acme->getKey()]);
    unlinkedRecord($this->user, 'opportunities', 'High')->saveCustomAttributeValue($partner, [$acme->getKey(), $globex->getKey()]);
    unlinkedRecord($this->user, 'opportunities', 'Cleared')->saveCustomAttributeValue($partner, []);
    unlinkedRecord($this->user, 'opportunities', 'Unset');
    $on = fn (array $condition): array => ['custom_attributes' => ['partner' => $condition]];

    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        [$on(['$has_any' => [$globex->getKey()]]), ['High']],
        [$on(['$has_any' => [$acme->getKey()]]), ['Low', 'High']],
        [$on(['$has_any' => [strtoupper($acme->getKey())]]), ['Low', 'High']],
        [$on(['$has_none' => [$globex->getKey()]]), ['Low', 'Cleared', 'Unset']],
        [$on(['$is_empty' => true]), ['Cleared', 'Unset']],
        [$on(['$is_empty' => false]), ['Low', 'High']],
        [$on(['$has_any' => [$foreign->getKey()]]), []],
        [$on(['$has_none' => [$foreign->getKey()]]), ['Low', 'High', 'Cleared', 'Unset']],
        [$on(['$has_any' => $globex->getKey()]), ['High']],
        [$on(['$has_none' => $globex->getKey()]), ['Low', 'Cleared', 'Unset']],
    ]);

    $globex->delete();

    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        [$on(['$has_any' => [$globex->getKey()]]), []],
        [$on(['$has_none' => [$globex->getKey()]]), ['Low', 'High', 'Cleared', 'Unset']],
        [$on(['$is_empty' => true]), ['Cleared', 'Unset']],
        [$on(['$is_empty' => false]), ['Low', 'High']],
    ]);
});

it('rejects a record custom attribute operand that is not a record id', function (string $operator): void {
    resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'opportunity', 'name' => 'Partner', 'code' => 'partner', 'type' => 'record', 'lookup_type' => 'company']);

    expectErrorOnEverySurface($this, $this->user, 'opportunities', ['custom_attributes' => ['partner' => [$operator => ['Acme']]]], "filter.custom_attributes.partner.{$operator}", 'Acme is not a record ID.');
})->with(['$has_any', '$has_none']);

it('rejects a record custom attribute operand of the wrong shape', function (mixed $operand, string $message): void {
    resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'opportunity', 'name' => 'Partner', 'code' => 'partner', 'type' => 'record', 'lookup_type' => 'company']);

    expectErrorOnEverySurface($this, $this->user, 'opportunities', ['custom_attributes' => ['partner' => ['$has_any' => $operand]]], 'filter.custom_attributes.partner.$has_any', $message);
})->with([
    'empty list' => [[], 'partner $has_any'],
    'nested list' => [[['01J8Z4Y6T5Q2M9N3B7K1W0X8VD']], 'partner $has_any'],
    'one hundred and one ids' => [array_fill(0, 101, '01J8Z4Y6T5Q2M9N3B7K1W0X8VD'), 'partner $has_any takes at most 100 values'],
]);

it('publishes exactly the operators of each custom attribute type', function (): void {
    $published = [];

    foreach (CustomAttributeType::cases() as $type) {
        $operators = CustomAttributeFilterSchema::operatorKeys($type->value);

        if ($operators !== []) {
            $published[$type->value] = $operators;
        }
    }

    expect($published)->toEqualCanonicalizing(FILTER_OPERATORS_BY_TYPE);

    foreach (FILTER_OPERATORS_BY_TYPE as $type => $operators) {
        expect($published[$type])->toEqualCanonicalizing($operators, "wrong operators for {$type}");
    }
});

it('applies every operator of every custom attribute type alike on the api and mcp', function (string $type, array $options, mixed $low, mixed $high, array $cases, mixed $sample): void {
    $field = $type === 'currency'
        ? WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'amount')
        : resolve(CreateCustomAttribute::class)->execute($this->user, array_filter(['entity_type' => 'opportunity', 'name' => 'Probe', 'code' => 'probe', 'type' => $type, 'options' => $options]));
    $stored = fn (mixed $value): mixed => $options === []
        ? $value
        : (is_array($value)
            ? array_map(fn (string $label): string => (string) $field->options()->where('name', $label)->value('id'), $value)
            : (string) $field->options()->where('name', $value)->value('id'));
    unlinkedRecord($this->user, 'opportunities', 'Low')->saveCustomAttributeValue($field, $stored($low));
    unlinkedRecord($this->user, 'opportunities', 'High')->saveCustomAttributeValue($field, $stored($high));
    unlinkedRecord($this->user, 'opportunities', 'Unset');
    $on = fn (array $condition): array => ['custom_attributes' => [$field->code => $condition]];

    expect(array_values(array_unique(array_merge(...array_map(static fn (array $case): array => array_keys($case[0]), $cases)))))
        ->toEqualCanonicalizing(array_filter([...FILTER_OPERATORS_BY_TYPE[$type], in_array($type, ['email', 'link'], true) ? 'domain' : null]));

    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        ...array_map(fn (array $case): array => [$on($case[0]), $case[1]], $cases),
        [$on(['$is_empty' => true]), ['Unset']],
        [$on(['$is_empty' => false]), ['Low', 'High']],
        [['$not' => $on(['$is_empty' => true])], ['Low', 'High']],
    ]);

    foreach (array_diff(EVERY_FILTER_OPERATOR, FILTER_OPERATORS_BY_TYPE[$type]) as $operator) {
        expectErrorOnEverySurface($this, $this->user, 'opportunities', $on([$operator => $sample]), "filter.custom_attributes.{$field->code}.{$operator}", "{$field->code} does not support {$operator}.");
    }
})->with([
    'text' => ['text', [], 'Alpha Corp', 'Beta Ltd', [
        [['$eq' => 'Alpha Corp'], ['Low']],
        [['$in' => ['Alpha Corp', 'Beta Ltd', 'Gamma']], ['Low', 'High']],
        [['$in' => ['alpha corp']], []],
        [['$contains' => 'beta'], ['High']],
        [['$contains' => 'a'], ['Low', 'High']],
        [['$starts_with' => 'alpha'], ['Low']],
        [['$starts_with' => 'Corp'], []],
        [['$ends_with' => 'LTD'], ['High']],
        [['$is_empty' => false, '$contains' => 'Corp'], ['Low']],
    ], 'x'],
    'number' => ['number', [], 10, 50, [
        [['$eq' => 10], ['Low']],
        [['$gt' => 10], ['High']],
        [['$gte' => 10], ['Low', 'High']],
        [['$lt' => 50], ['Low']],
        [['$lte' => 50], ['Low', 'High']],
        [['$gt' => 10, '$lt' => 50], []],
        [['$is_empty' => false, '$gte' => 50], ['High']],
    ], 1],
    'currency' => ['currency', [], 1000, 5000, [
        [['$eq' => 1000], ['Low']],
        [['$gt' => 1000], ['High']],
        [['$gte' => 1000], ['Low', 'High']],
        [['$lt' => 5000], ['Low']],
        [['$lte' => 5000], ['Low', 'High']],
        [['$gte' => 1000.5, '$is_empty' => false], ['High']],
    ], 1],
    'date' => ['date', [], '2026-01-10', '2026-06-20', [
        [['$eq' => '2026-01-10'], ['Low']],
        [['$gt' => '2026-01-10'], ['High']],
        [['$gte' => '2026-01-10'], ['Low', 'High']],
        [['$lt' => '2026-06-20'], ['Low']],
        [['$lte' => '2026-06-20'], ['Low', 'High']],
        [['$is_empty' => false, '$gte' => '2026-06-20'], ['High']],
    ], '2026-01-01'],
    'date-time' => ['date-time', [], '2026-01-10 08:00:00', '2026-06-20 18:00:00', [
        [['$eq' => '2026-01-10T08:00:00Z'], ['Low']],
        [['$gt' => '2026-01-10T08:00:00Z'], ['High']],
        [['$gte' => '2026-01-10T08:00:00Z'], ['Low', 'High']],
        [['$lt' => '2026-06-20T18:00:00Z'], ['Low']],
        [['$lte' => '2026-06-20T18:00:00Z'], ['Low', 'High']],
        [['$is_empty' => false, '$gte' => '2026-06-20T18:00:00Z'], ['High']],
        [['$eq' => '2026-01-10'], ['Low']],
        [['$gt' => '2026-01-10'], ['High']],
        [['$gte' => '2026-01-10'], ['Low', 'High']],
        [['$lt' => '2026-06-20'], ['Low']],
        [['$lte' => '2026-06-20'], ['Low', 'High']],
        [['$gte' => '2026-01-10T09:00:00Z'], ['High']],
        [['$gte' => '2026-01-10T13:00:00+05:00'], ['Low', 'High']],
        [['$gt' => '2026-01-10T13:00:00+05:00'], ['High']],
        [['$eq' => '2026-01-10T03:00:00-05:00'], ['Low']],
        [['$lte' => '2026-06-20T17:00:00Z'], ['Low']],
    ], '2026-01-01'],
    'checkbox' => ['checkbox', [], false, true, [
        [['$eq' => true], ['High']],
        [['$eq' => false], ['Low']],
        [['$is_empty' => false, '$eq' => true], ['High']],
    ], true],
    'toggle' => ['toggle', [], false, true, [
        [['$eq' => true], ['High']],
        [['$eq' => false], ['Low']],
        [['$is_empty' => false, '$eq' => true], ['High']],
    ], true],
    'select' => ['select', ['Bronze', 'Gold'], 'Bronze', 'Gold', [
        [['$eq' => 'Bronze'], ['Low']],
        [['$in' => ['Bronze', 'Gold']], ['Low', 'High']],
        [['$in' => ['Gold']], ['High']],
        [['$not_in' => ['Bronze']], ['High', 'Unset']],
        [['$not_in' => ['Bronze'], '$is_empty' => false], ['High']],
    ], 'Bronze'],
    'radio' => ['radio', ['Bronze', 'Gold'], 'Bronze', 'Gold', [
        [['$eq' => 'Gold'], ['High']],
        [['$in' => ['Bronze']], ['Low']],
        [['$not_in' => ['Gold']], ['Low', 'Unset']],
        [['$not_in' => ['Bronze', 'Gold'], '$is_empty' => true], ['Unset']],
    ], 'Bronze'],
    'toggle-buttons' => ['toggle-buttons', ['Bronze', 'Gold'], 'Bronze', 'Gold', [
        [['$eq' => 'Bronze'], ['Low']],
        [['$in' => ['Bronze', 'Gold']], ['Low', 'High']],
        [['$not_in' => ['Bronze']], ['High', 'Unset']],
        [['$is_empty' => false, '$eq' => 'Gold'], ['High']],
    ], 'Bronze'],
    'multi-select' => ['multi-select', ['Bronze', 'Gold'], ['Bronze'], ['Bronze', 'Gold'], [
        [['$has_any' => ['Gold']], ['High']],
        [['$has_any' => ['Bronze']], ['Low', 'High']],
        [['$has_none' => ['Gold']], ['Low', 'Unset']],
        [['$has_none' => ['Bronze']], ['Unset']],
        [['$has_none' => ['Gold'], '$is_empty' => false], ['Low']],
    ], ['Bronze']],
    'checkbox-list' => ['checkbox-list', ['Bronze', 'Gold'], ['Bronze'], ['Gold'], [
        [['$has_any' => ['Bronze']], ['Low']],
        [['$has_any' => ['Bronze', 'Gold']], ['Low', 'High']],
        [['$has_none' => ['Bronze']], ['High', 'Unset']],
        [['$has_none' => ['Bronze'], '$is_empty' => false], ['High']],
    ], ['Bronze']],
    'tags-input' => ['tags-input', [], ['vip'], ['churn-risk', 'vip'], [
        [['$has_any' => ['churn-risk']], ['High']],
        [['$has_any' => ['vip']], ['Low', 'High']],
        [['$has_none' => ['churn-risk']], ['Low', 'Unset']],
        [['$has_none' => ['vip'], '$is_empty' => true], ['Unset']],
    ], ['vip']],
    'email' => ['email', [], ['low@acme.com'], ['high@globex.com'], [
        [['$has_any' => ['LOW@acme.com']], ['Low']],
        [['$has_any' => ['low@acme.com', 'high@globex.com']], ['Low', 'High']],
        [['$has_none' => ['low@acme.com']], ['High', 'Unset']],
        [['domain' => ['$in' => ['acme.com']]], ['Low']],
        [['domain' => ['$not_in' => ['acme.com']]], ['High', 'Unset']],
        [['domain' => ['$in' => ['acme.com', 'globex.com']], '$is_empty' => false], ['Low', 'High']],
        [['domain' => ['$in' => ['acme.com', 'globex.com']], '$has_none' => ['low@acme.com']], ['High']],
        [['domain' => ['$in' => [' acme.com ']]], ['Low']],
        [['$contains' => 'ACME'], ['Low']],
        [['$starts_with' => 'high@'], ['High']],
        [['$ends_with' => 'globex.com'], ['High']],
    ], ['a@acme.com']],
    'phone' => ['phone', [], '+14155550100', '+442071838750', [
        [['$has_any' => ['+1 415 555 0100']], ['Low']],
        [['$has_any' => ['+14155550100', '+44 20 7183 8750']], ['Low', 'High']],
        [['$has_none' => ['+1 (415) 555-0100']], ['High', 'Unset']],
        [['$has_none' => ['+14155550100'], '$is_empty' => false], ['High']],
        [['$contains' => '4155550'], ['Low']],
        [['$starts_with' => '+44'], ['High']],
        [['$ends_with' => '0100'], ['Low']],
    ], ['+14155550100']],
    'link' => ['link', [], 'acme.com/about', 'globex.com', [
        [['$has_any' => ['https://acme.com/about']], ['Low']],
        [['$has_any' => ['acme.com/about', 'GLOBEX.com']], ['Low', 'High']],
        [['$has_none' => ['acme.com/about']], ['High', 'Unset']],
        [['domain' => ['$in' => ['acme.com']]], ['Low']],
        [['domain' => ['$not_in' => ['acme.com']]], ['High', 'Unset']],
        [['domain' => ['$in' => ['globex.com']], '$is_empty' => false], ['High']],
        [['$contains' => 'ABOUT'], ['Low']],
        [['$starts_with' => 'globex'], ['High']],
        [['$ends_with' => '/about'], ['Low']],
    ], ['acme.com']],
]);

it('filters company domains by any spelling on the api and mcp', function (): void {
    $domains = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'company', 'domains');
    unlinkedRecord($this->user, 'companies', 'Acme')->saveCustomAttributeValue($domains, ['acme.com']);
    unlinkedRecord($this->user, 'companies', 'Globex')->saveCustomAttributeValue($domains, ['globex.com']);
    unlinkedRecord($this->user, 'companies', 'Unset');
    $on = fn (array $condition): array => ['custom_attributes' => ['domains' => $condition]];

    expectTitlesOnEverySurface($this, $this->user, 'companies', [
        [$on(['$has_any' => ['https://www.ACME.com/about?x=1']]), ['Acme']],
        [$on(['$has_any' => ['acme.com', 'GLOBEX.com']]), ['Acme', 'Globex']],
        [$on(['$has_none' => ['https://acme.com/']]), ['Globex', 'Unset']],
        [$on(['$is_empty' => true]), ['Unset']],
        [$on(['$is_empty' => false]), ['Acme', 'Globex']],
        [$on(['$contains' => 'CME']), ['Acme']],
        [$on(['$starts_with' => 'glob']), ['Globex']],
        [$on(['$ends_with' => '.com']), ['Acme', 'Globex']],
    ]);

    expectErrorOnEverySurface($this, $this->user, 'companies', $on(['domain' => ['$in' => ['acme.com']]]), 'filter.custom_attributes.domains.domain', 'domains does not support domain.');
});

it('matches a partial operator against any value of a field and keeps an empty field under $not on the api and mcp', function (): void {
    $emails = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'people', 'emails');
    unlinkedRecord($this->user, 'people', 'Two Inboxes')->saveCustomAttributeValue($emails, ['first@acme.com', 'second@globex.com']);
    unlinkedRecord($this->user, 'people', 'One Inbox')->saveCustomAttributeValue($emails, ['only@initech.com']);
    unlinkedRecord($this->user, 'people', 'Odd Inbox')->saveCustomAttributeValue($emails, ['100%@acme.com']);
    unlinkedRecord($this->user, 'people', 'No Inbox');
    $on = fn (array $condition): array => ['custom_attributes' => ['emails' => $condition]];

    expectTitlesOnEverySurface($this, $this->user, 'people', [
        [$on(['$ends_with' => 'globex.com']), ['Two Inboxes']],
        [$on(['$starts_with' => 'second@']), ['Two Inboxes']],
        [$on(['$contains' => 'initech']), ['One Inbox']],
        [$on(['$contains' => '%@']), ['Odd Inbox']],
        [$on(['$starts_with' => '_irst']), []],
        [['$not' => $on(['$contains' => 'acme'])], ['One Inbox', 'No Inbox']],
    ]);
});

it('rejects a custom attribute that takes no filter on the api and mcp', function (string $type): void {
    resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'company', 'name' => 'Probe', 'code' => 'probe', 'type' => $type]);

    expectErrorOnEverySurface($this, $this->user, 'companies', ['custom_attributes' => ['probe' => ['$eq' => 'x']]], 'filter.custom_attributes.probe', '"probe" is not a filterable custom attribute');
})->with(['textarea', 'color-picker']);

it('names the node to fix under the same key on the api and in the same words on mcp', function (string $route, array $filter, string $key, string $message): void {
    expectErrorOnEverySurface($this, $this->user, $route, $filter, $key, $message);
})->with([
    'unknown custom attribute' => ['opportunities', ['custom_attributes' => ['stagee' => ['$eq' => 'Won']]], 'filter.custom_attributes.stagee', '"stagee" is not a filterable custom attribute'],
    'operator of another type' => ['opportunities', ['custom_attributes' => ['amount' => ['$contains' => '5']]], 'filter.custom_attributes.amount.$contains', 'amount does not support $contains.'],
    'bare custom attribute operator' => ['opportunities', ['custom_attributes' => ['stage' => ['eq' => 'Won']]], 'filter.custom_attributes.stage.eq', 'Use $eq.'],
    'bare native operator' => ['companies', ['name' => ['contains' => 'Acme']], 'filter.name.contains', 'Use $contains.'],
    'bare relation operator' => ['people', ['company' => ['in' => ['01J8Z4Y6T5Q2M9N3B7K1W0X8VD']]], 'filter.company.in', 'Use $in.'],
    'shorthand value' => ['companies', ['name' => 'Acme'], 'filter.name', 'name takes an operator object'],
    'shorthand custom attribute value' => ['opportunities', ['custom_attributes' => ['stage' => 'Won']], 'filter.custom_attributes.stage', 'stage takes an operator object'],
    'unknown name' => ['companies', ['industry' => ['$eq' => 'x']], 'filter.industry', 'name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not'],
    'unknown keyword' => ['companies', ['$nor' => [['name' => ['$eq' => 'x']]]], 'filter.$nor', 'Unknown filter $nor.'],
    'singular of a relation' => ['notes', ['company' => ['$in' => ['01J8Z4Y6T5Q2M9N3B7K1W0X8VD']]], 'filter.company', 'Unknown filter company. Did you mean companies?'],
    'built-in custom attribute as a top-level name' => ['opportunities', ['stage' => ['$not_in' => ['Closed Won', 'Closed Lost']]], 'filter.stage', 'stage is a custom attribute. Filter it under custom_attributes: {"custom_attributes": {"stage": {...}}}.'],
    'built-in custom attribute inside a group' => ['opportunities', ['$or' => [['name' => ['$eq' => 'x']], ['close_date' => ['$gte' => '2026-10-01']]]], 'filter.$or.1.close_date', 'close_date is a custom attribute.'],
    'built-in custom attribute on a related record' => ['companies', ['opportunities' => ['stage' => ['$in' => ['Proposal']]]], 'filter.opportunities.stage', 'stage is a custom attribute.'],
    'built-in custom attribute that cannot be filtered' => ['notes', ['body' => ['$contains' => 'renewal']], 'filter.body', 'Unknown filter body.'],
    'unknown name on a related record' => ['people', ['company' => ['title' => ['$eq' => 'x']]], 'filter.company.title', 'Unknown filter title.'],
    'unknown custom attribute on a related record' => ['people', ['company' => ['custom_attributes' => ['nope' => ['$eq' => 'x']]]], 'filter.company.custom_attributes.nope', '"nope" is not a filterable custom attribute on company'],
    'unknown name inside a group' => ['companies', ['$or' => [['name' => ['$eq' => 'x']], ['industry' => ['$eq' => 'x']]]], 'filter.$or.1.industry', 'Unknown filter industry.'],
    'third relation hop' => ['people', ['$or' => [['name' => ['$eq' => 'x']], ['company' => ['people' => ['company' => ['name' => ['$eq' => 'x']]]]]]], 'filter.$or.1.company.people.company', 'nest at most 2 levels'],
    'fourth logic level' => ['companies', ['$not' => ['$or' => [['$and' => [['$not' => ['name' => ['$eq' => 'x']]]]]]]], 'filter.$not.$or.0.$and.0.$not', 'nest at most 3 levels'],
    'twenty-one conditions' => ['companies', ['$or' => array_fill(0, 21, ['name' => ['$eq' => 'x']])], 'filter', 'A filter holds at most 20 conditions. This one has 21.'],
    'one hundred and one enum values' => ['companies', ['creation_source' => ['$in' => array_fill(0, 101, 'api')]], 'filter.creation_source.$in', 'at most 100 values'],
    'one hundred and one custom attribute values' => ['opportunities', ['custom_attributes' => ['stage' => ['$in' => array_fill(0, 101, 'Won')]]], 'filter.custom_attributes.stage.$in', 'stage $in takes at most 100 values'],
    'one hundred and one relation ids' => ['people', ['company' => ['$in' => array_fill(0, 101, '01J8Z4Y6T5Q2M9N3B7K1W0X8VD')]], 'filter.company.$in', 'at most 100 values'],
    'relation id that is not an id' => ['people', ['company' => ['$in' => ['acme']]], 'filter.company.$in', 'acme is not a record ID'],
    'operator outside the link operators' => ['people', ['company' => ['$eq' => '01J8Z4Y6T5Q2M9N3B7K1W0X8VD']], 'filter.company.$eq', 'company does not support $eq'],
    'condition on a member relation' => ['companies', ['creator' => ['name' => ['$eq' => 'Ana']]], 'filter.creator.name', 'creator takes $in, $not_in or $is_empty.'],
    'empty $or' => ['companies', ['$or' => []], 'filter.$or', '$or takes a non-empty list'],
    'empty $and' => ['companies', ['$and' => []], 'filter.$and', '$and takes a non-empty list'],
    '$or that is not a list' => ['companies', ['$or' => ['name' => ['$eq' => 'x']]], 'filter.$or', '$or takes a non-empty list'],
    'empty relation node' => ['people', ['company' => []], 'filter.company', 'needs at least one condition'],
    'empty custom attribute node' => ['opportunities', ['custom_attributes' => ['stage' => []]], 'filter.custom_attributes.stage', 'needs at least one condition'],
    'unknown name after a logic keyword' => ['companies', ['$or' => [['name' => ['$eq' => 'x']]], 'industry' => ['$eq' => 'x']], 'filter.industry', 'Unknown filter industry.'],
    'unknown name after custom_attributes' => ['companies', ['custom_attributes' => ['icp' => ['$eq' => true]], 'industry' => ['$eq' => 'x']], 'filter.industry', 'Unknown filter industry.'],
    'relation given a value' => ['people', ['company' => 'acme'], 'filter.company', '{"$in": ...}'],
    'relation given a list' => ['people', ['company' => ['01J8Z4Y6T5Q2M9N3B7K1W0X8VD']], 'filter.company', '{"$in": ...}'],
    'operator outside the link operators on a member relation' => ['companies', ['creator' => ['$eq' => '01J8Z4Y6T5Q2M9N3B7K1W0X8VD']], 'filter.creator.$eq', 'creator takes $in, $not_in or $is_empty.'],
    'custom_attributes without an object inside a group' => ['companies', ['$or' => [['custom_attributes' => '']]], 'filter.$or.0.custom_attributes', 'must be an object keyed by field code'],
    'eleven native and ten custom conditions' => ['opportunities', ['$or' => [...array_fill(0, 11, ['name' => ['$eq' => 'x']]), ...array_fill(0, 10, ['custom_attributes' => ['amount' => ['$gte' => 1]]])]], 'filter', 'A filter holds at most 20 conditions. This one has 21.'],
    'twenty-one link conditions' => ['people', ['$or' => array_fill(0, 21, ['company' => ['$is_empty' => true]])], 'filter', 'A filter holds at most 20 conditions. This one has 21.'],
    'twenty-one conditions on related records' => ['people', ['$or' => array_fill(0, 21, ['company' => ['name' => ['$eq' => 'x']]])], 'filter', 'A filter holds at most 20 conditions. This one has 21.'],
    'eleven nodes of a link and a related condition' => ['people', ['$or' => array_fill(0, 11, ['company' => ['$is_empty' => false, 'name' => ['$eq' => 'x']]])], 'filter', 'A filter holds at most 20 conditions. This one has 22.'],
    'unknown name after a native field' => ['companies', ['name' => ['$eq' => 'x'], 'industry' => ['$eq' => 'x']], 'filter.industry', 'Unknown filter industry.'],
    'two conditions on a member relation' => ['companies', ['creator' => ['name' => ['$eq' => 'Ana'], 'email' => ['$eq' => 'ana@acme.com']]], 'filter.creator.name', 'creator takes $in, $not_in or $is_empty.'],
    'operator outside the domain operators' => ['people', ['custom_attributes' => ['emails' => ['domain' => ['$eq' => 'acme.com']]]], 'filter.custom_attributes.emails.domain.$eq', 'emails.domain does not support $eq.'],
    'national phone' => ['people', ['custom_attributes' => ['phone_number' => ['$has_any' => ['415 555 0100']]]], 'filter.custom_attributes.phone_number.$has_any.0', 'needs a country code'],
    'domain with a path' => ['people', ['custom_attributes' => ['emails' => ['domain' => ['$in' => ['acme.com/team']]]]], 'filter.custom_attributes.emails.domain.$in', 'a list of domains such as acme.com'],
    'unknown option label' => ['opportunities', ['custom_attributes' => ['stage' => ['$eq' => 'Daydream']]], 'filter.custom_attributes.stage.$eq', 'Daydream'],
    'custom date with a space-separated time' => ['opportunities', ['custom_attributes' => ['close_date' => ['$gte' => '2026-01-10 08:00:00']]], 'filter.custom_attributes.close_date.$gte', 'must be a date as YYYY-MM-DD or an ISO 8601 date-time'],
    'custom date that is relative' => ['opportunities', ['custom_attributes' => ['close_date' => ['$eq' => 'tomorrow']]], 'filter.custom_attributes.close_date.$eq', 'must be a date as YYYY-MM-DD or an ISO 8601 date-time'],
    'number that is not a number' => ['opportunities', ['custom_attributes' => ['amount' => ['$gte' => 'lots']]], 'filter.custom_attributes.amount.$gte', 'amount'],
]);

it('names the replacement of every removed param on the api and mcp', function (string $param, string $replacement): void {
    expectErrorOnEverySurface($this, $this->user, 'tasks', [$param => 'x'], "filter.{$param}", "{$param} was replaced. Use {$replacement}.");
    expectErrorOnEverySurface($this, $this->user, 'tasks', ['$or' => [['title' => ['$eq' => 'x']], [$param => 'x']]], "filter.\$or.1.{$param}", "{$param} was replaced. Use {$replacement}.");
    expectErrorOnEverySurface($this, $this->user, 'tasks', ['companies' => [$param => 'x']], "filter.companies.{$param}", "{$param} was replaced. Use {$replacement}.");
})->with([
    ['search', 'name or title with $contains'],
    ['created_after', 'created_at with $gte'],
    ['created_before', 'created_at with $lte'],
    ['company_id', 'company (or companies) with $in'],
    ['contact_id', 'contact with $in'],
    ['people_id', 'people with $in'],
    ['opportunity_id', 'opportunities with $in'],
    ['assignee_ids', 'assignees with $in'],
    ['notable_type', 'companies, people or opportunities with $in'],
    ['notable_id', 'companies, people or opportunities with $in'],
]);

it('accepts a filter at each limit on the api and mcp', function (): void {
    unlinkedRecord($this->user, 'companies', 'Acme', ['creation_source' => CreationSource::API]);
    unlinkedRecord($this->user, 'companies', 'Globex', ['creation_source' => CreationSource::WEB]);
    $named = ['name' => ['$eq' => 'Acme']];
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Renewal', 'company_id' => Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Acme')->value('id'), 'contact_id' => null]);
    Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Call'])->opportunities()->attach($opportunity);

    expectTitlesOnEverySurface($this, $this->user, 'companies', [
        [['$or' => array_fill(0, 20, $named)], ['Acme']],
        [['$not' => ['$or' => [['$and' => [$named]]]]], ['Globex']],
        [['creation_source' => ['$in' => [...array_fill(0, 99, 'api'), 'web']]], ['Acme', 'Globex']],
    ]);
    unlinkedRecord($this->user, 'people', 'Ana', ['company_id' => Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Acme')->value('id')]);
    unlinkedRecord($this->user, 'opportunities', 'Pilot');
    expectTitlesOnEverySurface($this, $this->user, 'people', [
        [['$or' => array_fill(0, 10, ['company' => ['$is_empty' => false, 'name' => ['$eq' => 'Acme']]])], ['Ana']],
        [['$or' => array_fill(0, 20, ['company' => ['$is_empty' => false]])], ['Ana']],
    ]);
    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        [['$not' => ['custom_attributes' => ['stage' => ['$in' => array_fill(0, 100, 'Closed Won')]]]], ['Pilot', 'Renewal']],
        [['$or' => [...array_fill(0, 10, ['name' => ['$eq' => 'Pilot']]), ...array_fill(0, 10, ['custom_attributes' => ['amount' => ['$is_empty' => true]]])]], ['Pilot', 'Renewal']],
    ]);
    expectTitlesOnEverySurface($this, $this->user, 'tasks', [
        [['opportunities' => ['company' => ['name' => ['$eq' => 'Acme']]]], ['Call']],
    ]);
});

function mcpTaskTitles(User $user, array $filter): array
{
    $titles = [];

    RelaticleServer::actingAs($user)
        ->tool(ListTasksTool::class, ['filter' => $filter])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use (&$titles): void {
            $titles = collect($json->toArray()['items'])->pluck('attributes.title')->sort()->values()->all();
            $json->etc();
        });

    return $titles;
}

function dueOnTheEdgesOfSeptember15(User $user): void
{
    $due = WorkspaceCustomAttribute::byCode($user->personalWorkspace()->getKey(), 'task', 'due_date');

    foreach (['Late evening before' => '2026-09-15 03:00:00', 'Late evening of' => '2026-09-16 02:00:00'] as $title => $at) {
        unlinkedRecord($user, 'tasks', $title)->saveCustomAttributeValue($due, $at);
    }
}

it('reads a bare date filter on a custom date-time field as a day in the token user timezone on mcp', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    dueOnTheEdgesOfSeptember15($this->user);

    expect(mcpTaskTitles($this->user, ['custom_attributes' => ['due_date' => ['$eq' => '2026-09-15']]]))->toBe(['Late evening of'])
        ->and(mcpTaskTitles($this->user, ['custom_attributes' => ['due_date' => ['$lt' => '2026-09-15']]]))->toBe(['Late evening before']);
});

it('keeps reading a bare date filter as a utc day on the api for a user with a timezone', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    dueOnTheEdgesOfSeptember15($this->user);

    $titles = $this->postJson('/api/v1/tasks/query', ['filter' => ['custom_attributes' => ['due_date' => ['$eq' => '2026-09-15']]]])
        ->assertOk()
        ->json('data.*.attributes.title');

    expect($titles)->toBe(['Late evening before']);
});

it('reads a bare date filter on a native date field as a day in the token user timezone on mcp only', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    unlinkedRecord($this->user, 'tasks', 'Created before', ['created_at' => '2026-09-15 03:00:00']);
    unlinkedRecord($this->user, 'tasks', 'Created on', ['created_at' => '2026-09-16 02:00:00']);
    $filter = ['created_at' => ['$eq' => '2026-09-15']];

    expect(mcpTaskTitles($this->user, $filter))->toBe(['Created on'])
        ->and($this->postJson('/api/v1/tasks/query', ['filter' => $filter])->assertOk()->json('data.*.attributes.title'))->toBe(['Created before']);
});

it('still accepts a date-time filter with no offset on mcp for a user with a timezone', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    dueOnTheEdgesOfSeptember15($this->user);

    expect(mcpTaskTitles($this->user, ['custom_attributes' => ['due_date' => ['$eq' => '2026-09-16T02:00:00']]]))->toBe(['Late evening of'])
        ->and(mcpTaskTitles($this->user, ['created_at' => ['$gte' => '2000-01-01T00:00:00']]))->toBe(['Late evening before', 'Late evening of']);
});
