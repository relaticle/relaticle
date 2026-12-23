<?php

declare(strict_types=1);

use App\Mcp\Resources\CrmSummaryResource;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\AggregateOpportunitiesTool;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Crm\CrmSummaryQuery;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;
use Tests\Helpers\WorkspaceCustomAttribute;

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

it('reads pending edits without sharing a rolled back summary', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $amount = opportunityField($this->workspace, 'amount');
    $opportunity->saveCustomAttributeValue($amount, 12.75);
    $server = RelaticleServer::actingAs($this->user);
    DB::statement('SET CONSTRAINTS flush_opportunity_summary IMMEDIATE');
    DB::statement('SET CONSTRAINTS flush_opportunity_summary DEFERRED');

    DB::beginTransaction();
    try {
        $opportunity->saveCustomAttributeValue($amount, 23.25);
        $server->resource(CrmSummaryResource::class)->assertOk()->assertSee('"total_open_value": 23.25');
    } finally {
        DB::rollBack();
    }

    $server->resource(CrmSummaryResource::class)->assertOk()->assertSee('"total_open_value": 12.75');
});

it('reads the uncached counts and pipeline in one database snapshot', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $opportunity->saveCustomAttributeValue(opportunityField($this->workspace, 'amount'), 12.75);
    $server = RelaticleServer::actingAs($this->user);
    $server->resource(CrmSummaryResource::class)->assertOk();
    $this->travel(61)->seconds();
    $opportunity->saveCustomAttributeValue(opportunityField($this->workspace, 'amount'), 23.25);
    DB::statement('SET CONSTRAINTS flush_opportunity_summary IMMEDIATE');

    DB::enableQueryLog();
    $server->resource(CrmSummaryResource::class)->assertOk()->assertSee('"total_open_value": 23.25');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1);
});

it('returns live totals if a stored opportunity is missing', function (): void {
    [$first, $second] = Opportunity::factory()->count(2)->recycle([$this->user, $this->workspace])->create();
    $amount = opportunityField($this->workspace, 'amount');
    $first->saveCustomAttributeValue($amount, 45.5);
    $second->saveCustomAttributeValue($amount, 120);
    DB::statement('SET CONSTRAINTS flush_opportunity_summary IMMEDIATE');
    DB::table('opportunity_summary_facts')->where('opportunity_id', $first->id)->delete();

    RelaticleServer::actingAs($this->user)->resource(CrmSummaryResource::class)->assertOk()
        ->assertSee('"open_count": 2')->assertSee('"total_open_value": 165.5');
});

it('follows both ends of moves, status changes, clears and restores after the summary expires', function (): void {
    $this->travelTo('2026-12-01 10:00:00');
    [$open, $won] = Opportunity::factory()->count(2)->recycle([$this->user, $this->workspace])->create();
    $stage = opportunityField($this->workspace, 'stage');
    $won->saveCustomAttributeValue($stage, $stage->options()->withoutGlobalScopes()->where('name', 'Closed Won')->firstOrFail()->id);
    $task = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $note = Note::factory()->recycle([$this->user, $this->workspace])->create();
    $status = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'status');
    $done = $status->options()->withoutGlobalScopes()->where('name', 'Done')->firstOrFail();
    $check = function (int $count, int $noTask, int $noActivity): void {
        DB::statement('SET CONSTRAINTS flush_opportunity_summary IMMEDIATE');
        DB::statement('SET CONSTRAINTS flush_opportunity_summary DEFERRED');
        $this->travel(61)->seconds();
        RelaticleServer::actingAs($this->user)->resource(CrmSummaryResource::class)->assertOk()
            ->assertSee('"open_count": '.$count)
            ->assertSee('"open_without_open_task": '.$noTask)
            ->assertSee('"open_without_tasks_or_notes": '.$noActivity);
    };

    $task->opportunities()->attach($open);
    $check(1, 0, 0);
    $task->opportunities()->sync([$won->id]);
    expect(DB::table('opportunity_summary_facts')->where('workspace_id', $this->workspace->id)
        ->whereRaw('cardinality(task_statuses) = 1')->soleValue('opportunity_id'))->toBe($open->id);
    RelaticleServer::actingAs($this->user)->resource(CrmSummaryResource::class)->assertOk()
        ->assertSee('"open_without_open_task": 1');
    $check(1, 1, 1);
    $won->saveCustomAttributeValue($stage, null);
    $check(2, 1, 1);
    $task->saveCustomAttributeValue($status, $done->id);
    $check(2, 2, 1);
    CustomAttributeOption::query()->withoutGlobalScopes()->whereKey($done)->update(['settings->category' => 'started']);
    $check(2, 1, 1);
    $task->delete();
    $check(2, 2, 2);
    $task->restore();
    $note->opportunities()->attach($open);
    $check(2, 1, 0);
    $note->delete();
    $check(2, 1, 1);
    $note->restore();
    $check(2, 1, 0);
    $note->opportunities()->detach($open);
    $won->delete();
    $check(1, 1, 1);
    $won->restore();
    $check(2, 1, 1);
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

it('keeps an unnamed stage distinct from a deleted stage in both reports', function (): void {
    $stage = opportunityField($this->workspace, 'stage');
    $option = $stage->options()->withoutGlobalScopes()->firstOrFail();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $opportunity->saveCustomAttributeValue($stage, $option->id);
    $option->update(['name' => null]);

    $server = RelaticleServer::actingAs($this->user);
    $server->resource(CrmSummaryResource::class)->assertOk()->assertSee('"": {');
    $server->tool(AggregateOpportunitiesTool::class, ['group_by' => 'stage'])->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json->where('rows.0.label', '')->etc());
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
