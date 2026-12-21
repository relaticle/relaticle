<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\Company\ListCompaniesTool;
use App\Mcp\Tools\Note\ListNotesTool;
use App\Mcp\Tools\Opportunity\ListOpportunitiesTool;
use App\Mcp\Tools\People\ListPeopleTool;
use App\Mcp\Tools\Task\ListTasksTool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

const LIST_SURFACES = [
    'companies' => [CrmEntity::Company, ListCompaniesTool::class],
    'people' => [CrmEntity::People, ListPeopleTool::class],
    'opportunities' => [CrmEntity::Opportunity, ListOpportunitiesTool::class],
    'tasks' => [CrmEntity::Task, ListTasksTool::class],
    'notes' => [CrmEntity::Note, ListNotesTool::class],
];

const COMPARISON_OPERATORS = ['$eq', '$gt', '$gte', '$lt', '$lte', '$is_empty'];
const SINGLE_CHOICE_OPERATORS = ['$eq', '$in', '$not_in', '$is_empty'];
const LIST_OPERATORS = ['$has_any', '$has_none', '$is_empty'];
const LINK_OPERATORS = ['$has_any', '$has_none', '$contains', '$is_empty'];
const TEXT_LIST_OPERATORS = ['$has_any', '$has_none', '$contains', '$starts_with', '$ends_with', '$is_empty'];

const FILTER_OPERATORS_BY_TYPE = [
    'text' => ['$eq', '$contains', '$starts_with', '$ends_with', '$in', '$is_empty'],
    'number' => COMPARISON_OPERATORS,
    'currency' => COMPARISON_OPERATORS,
    'date' => COMPARISON_OPERATORS,
    'date-time' => COMPARISON_OPERATORS,
    'checkbox' => ['$eq', '$is_empty'],
    'toggle' => ['$eq', '$is_empty'],
    'select' => SINGLE_CHOICE_OPERATORS,
    'status' => SINGLE_CHOICE_OPERATORS,
    'radio' => SINGLE_CHOICE_OPERATORS,
    'toggle-buttons' => SINGLE_CHOICE_OPERATORS,
    'multi-select' => LIST_OPERATORS,
    'checkbox-list' => LIST_OPERATORS,
    'tags-input' => LIST_OPERATORS,
    'email' => TEXT_LIST_OPERATORS,
    'phone' => TEXT_LIST_OPERATORS,
    'link' => TEXT_LIST_OPERATORS,
    'domain' => TEXT_LIST_OPERATORS,
    'record' => LINK_OPERATORS,
    'relationship' => LINK_OPERATORS,
];

const EVERY_FILTER_OPERATOR = ['$eq', '$contains', '$starts_with', '$ends_with', '$gt', '$gte', '$lt', '$lte', '$in', '$not_in', '$has_any', '$has_none', '$is_empty'];

function surfaceQueryString(array $filter): string
{
    array_walk_recursive($filter, static function (mixed &$value): void {
        $value = is_bool($value) ? ($value ? 'true' : 'false') : $value;
    });

    return http_build_query(['filter' => $filter]);
}

function queryStringCarries(array $filter): bool
{
    parse_str(surfaceQueryString($filter), $parsed);
    array_walk_recursive($filter, static function (mixed &$value): void {
        $value = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    });

    return ($parsed['filter'] ?? null) === $filter;
}

function titlesOnEverySurface(TestCase $test, User $user, string $route, array $filter): array
{
    [$entity, $tool] = LIST_SURFACES[$route];
    $title = "attributes.{$entity->titleColumn()}";
    $sorted = static fn (array $rows): array => collect($rows)->pluck($title)->sort()->values()->all();
    $case = json_encode($filter);

    $viaBody = $sorted($test->postJson("/api/v1/{$route}/query", ['filter' => $filter])->assertOk()->json('data'));
    $viaTool = [];

    RelaticleServer::actingAs($user)
        ->tool($tool, ['filter' => $filter])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use (&$viaTool, $sorted): void {
            $viaTool = $sorted($json->toArray()['items']);
            $json->etc();
        });

    expect($viaTool)->toBe($viaBody, "mcp differs from the query body for {$case}");

    if (queryStringCarries($filter)) {
        $viaQuery = $sorted($test->getJson("/api/v1/{$route}?".surfaceQueryString($filter))->assertOk()->json('data'));

        expect($viaQuery)->toBe($viaBody, "the query string differs from the query body for {$case}");
    }

    return $viaBody;
}

function expectTitlesOnEverySurface(TestCase $test, User $user, string $route, array $cases): void
{
    foreach ($cases as [$filter, $expected]) {
        sort($expected);

        expect(titlesOnEverySurface($test, $user, $route, $filter))->toBe($expected, 'wrong records for '.json_encode($filter));
    }
}

function expectErrorOnEverySurface(TestCase $test, User $user, string $route, array $filter, string $key, string $message): void
{
    $test->postJson("/api/v1/{$route}/query", ['filter' => $filter])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$key => $message]);

    RelaticleServer::actingAs($user)
        ->tool(LIST_SURFACES[$route][1], ['filter' => $filter])
        ->assertHasErrors($key === 'filter' ? [$message] : [$message, "{$key}: "]);

    if (queryStringCarries($filter)) {
        $test->getJson("/api/v1/{$route}?".surfaceQueryString($filter))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$key => $message]);
    }
}

function unlinkedRecord(User $user, string $route, string $title, array $attributes = []): Model
{
    $entity = LIST_SURFACES[$route][0];
    $unlinked = match ($entity) {
        CrmEntity::Company => ['account_owner_id' => null],
        CrmEntity::People => ['company_id' => null],
        CrmEntity::Opportunity => ['company_id' => null, 'contact_id' => null],
        default => [],
    };

    return $entity->model()::factory()
        ->recycle([$user, $user->currentWorkspace])
        ->create([$entity->titleColumn() => $title, ...$unlinked, ...$attributes]);
}

function linkOnRelation(Model $record, string $relation, Model $related): void
{
    $link = $record->{$relation}();

    match (true) {
        $link instanceof BelongsTo => $record->forceFill([$link->getForeignKeyName() => $related->getKey()])->saveQuietly(),
        $link instanceof HasMany => $related->forceFill([$link->getForeignKeyName() => $record->getKey()])->saveQuietly(),
        default => $link->attach($related),
    };
}

function filterSurfaceMember(User $owner): User
{
    $member = User::factory()->create();
    $owner->currentWorkspace->users()->attach($member, ['role' => 'member']);

    return $member;
}
