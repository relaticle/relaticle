<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CreationSource;
use App\Enums\FilterKind;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\BaseListTool;
use App\Mcp\Tools\Company\ListCompaniesTool;
use App\Mcp\Tools\People\ListPeopleTool;
use App\Models\Company;
use App\Models\People;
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
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

it('filters every native field of every entity alike on the api and mcp', function (string $route): void {
    $title = LIST_SURFACES[$route][0]->titleColumn();
    unlinkedRecord($this->user, $route, 'Acme Renewal', ['creation_source' => CreationSource::API, 'created_at' => '2026-03-10 09:00:00', 'updated_at' => '2026-03-11 09:00:00']);
    unlinkedRecord($this->user, $route, 'Globex Pilot', ['creation_source' => CreationSource::WEB, 'created_at' => '2026-06-15 12:00:00', 'updated_at' => '2026-06-16 12:00:00']);
    unlinkedRecord($this->user, $route, 'Initech Upsell', ['creation_source' => CreationSource::IMPORT, 'created_at' => '2026-09-20 18:00:00', 'updated_at' => '2026-09-21 18:00:00']);
    $cases = [
        [[$title => ['$eq' => 'Acme Renewal']], ['Acme Renewal']],
        [[$title => ['$eq' => 'acme renewal']], []],
        [[$title => ['$in' => ['Acme Renewal', 'Initech Upsell', 'Hooli']]], ['Acme Renewal', 'Initech Upsell']],
        [[$title => ['$in' => ['acme renewal', 'Globex']]], []],
        [[$title => ['$contains' => 'RENEW']], ['Acme Renewal']],
        [[$title => ['$starts_with' => 'acme']], ['Acme Renewal']],
        [[$title => ['$starts_with' => 'Renewal']], []],
        [[$title => ['$ends_with' => 'PILOT']], ['Globex Pilot']],
        [[$title => ['$ends_with' => 'Globex']], []],
        [[$title => ['$is_empty' => false]], ['Acme Renewal', 'Globex Pilot', 'Initech Upsell']],
        [[$title => ['$is_empty' => true]], []],
        [['created_at' => ['$eq' => '2026-06-15']], ['Globex Pilot']],
        [['created_at' => ['$gt' => '2026-06-15']], ['Initech Upsell']],
        [['created_at' => ['$gte' => '2026-06-15']], ['Globex Pilot', 'Initech Upsell']],
        [['created_at' => ['$lt' => '2026-06-15']], ['Acme Renewal']],
        [['created_at' => ['$lte' => '2026-06-15']], ['Acme Renewal', 'Globex Pilot']],
        [['created_at' => ['$eq' => '2026-06-15T12:00:00Z']], ['Globex Pilot']],
        [['created_at' => ['$gt' => '2026-06-15T12:00:00Z']], ['Initech Upsell']],
        [['created_at' => ['$gte' => '2026-06-15T12:00:00Z']], ['Globex Pilot', 'Initech Upsell']],
        [['created_at' => ['$lt' => '2026-06-15T12:00:00Z']], ['Acme Renewal']],
        [['created_at' => ['$lte' => '2026-06-15T12:00:00Z']], ['Acme Renewal', 'Globex Pilot']],
        [['created_at' => ['$gte' => '2026-06-15T13:00:00Z']], ['Initech Upsell']],
        [['created_at' => ['$lte' => '2026-06-15T11:00:00Z']], ['Acme Renewal']],
        [['created_at' => ['$gte' => '2026-03-10', '$lt' => '2026-09-20']], ['Acme Renewal', 'Globex Pilot']],
        [['created_at' => ['$is_empty' => true]], []],
        [['created_at' => ['$is_empty' => false]], ['Acme Renewal', 'Globex Pilot', 'Initech Upsell']],
        [['updated_at' => ['$eq' => '2026-06-16']], ['Globex Pilot']],
        [['updated_at' => ['$gt' => '2026-06-16']], ['Initech Upsell']],
        [['updated_at' => ['$gte' => '2026-06-16']], ['Globex Pilot', 'Initech Upsell']],
        [['updated_at' => ['$lt' => '2026-06-16']], ['Acme Renewal']],
        [['updated_at' => ['$lte' => '2026-06-16']], ['Acme Renewal', 'Globex Pilot']],
        [['updated_at' => ['$is_empty' => true]], []],
        [['creation_source' => ['$eq' => 'api']], ['Acme Renewal']],
        [['creation_source' => ['$in' => ['api', 'import']]], ['Acme Renewal', 'Initech Upsell']],
        [['creation_source' => ['$not_in' => ['api', 'import']]], ['Globex Pilot']],
        [['creation_source' => ['$is_empty' => true]], []],
        [['creation_source' => ['$is_empty' => false]], ['Acme Renewal', 'Globex Pilot', 'Initech Upsell']],
        [[$title => ['$contains' => 'e'], 'creation_source' => ['$not_in' => ['web']], 'created_at' => ['$gte' => '2026-04-01']], ['Initech Upsell']],
        [[$title => ['$is_empty' => false, '$eq' => 'Acme Renewal']], ['Acme Renewal']],
        [[$title => ['$contains' => 'Renewal', '$eq' => 'Globex Pilot']], []],
        [['creation_source' => ['$is_empty' => false, '$in' => ['web']]], ['Globex Pilot']],
        [['creation_source' => ['$in' => ['api', 'web'], '$not_in' => ['api']]], ['Globex Pilot']],
    ];
    $covered = [];

    foreach ($cases as [$filter]) {
        foreach ($filter as $name => $condition) {
            $covered[$name] = [...$covered[$name] ?? [], ...array_keys($condition)];
        }
    }

    foreach (EntityFilters::definitions(LIST_SURFACES[$route][0]) as $name => $definition) {
        if (in_array($definition->kind, [FilterKind::Text, FilterKind::DateTime, FilterKind::Enum], true)) {
            expect(array_values(array_unique($covered[$name] ?? [])))->toEqualCanonicalizing($definition->operators(), "no case runs every operator of {$name}");
        }
    }

    expectTitlesOnEverySurface($this, $this->user, $route, $cases);
})->with(array_keys(LIST_SURFACES));

it('counts a blank title as empty on the api and mcp', function (): void {
    unlinkedRecord($this->user, 'tasks', '');
    unlinkedRecord($this->user, 'tasks', 'Call Ana');

    expectTitlesOnEverySurface($this, $this->user, 'tasks', [
        [['title' => ['$is_empty' => true]], ['']],
        [['title' => ['$is_empty' => false]], ['Call Ana']],
        [['$not' => ['title' => ['$is_empty' => true]]], ['Call Ana']],
    ]);
});

it('reads a padded operand as its trimmed value on the api and mcp', function (): void {
    unlinkedRecord($this->user, 'companies', 'Acme');
    unlinkedRecord($this->user, 'companies', 'Globex');

    expectTitlesOnEverySurface($this, $this->user, 'companies', [
        [['name' => ['$eq' => ' Acme ']], ['Acme']],
        [['name' => ['$contains' => "lobe\t"]], ['Globex']],
        [['creation_source' => ['$in' => [' web ']], 'name' => ['$eq' => 'Acme']], ['Acme']],
    ]);
});

it('keeps a comma inside a text value that $in matches and refuses one comma string on the api and mcp', function (): void {
    $field = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'company', 'name' => 'Region', 'code' => 'region', 'type' => 'text']);
    unlinkedRecord($this->user, 'companies', 'Acme')->saveCustomAttributeValue($field, 'North');
    unlinkedRecord($this->user, 'companies', 'Globex')->saveCustomAttributeValue($field, 'South');
    unlinkedRecord($this->user, 'companies', 'Acme, Inc.')->saveCustomAttributeValue($field, 'North, East');
    unlinkedRecord($this->user, 'companies', 'Initech');

    expectTitlesOnEverySurface($this, $this->user, 'companies', [
        [['name' => ['$in' => ['Acme, Inc.', 'Globex']]], ['Acme, Inc.', 'Globex']],
        [['name' => ['$in' => 'Globex']], ['Globex']],
        [['custom_attributes' => ['region' => ['$in' => ['South', 'North, East']]]], ['Globex', 'Acme, Inc.']],
    ]);

    expectErrorOnEverySurface($this, $this->user, 'companies', ['name' => ['$in' => []]], 'filter.name.$in', 'must be an array of strings');
    expectErrorOnEverySurface($this, $this->user, 'companies', ['name' => ['$in' => 'Acme,Globex']], 'filter.name.$in', 'name $in must be a list such as ["Acme", "Globex"]');
    expectErrorOnEverySurface($this, $this->user, 'companies', ['custom_attributes' => ['region' => ['$in' => 'North, East']]], 'filter.custom_attributes.region.$in', 'region $in must be a list such as ["Acme", "Globex"]');
});

it('reads a wildcard character in a partial match as a plain character on the api and mcp', function (): void {
    unlinkedRecord($this->user, 'companies', 'Acme');
    unlinkedRecord($this->user, 'companies', '%off Promo');
    unlinkedRecord($this->user, 'companies', 'Back\\slash');

    expectTitlesOnEverySurface($this, $this->user, 'companies', [
        [['name' => ['$starts_with' => '%']], ['%off Promo']],
        [['name' => ['$ends_with' => 'm_']], []],
        [['name' => ['$contains' => 'c_e']], []],
        [['name' => ['$contains' => '\\']], ['Back\\slash']],
        [['name' => ['$starts_with' => '\\']], []],
    ]);
});

it('reads a wildcard character in a partial match on a custom text field as a plain character on the api and mcp', function (): void {
    $field = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'opportunity', 'name' => 'Probe', 'code' => 'probe', 'type' => 'text']);
    unlinkedRecord($this->user, 'opportunities', 'Plain')->saveCustomAttributeValue($field, 'Acme');
    unlinkedRecord($this->user, 'opportunities', 'Marked')->saveCustomAttributeValue($field, '%off\\promo');
    $on = fn (array $condition): array => ['custom_attributes' => ['probe' => $condition]];

    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        [$on(['$starts_with' => '%']), ['Marked']],
        [$on(['$ends_with' => 'm_']), []],
        [$on(['$ends_with' => '\\promo']), ['Marked']],
        [$on(['$contains' => '\\']), ['Marked']],
        [$on(['$starts_with' => '\\']), []],
    ]);
});

it('rejects a blank operand on the api and mcp', function (array $filter, string $key): void {
    unlinkedRecord($this->user, 'companies', 'Acme');

    expectErrorOnEverySurface($this, $this->user, 'companies', $filter, $key, 'must be a non-empty string, or use $is_empty for records without a value.');
})->with([
    'empty' => [['name' => ['$contains' => '']], 'filter.name.$contains'],
    'blank prefix' => [['name' => ['$starts_with' => '  ']], 'filter.name.$starts_with'],
    'blank suffix' => [['name' => ['$ends_with' => '']], 'filter.name.$ends_with'],
    'spaces' => [['name' => ['$eq' => '   ']], 'filter.name.$eq'],
]);

it('rejects a blank operand on a list custom attribute on the api and mcp', function (): void {
    unlinkedRecord($this->user, 'people', 'Ada');

    expectErrorOnEverySurface($this, $this->user, 'people', ['custom_attributes' => ['emails' => ['$contains' => '']]], 'filter.custom_attributes.emails.$contains', 'must be a non-empty string, or use $is_empty for records without a value.');
});

it('compares a partial operand as typed against the stored phone and link on the api and mcp', function (): void {
    foreach ([['Line', 'line', 'phone'], ['Site', 'site', 'link']] as [$name, $code, $type]) {
        resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'opportunity', 'name' => $name, 'code' => $code, 'type' => $type]);
    }
    $line = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'line');
    $site = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'site');
    $first = unlinkedRecord($this->user, 'opportunities', 'First');
    $first->saveCustomAttributeValue($line, '+14155550100');
    $first->saveCustomAttributeValue($site, 'https://acme.com/team');
    unlinkedRecord($this->user, 'opportunities', 'Second')->saveCustomAttributeValue($site, 'globex.com');
    unlinkedRecord($this->user, 'opportunities', 'Third')->saveCustomAttributeValue($site, 'https://umlaut.de/a"b\\c/straße');
    $on = fn (string $code, array $condition): array => ['custom_attributes' => [$code => $condition]];

    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        [$on('line', ['$contains' => '+1 415']), []],
        [$on('line', ['$contains' => '+1415']), ['First']],
        [$on('line', ['$contains' => '+1_15']), []],
        [$on('site', ['$starts_with' => 'acme']), []],
        [$on('site', ['$starts_with' => 'https://acme']), ['First']],
        [$on('site', ['$starts_with' => 'globex']), ['Second']],
        [$on('site', ['$contains' => '%']), []],
        [$on('site', ['$contains' => 'ACME.com/TEAM']), ['First']],
        [$on('site', ['$contains' => 'a"b']), ['Third']],
        [$on('site', ['$contains' => 'b\\c']), ['Third']],
        [$on('site', ['$contains' => 'b\\\\c']), []],
        [$on('site', ['$ends_with' => 'STRASSE']), []],
        [$on('site', ['$ends_with' => 'c/Straße']), ['Third']],
        [$on('site', ['$contains' => 'de']), ['Third']],
    ]);
});

it('rejects an operator a native field does not take on the api and mcp', function (string $route, string $name, string $operator, mixed $operand): void {
    $name = $name === 'title' ? LIST_SURFACES[$route][0]->titleColumn() : $name;

    expectErrorOnEverySurface($this, $this->user, $route, [$name => [$operator => $operand]], "filter.{$name}.{$operator}", "{$name} does not support {$operator}.");
})->with(array_keys(LIST_SURFACES))->with([
    'text $gt' => ['title', '$gt', 'a'],
    'text $not_in' => ['title', '$not_in', ['a']],
    'text $has_any' => ['title', '$has_any', ['a']],
    'date-time $contains' => ['created_at', '$contains', '2026'],
    'date-time $in' => ['updated_at', '$in', ['2026-01-01']],
    'enum $contains' => ['creation_source', '$contains', 'ap'],
    'enum $gt' => ['creation_source', '$gt', 'api'],
    'enum $has_any' => ['creation_source', '$has_any', ['api']],
]);

it('rejects a native operand of the wrong type on the api and mcp', function (array $filter, string $key, string $message): void {
    expectErrorOnEverySurface($this, $this->user, 'companies', $filter, $key, $message);
})->with([
    'text list' => [['name' => ['$eq' => ['a', 'b']]], 'filter.name.$eq', 'must be a non-empty string'],
    'date that is not a date' => [['created_at' => ['$gte' => 'soon']], 'filter.created_at.$gte', 'must be a date as YYYY-MM-DD or an ISO 8601 date-time'],
    'date-time with a space' => [['created_at' => ['$gte' => '2026-01-10 08:00:00']], 'filter.created_at.$gte', 'must be a date as YYYY-MM-DD or an ISO 8601 date-time'],
    'slashed date' => [['updated_at' => ['$lt' => '02/03/2026']], 'filter.updated_at.$lt', 'must be a date as YYYY-MM-DD or an ISO 8601 date-time'],
    'relative date' => [['created_at' => ['$eq' => 'tomorrow']], 'filter.created_at.$eq', 'must be a date as YYYY-MM-DD or an ISO 8601 date-time'],
    'emptiness that is not a boolean' => [['name' => ['$is_empty' => 'maybe']], 'filter.name.$is_empty', 'must be true or false'],
    'text given a list' => [['name' => ['Acme', 'Globex']], 'filter.name', '{"$eq": ...}'],
    'text given an empty object' => [['name' => []], 'filter.name', '{"$eq": ...}'],
    'operator of another kind' => [['name' => ['$gt' => 'a']], 'filter.name.$gt', 'Use $eq, $contains, $starts_with, $ends_with, $in, $is_empty.'],
    'enum $eq given a list' => [['creation_source' => ['$eq' => ['api', 'web']]], 'filter.creation_source.$eq', 'must be one of: web, sample, import, api, mcp, chat, mailbox'],
    'enum $eq given a comma list' => [['creation_source' => ['$eq' => 'api,web']], 'filter.creation_source.$eq', 'must be one of: web, sample, import, api, mcp, chat, mailbox'],
    'unknown enum value' => [['creation_source' => ['$eq' => 'fax']], 'filter.creation_source.$eq', 'fax is not one of: web, sample, import, api, mcp, chat, mailbox'],
    'unknown enum value in a list' => [['creation_source' => ['$in' => ['api', 'fax']]], 'filter.creation_source.$in', 'fax is not one of'],
]);

it('filters every relation of every entity alike on the api and mcp', function (string $route, string $relation, ?string $relatedRoute): void {
    $linked = unlinkedRecord($this->user, $route, 'Linked');
    $other = unlinkedRecord($this->user, $route, 'Other');
    $loose = unlinkedRecord($this->user, $route, 'Loose');

    if ($linked->{$relation}() instanceof BelongsTo) {
        collect([$linked, $other, $loose])->each(fn (Model $record): bool => $record->forceFill([$record->{$relation}()->getForeignKeyName() => null])->saveQuietly());
    }

    $first = $relatedRoute === null ? $this->user : unlinkedRecord($this->user, $relatedRoute, 'Related One');
    $second = $relatedRoute === null ? filterSurfaceMember($this->user) : unlinkedRecord($this->user, $relatedRoute, 'Related Two');
    linkOnRelation($linked, $relation, $first);
    linkOnRelation($other, $relation, $second);

    expectTitlesOnEverySurface($this, $this->user, $route, [
        [[$relation => ['$in' => [$first->getKey()]]], ['Linked']],
        [[$relation => ['$in' => [$first->getKey(), $second->getKey()]]], ['Linked', 'Other']],
        [[$relation => ['$in' => [strtoupper((string) $first->getKey())]]], ['Linked']],
        [[$relation => ['$not_in' => [strtoupper((string) $first->getKey())]]], ['Other', 'Loose']],
        [[$relation => ['$not_in' => [$first->getKey()]]], ['Other', 'Loose']],
        [[$relation => ['$not_in' => [$first->getKey(), $second->getKey()]]], ['Loose']],
        [[$relation => ['$is_empty' => true]], ['Loose']],
        [[$relation => ['$is_empty' => false]], ['Linked', 'Other']],
        [[$relation => ['$in' => [$first->getKey()], '$is_empty' => false]], ['Linked']],
        [[$relation => ['$in' => [$first->getKey()], '$not_in' => [$first->getKey()]]], []],
        [['$not' => [$relation => ['$in' => [$first->getKey()]]]], ['Other', 'Loose']],
        [['$or' => [[$relation => ['$in' => [$first->getKey()]]], [$relation => ['$is_empty' => true]]]], ['Linked', 'Loose']],
    ]);

    if ($relatedRoute === null) {
        return;
    }

    $relatedTitle = LIST_SURFACES[$relatedRoute][0]->titleColumn();

    expectTitlesOnEverySurface($this, $this->user, $route, [
        [[$relation => [$relatedTitle => ['$eq' => 'Related One']]], ['Linked']],
        [[$relation => [$relatedTitle => ['$contains' => 'related']]], ['Linked', 'Other']],
        [[$relation => [$relatedTitle => ['$eq' => 'Nobody']]], []],
        [[$relation => ['$in' => [$second->getKey()], $relatedTitle => ['$eq' => 'Related One']]], []],
        [[$relation => ['$or' => [[$relatedTitle => ['$eq' => 'Related One']], [$relatedTitle => ['$eq' => 'Related Two']]]]], ['Linked', 'Other']],
        [['$not' => [$relation => [$relatedTitle => ['$eq' => 'Related One']]]], ['Other', 'Loose']],
    ]);
})->with([
    'company people' => ['companies', 'people', 'people'],
    'company opportunities' => ['companies', 'opportunities', 'opportunities'],
    'company creator' => ['companies', 'creator', null],
    'company accountOwner' => ['companies', 'accountOwner', null],
    'people company' => ['people', 'company', 'companies'],
    'people creator' => ['people', 'creator', null],
    'opportunity company' => ['opportunities', 'company', 'companies'],
    'opportunity contact' => ['opportunities', 'contact', 'people'],
    'opportunity creator' => ['opportunities', 'creator', null],
    'opportunity tasks' => ['opportunities', 'tasks', 'tasks'],
    'opportunity notes' => ['opportunities', 'notes', 'notes'],
    'task companies' => ['tasks', 'companies', 'companies'],
    'task people' => ['tasks', 'people', 'people'],
    'task opportunities' => ['tasks', 'opportunities', 'opportunities'],
    'task creator' => ['tasks', 'creator', null],
    'task assignees' => ['tasks', 'assignees', null],
    'note companies' => ['notes', 'companies', 'companies'],
    'note people' => ['notes', 'people', 'people'],
    'note opportunities' => ['notes', 'opportunities', 'opportunities'],
    'note creator' => ['notes', 'creator', null],
]);

it('covers every relation the registry defines', function (): void {
    $defined = [];

    foreach (LIST_SURFACES as $route => [$entity]) {
        foreach (EntityFilters::definitions($entity) as $name => $definition) {
            if ($definition->operators() === ['$in', '$not_in', '$is_empty']) {
                $defined[] = "{$route}.{$name}";
            }
        }
    }

    expect($defined)->toEqualCanonicalizing([
        'companies.people', 'companies.opportunities', 'companies.creator', 'companies.accountOwner',
        'people.company', 'people.creator',
        'opportunities.company', 'opportunities.contact', 'opportunities.creator', 'opportunities.tasks', 'opportunities.notes',
        'tasks.companies', 'tasks.people', 'tasks.opportunities', 'tasks.creator', 'tasks.assignees',
        'notes.companies', 'notes.people', 'notes.opportunities', 'notes.creator',
    ]);
});

it('never reaches another workspace through a relation or a member id on the api and mcp', function (): void {
    $stranger = User::factory()->withPersonalWorkspace()->create();
    $foreignCompany = Company::factory()->recycle([$stranger, $stranger->personalWorkspace()])->create(['name' => 'Foreign Co']);
    People::factory()->recycle([$stranger, $stranger->personalWorkspace()])->create(['name' => 'Foreign Person', 'company_id' => $foreignCompany->id]);
    unlinkedRecord($this->user, 'people', 'Local Person');

    expectTitlesOnEverySurface($this, $this->user, 'people', [
        [['name' => ['$contains' => 'Person']], ['Local Person']],
        [['company' => ['$in' => [$foreignCompany->id]]], []],
        [['company' => ['name' => ['$eq' => 'Foreign Co']]], []],
        [['creator' => ['$in' => [$stranger->id]]], []],
        [['$not' => ['name' => ['$eq' => 'Nobody']]], ['Local Person']],
        [['$not' => ['company' => ['$in' => [$foreignCompany->id]]]], ['Local Person']],
    ]);
});

it('counts a member who left the workspace as no member on the api and mcp', function (): void {
    $departed = filterSurfaceMember($this->user);
    $staying = filterSurfaceMember($this->user);
    $task = fn (string $title, User $member): Model => tap(unlinkedRecord($this->user, 'tasks', $title), function (Model $task) use ($member): void {
        $task->forceFill(['creator_id' => $member->getKey()])->saveQuietly();
        $task->assignees()->attach($member);
    });
    $task('By Departed', $departed);
    $task('By Staying', $staying);
    $this->workspace->users()->detach($departed);

    expectTitlesOnEverySurface($this, $this->user, 'tasks', [
        [['creator' => ['$in' => [$departed->id]]], []],
        [['creator' => ['$in' => [$departed->id, $staying->id]]], ['By Staying']],
        [['creator' => ['$is_empty' => true]], ['By Departed']],
        [['creator' => ['$is_empty' => false]], ['By Staying']],
        [['creator' => ['$not_in' => [$staying->id]]], ['By Departed']],
        [['assignees' => ['$in' => [$departed->id]]], []],
        [['assignees' => ['$is_empty' => true]], ['By Departed']],
        [['assignees' => ['$not_in' => [$departed->id]]], ['By Departed', 'By Staying']],
    ]);
});

it('treats a missing, null or empty filter as no filter on the api and mcp', function (): void {
    unlinkedRecord($this->user, 'companies', 'Acme');
    unlinkedRecord($this->user, 'companies', 'Globex');

    $this->getJson('/api/v1/companies?filter=')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/companies')->assertOk()->assertJsonCount(2, 'data');
    $this->postJson('/api/v1/companies/query', ['filter' => null])->assertOk()->assertJsonCount(2, 'data');
    $this->postJson('/api/v1/companies/query', ['filter' => []])->assertOk()->assertJsonCount(2, 'data');
    $this->postJson('/api/v1/companies/query', ['filter' => ['custom_attributes' => []]])->assertOk()->assertJsonCount(2, 'data');
    RelaticleServer::actingAs($this->user)->tool(ListCompaniesTool::class, ['filter' => ['custom_attributes' => []]])->assertOk()->assertSee(['Acme', 'Globex']);
    RelaticleServer::actingAs($this->user)->tool(ListCompaniesTool::class, ['filter' => []])->assertOk()->assertSee(['Acme', 'Globex']);
    RelaticleServer::actingAs($this->user)->tool(ListCompaniesTool::class)->assertOk()->assertSee(['Acme', 'Globex']);
});

it('sorts and pages a filtered list alike on the api and mcp', function (): void {
    $acme = unlinkedRecord($this->user, 'companies', 'Acme');
    foreach (['Delta Corp', 'Alpha Corp', 'Charlie Corp', 'Bravo Corp'] as $name) {
        unlinkedRecord($this->user, 'people', $name, ['company_id' => $acme->id]);
    }
    unlinkedRecord($this->user, 'people', 'Zed');
    $filter = ['name' => ['$contains' => 'Corp']];

    foreach ([['name', 'asc', 1, ['Alpha Corp', 'Bravo Corp']], ['name', 'asc', 2, ['Charlie Corp', 'Delta Corp']], ['name', 'desc', 1, ['Delta Corp', 'Charlie Corp']]] as [$field, $direction, $page, $expected]) {
        $body = $this->postJson('/api/v1/people/query', ['filter' => $filter, 'sort' => ($direction === 'desc' ? '-' : '').$field, 'include' => 'company', 'per_page' => 2, 'page' => $page])->assertOk();

        expect($body->json('data.*.attributes.name'))->toBe($expected)
            ->and($body->json('meta.total'))->toBe(4)
            ->and($body->json('data.0.relationships.company.data.id'))->toBe($acme->id);

        RelaticleServer::actingAs($this->user)
            ->tool(ListPeopleTool::class, ['filter' => $filter, 'sort' => ['field' => $field, 'direction' => $direction], 'include' => ['company'], 'per_page' => 2, 'page' => $page])
            ->assertOk()
            ->assertStructuredContent(function (AssertableJson $json) use ($expected, $page, $acme): void {
                $content = $json->toArray();

                expect(array_column(array_column($content['items'], 'attributes'), 'name'))->toBe($expected)
                    ->and($content['total'])->toBe(4)
                    ->and($content['page'])->toBe($page)
                    ->and($content['per_page'])->toBe(2)
                    ->and($content['has_more'])->toBe($page === 1)
                    ->and($content['next_page'])->toBe($page === 1 ? 2 : null)
                    ->and($content['items'][0]['company']['id'])->toBe($acme->id);
                $json->etc();
            });
    }
});

it('follows two relation hops and keeps one related record per node on the api and mcp', function (): void {
    $acme = unlinkedRecord($this->user, 'companies', 'Acme');
    $globex = unlinkedRecord($this->user, 'companies', 'Globex');
    unlinkedRecord($this->user, 'people', 'Ana', ['company_id' => $acme->id]);
    unlinkedRecord($this->user, 'people', 'Bob', ['company_id' => $globex->id]);
    unlinkedRecord($this->user, 'people', 'Cy');
    unlinkedRecord($this->user, 'opportunities', 'Renewal', ['company_id' => $acme->id, 'creation_source' => CreationSource::API]);
    unlinkedRecord($this->user, 'opportunities', 'Pilot', ['company_id' => $acme->id, 'creation_source' => CreationSource::WEB]);
    unlinkedRecord($this->user, 'opportunities', 'Renewal Two', ['company_id' => $globex->id, 'creation_source' => CreationSource::WEB]);

    expectTitlesOnEverySurface($this, $this->user, 'people', [
        [['company' => ['opportunities' => ['name' => ['$eq' => 'Pilot']]]], ['Ana']],
        [['company' => ['opportunities' => ['name' => ['$contains' => 'Renewal']]]], ['Ana', 'Bob']],
        [['company' => ['opportunities' => ['name' => ['$contains' => 'Renewal'], 'creation_source' => ['$eq' => 'api']]]], ['Ana']],
        [['company' => ['opportunities' => ['name' => ['$eq' => 'Pilot'], 'creation_source' => ['$eq' => 'api']]]], []],
        [['company' => ['name' => ['$eq' => 'Globex'], 'opportunities' => ['$is_empty' => false]]], ['Bob']],
        [['$not' => ['company' => ['opportunities' => ['name' => ['$eq' => 'Pilot']]]]], ['Bob', 'Cy']],
    ]);
});

it('combines $and, $or and $not alike on the api and mcp', function (): void {
    unlinkedRecord($this->user, 'companies', 'Acme', ['creation_source' => CreationSource::API]);
    unlinkedRecord($this->user, 'companies', 'Globex', ['creation_source' => CreationSource::WEB]);
    unlinkedRecord($this->user, 'companies', 'Initech', ['creation_source' => CreationSource::IMPORT]);
    $api = ['creation_source' => ['$eq' => 'api']];
    $web = ['creation_source' => ['$eq' => 'web']];
    $named = fn (string $name): array => ['name' => ['$eq' => $name]];

    expectTitlesOnEverySurface($this, $this->user, 'companies', [
        [['$or' => [$api, $web]], ['Acme', 'Globex']],
        [['$or' => [$api]], ['Acme']],
        [['$and' => [$api, $named('Acme')]], ['Acme']],
        [['$and' => [$api, $named('Globex')]], []],
        [['$not' => $api], ['Globex', 'Initech']],
        [['$not' => ['$or' => [$api, $web]]], ['Initech']],
        [['$not' => ['$not' => $api]], ['Acme']],
        [['$and' => [['$or' => [$api, $web]], ['$or' => [$named('Globex'), $named('Initech')]]]], ['Globex']],
        [['$or' => [['$and' => [$api, $named('Acme')]], ['$and' => [$web, $named('Nobody')]]]], ['Acme']],
        [['$or' => [['$and' => [['$not' => $api]]], $named('Acme')]], ['Acme', 'Globex', 'Initech']],
        [['name' => ['$contains' => 'e'], '$or' => [$api, $web]], ['Acme', 'Globex']],
        [['name' => ['$contains' => 'e'], '$not' => $api], ['Globex', 'Initech']],
        [['$or' => [$api, $web], '$not' => $named('Acme')], ['Globex']],
    ]);
});

it('returns a record with an empty custom attribute under $not on the api and mcp', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage');
    $won = unlinkedRecord($this->user, 'opportunities', 'Won');
    $lost = unlinkedRecord($this->user, 'opportunities', 'Lost');
    unlinkedRecord($this->user, 'opportunities', 'Unstaged');
    $won->saveCustomAttributeValue($stage, (string) $stage->options()->where('name', 'Closed Won')->value('id'));
    $lost->saveCustomAttributeValue($stage, (string) $stage->options()->where('name', 'Closed Lost')->value('id'));
    $isWon = ['custom_attributes' => ['stage' => ['$eq' => 'Closed Won']]];

    expectTitlesOnEverySurface($this, $this->user, 'opportunities', [
        [$isWon, ['Won']],
        [['$not' => $isWon], ['Lost', 'Unstaged']],
        [['$or' => [$isWon, ['custom_attributes' => ['stage' => ['$is_empty' => true]]]]], ['Won', 'Unstaged']],
        [['$and' => [['$not' => $isWon], ['custom_attributes' => ['stage' => ['$is_empty' => false]]]]], ['Lost']],
    ]);
});

it('matches a custom attribute condition only against its own field on the api and mcp', function (): void {
    $create = fn (string $code, string $type): mixed => resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'company', 'name' => ucfirst($code), 'code' => $code, 'type' => $type]);
    [$motto, $slogan, $labels, $topics] = [$create('motto', 'text'), $create('slogan', 'text'), $create('labels', 'tags-input'), $create('topics', 'tags-input')];
    $own = unlinkedRecord($this->user, 'companies', 'Own Field');
    $other = unlinkedRecord($this->user, 'companies', 'Other Field');
    $own->saveCustomAttributeValue($motto, 'Ship it');
    $own->saveCustomAttributeValue($labels, ['vip']);
    $other->saveCustomAttributeValue($slogan, 'Ship it');
    $other->saveCustomAttributeValue($topics, ['vip']);

    expectTitlesOnEverySurface($this, $this->user, 'companies', [
        [['custom_attributes' => ['motto' => ['$eq' => 'Ship it']]], ['Own Field']],
        [['custom_attributes' => ['motto' => ['$contains' => 'ship']]], ['Own Field']],
        [['custom_attributes' => ['labels' => ['$has_any' => ['vip']]]], ['Own Field']],
        [['custom_attributes' => ['labels' => ['$has_none' => ['vip']]]], ['Other Field']],
        [['custom_attributes' => ['motto' => ['$eq' => 'Ship it'], 'topics' => ['$has_any' => ['vip']]]], []],
        [['custom_attributes' => ['motto' => ['$eq' => 'Ship it'], 'labels' => ['$has_any' => ['vip']]]], ['Own Field']],
    ]);
});
