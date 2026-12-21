<?php

declare(strict_types=1);

use App\Actions\Company\UpdateCompany;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Enums\WorkspaceRole;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\AggregateOpportunitiesTool;
use App\Mcp\Tools\BaseListTool;
use App\Mcp\Tools\BaseShowTool;
use App\Mcp\Tools\Company\GetCompanyTool;
use App\Mcp\Tools\Company\ListCompaniesTool;
use App\Mcp\Tools\GetCrmSchemaTool;
use App\Mcp\Tools\GetCrmSummaryTool;
use App\Mcp\Tools\ListActivityTool;
use App\Mcp\Tools\ListCustomAttributesTool;
use App\Mcp\Tools\Note\GetNoteTool;
use App\Mcp\Tools\Note\ListNotesTool;
use App\Mcp\Tools\Opportunity\ListOpportunitiesTool;
use App\Mcp\Tools\People\ListPeopleTool;
use App\Mcp\Tools\Task\ListTasksTool;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Queries\Crm\CrmSummaryQuery;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use App\Support\CanonicalRecordUrl;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\Fluent\AssertableJson;
use Relaticle\CustomAttributes\Enums\OptionCategory;

mutates(
    OpportunityAggregatesQuery::class,
    AggregateOpportunitiesTool::class,
    BaseListTool::class,
    BaseShowTool::class,
    CrmSummaryQuery::class,
    GetCrmSchemaTool::class,
    GetCrmSummaryTool::class,
    ListActivityTool::class,
    ListCompaniesTool::class,
    ListCustomAttributesTool::class,
    ListNotesTool::class,
    ListOpportunitiesTool::class,
    ListPeopleTool::class,
    ListTasksTool::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

it('returns the current active schema through a tool', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSchemaTool::class, ['entity_type' => 'people'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('entity', 'people')
            ->has('custom_attributes.emails')
            ->has('filterable_fields.name.operators')
            ->has('filterable_fields.company.entity')
            ->has('filterable_fields.types.email.sub_fields.domain')
            ->has('filterable_fields.custom_attributes.emails.type')
            ->has('relationships')
            ->etc());
});

it('lists inactive custom attributes and their option labels', function (): void {
    $field = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->with('options')
        ->firstOrFail();
    $field->update(['active' => false]);
    $option = $field->options->sortBy('sort_order')->firstOrFail();

    RelaticleServer::actingAs($this->user)
        ->tool(ListCustomAttributesTool::class, [
            'entity_type' => 'opportunity',
            'active' => false,
        ])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('items', 1)
            ->where('items.0.code', 'stage')
            ->where('items.0.active', false)
            ->where('items.0.required', false)
            ->where('items.0.options.0.id', $option->getKey())
            ->where('items.0.options.0.label', $option->name)
            ->where('has_more', false)
            ->where('next_page', null)
            ->etc());
});

it('aggregates opportunity counts and amount by company', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);
    $opportunities = Opportunity::factory()->count(2)->recycle([$this->user, $this->workspace])->create([
        'company_id' => $company->id,
    ]);
    $amount = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->firstOrFail();
    $stage = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->firstOrFail();
    $won = $stage->options()->withoutGlobalScopes()->where('name', 'Closed Won')->firstOrFail();
    $opportunities[0]->saveCustomAttributeValue($amount, 100);
    $opportunities[1]->saveCustomAttributeValue($amount, 200);
    $opportunities[1]->saveCustomAttributeValue($stage, $won->getKey());

    RelaticleServer::actingAs($this->user)
        ->tool(AggregateOpportunitiesTool::class, ['group_by' => 'company'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('group_by', 'company')
            ->where('rows.0.label', 'Acme')
            ->where('rows.0.count', 2)
            ->where('rows.0.total_amount', 300)
            ->where('total_count', 2)
            ->where('total_amount', 300)
            ->where('open_count', 1)
            ->where('open_amount', 100)
            ->where('won_amount', 200)
            ->where('lost_amount', 0)
            ->etc());
});

it('does not surface the name of another workspace company in the company aggregate', function (): void {
    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $foreignCompany = Company::factory()
        ->recycle([$otherUser, $otherUser->personalWorkspace()])
        ->create(['name' => 'Foreign Holdings']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create([
        'company_id' => $foreignCompany->id,
    ]);

    RelaticleServer::actingAs($this->user)
        ->tool(AggregateOpportunitiesTool::class, ['group_by' => 'company'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('rows.0.label', 'No Company')
            ->where('rows.0.count', 1)
            ->etc())
        ->assertDontSee('Foreign Holdings');
});

it('marks aggregates truncated only when more than one hundred groups exist', function (): void {
    $companies = Company::factory()
        ->count(100)
        ->recycle([$this->user, $this->workspace])
        ->create();

    foreach ($companies as $company) {
        Opportunity::factory()->recycle([$this->user, $this->workspace])->create([
            'company_id' => $company->getKey(),
        ]);
    }

    RelaticleServer::actingAs($this->user)
        ->tool(AggregateOpportunitiesTool::class, ['group_by' => 'company'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('rows', 100)
            ->where('total_count', 100)
            ->where('truncated', false)
            ->etc());

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create([
        'company_id' => $company->getKey(),
    ]);

    RelaticleServer::actingAs($this->user)
        ->tool(AggregateOpportunitiesTool::class, ['group_by' => 'company'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('rows', 100)
            ->where('total_count', 101)
            ->where('truncated', true)
            ->etc());
});

it('returns activity with complete saves and caller-timezone timestamps', function (): void {
    $this->user->update(['timezone' => 'Asia/Yerevan']);
    $company = Company::withoutEvents(fn (): Company => Company::factory()
        ->recycle([$this->user, $this->workspace])
        ->create(['name' => 'Before']));

    $this->actingAs($this->user);
    resolve(UpdateCompany::class)->execute($this->user, $company, ['name' => 'After']);

    RelaticleServer::actingAs($this->user)
        ->tool(ListActivityTool::class, [
            'record_type' => 'company',
            'record_id' => $company->id,
        ])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('items')
            ->where('items.0.record.id', $company->id)
            ->where('items.0.record.name', 'After')
            ->where('items.0.record.type', 'company')
            ->where('items.0.record.url', fn (string $url): bool => str_contains($url, (string) $company->getKey()))
            ->where('items.0.by', $this->user->name)
            ->where('items.0.event', 'updated')
            ->where('items.0.at', fn (string $at): bool => str_ends_with($at, '+04:00'))
            ->where('items.0.changes.0.field', 'Name')
            ->where('items.0.changes.0.old', 'Before')
            ->where('items.0.changes.0.new', 'After')
            ->has('total')
            ->where('has_more', false)
            ->where('next_page', null)
            ->etc());
});

it('names a change by a deleted account as a former member', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'admin']);
    $member->switchWorkspace($this->workspace);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Before']);

    $this->actingAs($member);
    resolve(UpdateCompany::class)->execute($member, $company, ['name' => 'After']);
    $member->delete();

    RelaticleServer::actingAs($this->user)
        ->tool(ListActivityTool::class, ['record_type' => 'company', 'record_id' => $company->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('items.0.event', 'updated')
            ->where('items.0.by', 'Former member')
            ->etc());
});

it('denies activity reads to an unverified user', function (): void {
    $unverifiedUser = User::factory()->withPersonalWorkspace()->unverified()->create();

    RelaticleServer::actingAs($unverifiedUser)
        ->tool(ListActivityTool::class)
        ->assertHasErrors(['permission']);
});

it('requires an activity record type when a record ID is provided', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListActivityTool::class, ['record_id' => '01K00000000000000000000000'])
        ->assertHasErrors(['record type']);
});

it('rejects page numbers that could overflow database offsets', function (string $toolClass): void {
    RelaticleServer::actingAs($this->user)
        ->tool($toolClass, ['page' => PHP_INT_MAX])
        ->assertHasErrors(['page']);
})->with([
    ListCompaniesTool::class,
    ListActivityTool::class,
    ListCustomAttributesTool::class,
]);

it('links every listed record to its page in the app', function (string $toolClass, string $modelClass, CrmEntity $entity): void {
    $record = $modelClass::factory()->recycle([$this->user, $this->workspace])->create();
    $url = resolve(CanonicalRecordUrl::class)->buildOrFail($entity, (string) $record->getKey(), $this->workspace);

    RelaticleServer::actingAs($this->user)
        ->tool($toolClass, ['filter' => ['created_at' => ['$gte' => $record->created_at->toDateString()]], 'per_page' => 25])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use ($record, $url): void {
            $listed = collect($json->toArray()['items'])->firstWhere('id', $record->getKey());

            expect($listed['url'] ?? null)->toBe($url);

            $json->etc();
        });
})->with([
    'company' => [ListCompaniesTool::class, Company::class, CrmEntity::Company],
    'person' => [ListPeopleTool::class, People::class, CrmEntity::People],
    'opportunity' => [ListOpportunitiesTool::class, Opportunity::class, CrmEntity::Opportunity],
    'task' => [ListTasksTool::class, Task::class, CrmEntity::Task],
    'note' => [ListNotesTool::class, Note::class, CrmEntity::Note],
]);

it('publishes one filter object and no flat filter params on every list tool', function (string $toolClass): void {
    $properties = resolve($toolClass)->toArray()['inputSchema']['properties'];

    expect(array_keys($properties))->toBe(['filter', 'sort', 'include', 'per_page', 'page']);
})->with([
    'companies' => ListCompaniesTool::class,
    'people' => ListPeopleTool::class,
    'opportunities' => ListOpportunitiesTool::class,
    'tasks' => ListTasksTool::class,
    'notes' => ListNotesTool::class,
]);

it('refuses a to-many relationship hidden behind a comma in one include', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $company->id, 'name' => 'Hidden Person']);

    RelaticleServer::actingAs($this->user)
        ->tool(ListCompaniesTool::class, ['include' => ['creator,people']])
        ->assertHasErrors(['Requested include(s) `creator,people` are not allowed.'])
        ->assertDontSee('Hidden Person');
});

it('names the replacement for an argument a list tool no longer takes', function (string $toolClass, string $argument, string $replacement): void {
    Company::factory()->recycle([$this->user, $this->workspace])->create();

    RelaticleServer::actingAs($this->user)
        ->tool($toolClass, [$argument => 'x'])
        ->assertHasErrors(["{$argument} was replaced. Use {$replacement}."]);
})->with([
    'search' => [ListCompaniesTool::class, 'search', 'name or title with $contains'],
    'created_after' => [ListPeopleTool::class, 'created_after', 'created_at with $gte'],
    'created_before' => [ListNotesTool::class, 'created_before', 'created_at with $lte'],
    'company_id' => [ListOpportunitiesTool::class, 'company_id', 'company (or companies) with $in'],
    'assignee_ids' => [ListTasksTool::class, 'assignee_ids', 'assignees with $in'],
    'custom_fields' => [ListPeopleTool::class, 'custom_fields', 'custom_attributes'],
]);

it('rejects an argument a list tool does not take instead of listing every record', function (string $toolClass, string $argument): void {
    RelaticleServer::actingAs($this->user)
        ->tool($toolClass, [$argument => true])
        ->assertHasErrors(["{$argument} is not accepted here"]);
})->with([
    'a filter name sent beside filter' => [ListTasksTool::class, 'assigned_to_me'],
    'creation_source beside filter' => [ListCompaniesTool::class, 'creation_source'],
    'a misspelled filter' => [ListCompaniesTool::class, 'filters'],
]);

it('names a registered tool as the source of the filter codes on every list tool', function (string $toolClass): void {
    $description = resolve($toolClass)->toArray()['inputSchema']['properties']['filter']['description'];
    $registeredNames = array_map(
        fn (string $registered): string => resolve($registered)->name(),
        new ReflectionClass(RelaticleServer::class)->getDefaultProperties()['tools'],
    );

    preg_match('/(\S+) lists those codes/', $description, $matches);

    expect($registeredNames)->toContain($matches[1] ?? null);
})->with([
    'companies' => ListCompaniesTool::class,
    'people' => ListPeopleTool::class,
    'opportunities' => ListOpportunitiesTool::class,
    'tasks' => ListTasksTool::class,
    'notes' => ListNotesTool::class,
]);

it('names the includes a list or get tool expands and how many linked records it returns', function (string $toolClass, string $include, string $cap): void {
    $description = resolve($toolClass)->toArray()['inputSchema']['properties']['include']['description'];

    expect($description)->toContain($include)->toContain($cap);
})->with([
    'list companies' => [ListCompaniesTool::class, 'people', 'at most 10 records per item'],
    'list tasks' => [ListTasksTool::class, 'assignees', 'at most 10 records per item'],
    'list notes' => [ListNotesTool::class, 'companies', 'at most 10 records per item'],
    'get note' => [GetNoteTool::class, 'opportunities', 'at most 25 records'],
    'get company' => [GetCompanyTool::class, 'peopleCount', 'at most 25 records'],
]);

it('names only registered tools inside a tool definition', function (): void {
    $tools = new ReflectionClass(RelaticleServer::class)->getDefaultProperties()['tools'];
    $registeredNames = array_map(fn (string $tool): string => resolve($tool)->name(), $tools);

    $named = collect($tools)
        ->flatMap(function (string $tool): array {
            preg_match_all('/\b(?:get|list|create|update|delete|attach|detach|aggregate)-[a-z]+(?:-[a-z]+)*/', (string) json_encode(resolve($tool)->toArray()), $matches);

            return $matches[0];
        })
        ->unique()
        ->values()
        ->all();

    expect(array_values(array_diff($named, $registeredNames)))->toBe([]);
});

it('rejects malformed list tool inputs before building the database query', function (string $toolClass, array $input, string $error): void {
    RelaticleServer::actingAs($this->user)
        ->tool($toolClass, $input)
        ->assertHasErrors([$error]);
})->with([
    'filter date operand' => [ListCompaniesTool::class, ['filter' => ['created_at' => ['$gte' => 'yesterday']]], 'created_at $gte must be a date as YYYY-MM-DD or an ISO 8601 date-time'],
    'filter creation source' => [ListCompaniesTool::class, ['filter' => ['creation_source' => ['$eq' => 'zapier']]], 'creation_source $eq: zapier is not one of'],
    'filter object' => [ListCompaniesTool::class, ['filter' => ['invalid']], 'filter field must be an object'],
    'filter operator object' => [ListCompaniesTool::class, ['filter' => ['name' => 'software']], 'name takes an operator object'],
    'sort object' => [ListCompaniesTool::class, ['sort' => 'name'], 'sort'],
    'sort field' => [ListCompaniesTool::class, ['sort' => ['direction' => 'asc']], 'field'],
    'sort direction' => [ListCompaniesTool::class, ['sort' => ['field' => 'name', 'direction' => 'sideways']], 'sort.direction'],
    'include list' => [ListCompaniesTool::class, ['include' => ['primary' => 'creator']], 'include'],
    'people relation ids' => [ListPeopleTool::class, ['filter' => ['company' => ['$in' => []]]], 'company $in must be a list of record IDs'],
    'people relation id' => [ListPeopleTool::class, ['filter' => ['company' => ['$in' => ['abc']]]], 'company $in: abc is not a record ID'],
    'opportunity stale days minimum' => [ListOpportunitiesTool::class, ['filter' => ['stale_days' => ['$gte' => 0]]], 'stale_days takes'],
    'opportunity stale days maximum' => [ListOpportunitiesTool::class, ['filter' => ['stale_days' => ['$gte' => 3651]]], 'stale_days takes'],
    'task assigned to me' => [ListTasksTool::class, ['filter' => ['assigned_to_me' => ['$eq' => 'maybe']]], 'assigned_to_me takes'],
    'task not assigned to me' => [ListTasksTool::class, ['filter' => ['assigned_to_me' => ['$eq' => false]]], 'assigned_to_me takes'],
    'task assignees' => [ListTasksTool::class, ['filter' => ['assignees' => ['$gte' => 'user-id']]], 'assignees takes $in, $not_in or $is_empty'],
    'note relation' => [ListNotesTool::class, ['filter' => ['companies' => ['$eq' => 'x']]], 'companies does not support $eq. Use $in, $not_in, $is_empty, or conditions on the related record'],
]);

it('computes task due status in the caller timezone', function (): void {
    $this->travelTo(Date::parse('2026-08-26 06:30:00 UTC'));
    $this->user->update(['timezone' => 'America/Los_Angeles']);
    $task = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $dueDate = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'due_date')
        ->firstOrFail();
    $task->saveCustomAttributeValue($dueDate, '2026-08-25 20:00:00');

    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSummaryTool::class)
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('as_of.date', '2026-08-25')
            ->where('as_of.timezone', 'America/Los_Angeles')
            ->where('tasks.overdue', 0)
            ->where('tasks.due_this_week', 1)
            ->etc());
});

it('reports each stage separately so a caller can decide what counts as won', function (): void {
    $stage = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->firstOrFail();
    $amount = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->firstOrFail();
    $closedWon = $stage->options()->withoutGlobalScopes()->where('name', 'Closed Won')->firstOrFail();
    $unwon = CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $stage->getKey(),
        'name' => 'Unwon',
        'sort_order' => 99,
    ]);
    $wonOpportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $unwonOpportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $wonOpportunity->saveCustomAttributeValue($stage, $closedWon->getKey());
    $wonOpportunity->saveCustomAttributeValue($amount, 100);
    $unwonOpportunity->saveCustomAttributeValue($stage, $unwon->getKey());
    $unwonOpportunity->saveCustomAttributeValue($amount, 500);

    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSummaryTool::class)
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('opportunities.open_count', 1)
            ->where('opportunities.total_open_value', 500)
            ->missing('opportunities.total_pipeline_value')
            ->where('opportunities.by_stage.Closed Won.total_amount', 100)
            ->where('opportunities.by_stage.Unwon.total_amount', 500)
            ->etc());

    $summary = resolve(CrmSummaryQuery::class)->get($this->user);

    expect($summary['opportunities']['total_won_value'])
        ->toBe($summary['opportunities']['by_stage']['Closed Won']['total_amount']);
});

it('reports open, won and lost value on the stage category, not the stage name', function (): void {
    $stage = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->firstOrFail();
    $amount = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->firstOrFail();

    $options = $stage->options()->withoutGlobalScopes()->get();
    $won = $options->firstWhere('name', 'Closed Won');
    $lost = $options->firstWhere('name', 'Closed Lost');
    $open = $options->firstWhere('name', 'Prospecting');

    $won->update(['name' => 'Signed']);
    $lost->update(['name' => 'Walked away']);

    foreach ([[$won, 100], [$lost, 30], [$open, 500]] as [$option, $value]) {
        $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
        $opportunity->saveCustomAttributeValue($stage, $option->getKey());
        $opportunity->saveCustomAttributeValue($amount, $value);
    }

    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSummaryTool::class)
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('opportunities.total_won_value', 100)
            ->where('opportunities.total_lost_value', 30)
            ->where('opportunities.open_count', 1)
            ->where('opportunities.total_open_value', 500)
            ->etc());
});

it('reports null for a value no stage option is categorised for', function (OptionCategory $unmarked, array $expected): void {
    $stage = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->firstOrFail();
    $amount = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->firstOrFail();
    $options = $stage->options()->withoutGlobalScopes()->get();

    CustomAttributeOption::query()->withoutGlobalScopes()
        ->where('custom_attribute_id', $stage->getKey())
        ->where('settings->category', $unmarked->value)
        ->update(['settings->category' => null]);

    foreach ([['Closed Won', 100], ['Closed Lost', 30]] as [$name, $value]) {
        $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
        $opportunity->saveCustomAttributeValue($stage, $options->firstWhere('name', $name)->getKey());
        $opportunity->saveCustomAttributeValue($amount, $value);
    }

    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSummaryTool::class)
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('opportunities.open_count', $expected['open_count'])
            ->where('opportunities.total_open_value', $expected['open'])
            ->where('opportunities.total_won_value', $expected['won'])
            ->where('opportunities.total_lost_value', $expected['lost'])
            ->etc());
})->with([
    'won' => [OptionCategory::Completed, ['open_count' => null, 'open' => null, 'won' => null, 'lost' => 30]],
    'lost' => [OptionCategory::Cancelled, ['open_count' => 1, 'open' => 30, 'won' => 100, 'lost' => null]],
]);

it('allows null in the output schema for every value an unmarked stage leaves unknown', function (string $output): void {
    $properties = resolve(AggregateOpportunitiesTool::class)->toArray()['outputSchema']['properties'];

    expect($properties[$output]['type'])->toContain('null');
})->with(['open_count', 'open_amount', 'won_amount', 'lost_amount']);

it('publishes the option category in the entity schema and the field listing', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSchemaTool::class, ['entity_type' => 'task'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('custom_attributes.status.options.2.label', 'Done')
            ->where('custom_attributes.status.options.2.category', 'completed')
            ->where('custom_attributes.priority.options.0.category', null)
            ->etc());

    RelaticleServer::actingAs($this->user)
        ->tool(ListCustomAttributesTool::class, ['entity_type' => 'task'])
        ->assertOk()
        ->assertSee('"category":"completed"');
});

it('keeps custom-attribute definition reads scoped to the current workspace', function (): void {
    $other = User::factory()->withPersonalWorkspace()->create();
    $otherField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $other->currentWorkspace->getKey())
        ->firstOrFail();

    RelaticleServer::actingAs($this->user)
        ->tool(ListCustomAttributesTool::class)
        ->assertOk()
        ->assertDontSee($otherField->id);
});

it('refuses the workspace-wide activity feed to a member without activity access', function (): void {
    $company = Company::factory()->for($this->workspace)->create();

    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);

    RelaticleServer::actingAs($member->fresh())
        ->tool(ListActivityTool::class, [])
        ->assertHasErrors();

    RelaticleServer::actingAs($member->fresh())
        ->tool(ListActivityTool::class, ['record_type' => 'company', 'record_id' => $company->id])
        ->assertOk();
});

it('names the channel of each change in the activity it returns', function (): void {
    $company = Company::withoutEvents(fn (): Company => Company::factory()
        ->recycle([$this->user, $this->workspace])
        ->create(['name' => 'Before']));

    $this->actingAs($this->user);
    CurrentSource::during(CreationSource::API, fn (): Company => resolve(UpdateCompany::class)->execute($this->user, $company, ['name' => 'After']));

    RelaticleServer::actingAs($this->user)
        ->tool(ListActivityTool::class, ['record_type' => 'company', 'record_id' => $company->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('items.0.source', 'api')
            ->etc());

    Activity::withoutGlobalScopes()->where('subject_id', $company->getKey())->update(['properties' => '{}']);

    RelaticleServer::actingAs($this->user)
        ->tool(ListActivityTool::class, ['record_type' => 'company', 'record_id' => $company->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('items.0.source', null)
            ->etc());
});

it('names every known channel and null in its description', function (): void {
    $description = resolve(ListActivityTool::class)->description();

    foreach (CreationSource::values() as $value) {
        expect($description)->toContain($value);
    }

    expect($description)->toContain('null');
});

it('returns an excerpt of a long rich text change, not the whole body', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);
    $body = '<p>'.str_repeat('a renewal note that keeps going. ', 200).'</p><p>closing words</p>';

    Activity::withoutGlobalScopes()->where('subject_id', $company->getKey())->delete();
    Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'attribute_changes' => ['attributes' => ['name' => str_repeat('n', 600)], 'old' => ['name' => 'Acme']],
        'properties' => ['custom_attribute_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => '<p>Draft</p>', 'label' => '<p>Draft</p>'],
            'new' => ['value' => $body, 'label' => $body],
        ]]],
    ]);

    RelaticleServer::actingAs($this->user)
        ->tool(ListActivityTool::class, ['record_type' => 'company', 'record_id' => $company->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('items.0.changes.0.field', 'Name')
            ->where('items.0.changes.0.new', fn (string $new): bool => str_ends_with($new, '(shortened)'))
            ->where('items.0.changes.1.field', 'Description')
            ->where('items.0.changes.1.old', 'Draft')
            ->where('items.0.changes.1.new', fn (string $new): bool => str_ends_with($new, '(shortened)') && mb_strlen($new) < 600)
            ->etc());
});
