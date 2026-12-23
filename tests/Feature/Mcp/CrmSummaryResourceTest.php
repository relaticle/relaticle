<?php

declare(strict_types=1);

use App\Mcp\Resources\CrmSummaryResource;
use App\Mcp\Servers\RelaticleServer;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Crm\CrmSummaryQuery;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use App\Support\CurrentWorkspace;
use Laravel\Sanctum\Sanctum;

mutates(
    OpportunityAggregatesQuery::class,
    CrmSummaryResource::class,
    CrmSummaryQuery::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

it('returns CRM summary with record counts', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->count(3)->create();
    People::factory()->recycle([$this->user, $this->workspace])->count(5)->create();
    Opportunity::factory()->recycle([$this->user, $this->workspace])->count(2)->create();

    $response = RelaticleServer::actingAs($this->user)
        ->resource(CrmSummaryResource::class);

    $response->assertOk()
        ->assertSee('"companies"')
        ->assertSee('"people"')
        ->assertSee('"opportunities"')
        ->assertSee('"tasks"')
        ->assertSee('"notes"');
});

it('counts missing tasks in the acting workspace without a bound workspace', function (): void {
    $opportunity = unlinkedRecord($this->user, 'opportunities', 'Rollout');
    linkOnRelation(unlinkedRecord($this->user, 'tasks', 'Call'), 'opportunities', $opportunity);
    $server = RelaticleServer::actingAs($this->user);
    resolve(CurrentWorkspace::class)->forget();

    $server->resource(CrmSummaryResource::class)->assertOk()
        ->assertSee('"open_count": 1')->assertSee('"open_without_open_task": 0');
});

it('includes opportunity pipeline breakdown', function (): void {
    $opp = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $stageField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->first();

    if ($stageField) {
        $opp->saveCustomAttributeValue($stageField, 'Proposal');
    }

    $response = RelaticleServer::actingAs($this->user)
        ->resource(CrmSummaryResource::class);

    $response->assertOk()
        ->assertSee('by_stage')
        ->assertSee('total_open_value');
});

it('includes task overdue and due this week counts', function (): void {
    Task::factory()->recycle([$this->user, $this->workspace])->create();

    $response = RelaticleServer::actingAs($this->user)
        ->resource(CrmSummaryResource::class);

    $response->assertOk()
        ->assertSee('"overdue"')
        ->assertSee('"due_this_week"');
});

it('keeps unstaged and orphaned-stage opportunities in separate pipeline buckets', function (): void {
    $stageField = opportunityField($this->workspace, 'stage');
    $amountField = opportunityField($this->workspace, 'amount');

    $unstaged = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'No Stage']);
    $unstaged->saveCustomAttributeValue($amountField, 1000);

    $orphaned = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Orphan Stage']);
    $orphaned->saveCustomAttributeValue($amountField, 2000);
    $orphaned->saveCustomAttributeValue($stageField, 'Proposal');

    $optionId = CustomAttributeValue::query()->withoutGlobalScopes()
        ->where('entity_id', $orphaned->getKey())
        ->where('custom_attribute_id', $stageField->getKey())
        ->value('string_value');

    CustomAttributeOption::query()->withoutGlobalScopes()->whereKey($optionId)->delete();

    $summary = app(CrmSummaryQuery::class)->get($this->user)['opportunities'];

    expect($summary['truncated'])->toBeFalse()
        ->and($summary['by_stage'])->toHaveCount(2)
        ->and($summary['by_stage']['Unspecified']['total_amount'])->toBe(1000.0)
        ->and($summary['by_stage']["Unknown stage ({$optionId})"]['total_amount'])->toBe(2000.0)
        ->and(array_sum(array_column($summary['by_stage'], 'total_amount')))
        ->toBe($summary['total_open_value'])
        ->and($summary['open_count'])->toBe(2);
});

it('never lets a client cache the summary', function (): void {
    Sanctum::actingAs($this->user, ['*']);

    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'resources/read',
        'params' => [
            'uri' => 'relaticle://summary/crm',
            '_meta' => [
                'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
                'io.modelcontextprotocol/clientCapabilities' => (object) [],
            ],
        ],
    ], [
        'MCP-Protocol-Version' => '2026-07-28',
        'Mcp-Method' => 'resources/read',
        'Mcp-Name' => 'relaticle://summary/crm',
    ])
        ->assertOk()
        ->assertJsonPath('result.ttlMs', 0);
});

it('offers the summary to both the user and the assistant', function (): void {
    Sanctum::actingAs($this->user, ['*']);

    $summary = collect($this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/list'])
        ->assertOk()
        ->json('result.resources'))
        ->firstWhere('uri', 'relaticle://summary/crm');

    expect($summary['annotations'])->toBe(['audience' => ['user', 'assistant'], 'priority' => 0.5]);
});

function opportunityField(Workspace $workspace, string $code): CustomAttribute
{
    return CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', $code)
        ->firstOrFail();
}
