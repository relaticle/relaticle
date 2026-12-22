<?php

declare(strict_types=1);

use App\Actions\Opportunity\CreateOpportunity;
use App\Actions\Task\CreateTask;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Tools\AggregateCrmTool;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(AggregateCrmTool::class, OpportunityAggregatesQuery::class);

function resolveTaskOptionId(string $workspaceId, string $code, string $label): string
{
    $field = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $workspaceId)
        ->where('entity_type', 'task')
        ->where('code', $code)
        ->with('options')
        ->firstOrFail();

    return (string) $field->options->firstWhere('name', $label)->getKey();
}

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    Auth::guard('web')->setUser($this->user);
    TenantContextService::setTenantId($this->workspace->getKey());
});

afterEach(function (): void {
    TenantContextService::setTenantId(null);
});

it('groups opportunities by stage with correct count and total_amount', function (): void {
    $createOpportunity = resolve(CreateOpportunity::class);

    // Resolve stage field and its first two options
    $stageField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->with('options')
        ->firstOrFail();

    $stageOptions = $stageField->options;
    $stage1Option = $stageOptions->first();
    $stage2Option = $stageOptions->skip(1)->first();

    // Create 2 opportunities in stage 1 (amounts: 1000 + 2500 = 3500)
    // Pass option ID (ULID) directly; CreateOpportunity stores the raw string_value
    $createOpportunity->execute($this->user, [
        'name' => 'Deal Alpha',
        'custom_attributes' => [
            'stage' => (string) $stage1Option->getKey(),
            'amount' => 1000,
        ],
    ]);
    $createOpportunity->execute($this->user, [
        'name' => 'Deal Beta',
        'custom_attributes' => [
            'stage' => (string) $stage1Option->getKey(),
            'amount' => 2500,
        ],
    ]);

    // Create 1 opportunity in stage 2 (amount: 500)
    $createOpportunity->execute($this->user, [
        'name' => 'Deal Gamma',
        'custom_attributes' => [
            'stage' => (string) $stage2Option->getKey(),
            'amount' => 500,
        ],
    ]);

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'stage']));

    $data = json_decode($response, true);
    expect($data)->toBeArray()
        ->and($data['group_by'])->toBe('stage')
        ->and($data['total_count'])->toBe(3)
        ->and((float) $data['total_amount'])->toBe(4000.0);

    // Find stage 1 and stage 2 rows
    $rowsByLabel = collect($data['rows'])->keyBy('label');

    expect($rowsByLabel->has($stage1Option->name))->toBeTrue()
        ->and($rowsByLabel->has($stage2Option->name))->toBeTrue();

    $stage1Row = $rowsByLabel->get($stage1Option->name);
    $stage2Row = $rowsByLabel->get($stage2Option->name);

    expect($stage1Row['count'])->toBe(2)
        ->and((float) $stage1Row['total_amount'])->toBe(3500.0)
        ->and($stage2Row['count'])->toBe(1)
        ->and((float) $stage2Row['total_amount'])->toBe(500.0);
});

it('groups opportunities by company with correct aggregation', function (): void {
    $createOpportunity = resolve(CreateOpportunity::class);

    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Corp']);

    $createOpportunity->execute($this->user, [
        'name' => 'Deal 1',
        'company_id' => (string) $company->getKey(),
        'custom_attributes' => ['amount' => 3000],
    ]);
    $createOpportunity->execute($this->user, [
        'name' => 'Deal 2',
        'company_id' => (string) $company->getKey(),
        'custom_attributes' => ['amount' => 2000],
    ]);
    $createOpportunity->execute($this->user, [
        'name' => 'No company deal',
        'custom_attributes' => ['amount' => 100],
    ]);

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'company']));

    $data = json_decode($response, true);
    expect($data)->toBeArray()
        ->and($data['group_by'])->toBe('company')
        ->and($data['total_count'])->toBe(3)
        ->and((float) $data['total_amount'])->toBe(5100.0);

    $rowsByLabel = collect($data['rows'])->keyBy('label');
    expect($rowsByLabel->has('Acme Corp'))->toBeTrue();

    $acmeRow = $rowsByLabel->get('Acme Corp');
    expect($acmeRow['count'])->toBe(2)
        ->and((float) $acmeRow['total_amount'])->toBe(5000.0);
});

it('applies date_from filter correctly', function (): void {
    $createOpportunity = resolve(CreateOpportunity::class);

    $this->travelTo(now()->subDays(10));
    $createOpportunity->execute($this->user, [
        'name' => 'Old Deal',
        'custom_attributes' => ['amount' => 999],
    ]);

    $this->travelBack();
    $createOpportunity->execute($this->user, [
        'name' => 'New Deal',
        'custom_attributes' => ['amount' => 1000],
    ]);

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request([
        'group_by' => 'company',
        'date_from' => now()->subDays(1)->toDateString(),
    ]));

    $data = json_decode($response, true);
    expect($data['total_count'])->toBe(1)
        ->and((float) $data['total_amount'])->toBe(1000.0);
});

it('separates open deals from won and lost ones inside the date range', function (string $groupBy): void {
    $createOpportunity = resolve(CreateOpportunity::class);
    $stageIds = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->with('options')
        ->firstOrFail()
        ->options
        ->pluck('id', 'name');
    $createDeal = fn (string $name, ?string $stage, int $amount): Opportunity => $createOpportunity->execute($this->user, [
        'name' => $name,
        'custom_attributes' => ['amount' => $amount, ...($stage === null ? [] : ['stage' => (string) $stageIds[$stage]])],
    ]);

    $this->travelTo('2026-11-02 10:00:00');
    $createDeal('Old open', 'Prospecting', 7000);
    $createDeal('Old won', 'Closed Won', 9000);

    $this->travelTo('2026-11-13 10:00:00');
    $createDeal('Open', 'Prospecting', 500);
    $createDeal('No stage', null, 40);
    $createDeal('Won', 'Closed Won', 100);
    $createDeal('Lost', 'Closed Lost', 30);

    $this->travelTo('2026-11-14 00:00:00');
    $createDeal('Later', 'Prospecting', 8000);

    $data = json_decode((string) resolve(AggregateCrmTool::class)->handle(new Request([
        'group_by' => $groupBy,
        'date_from' => '2026-11-10',
        'date_to' => '2026-11-13',
    ])), true);

    expect($data)->toMatchArray([
        'total_count' => 4,
        'total_amount' => 670,
        'open_count' => 2,
        'open_amount' => 540,
        'won_amount' => 100,
        'lost_amount' => 30,
    ]);
})->with(['stage', 'company']);

it('leaves out what a switched-off attribute cannot answer', function (string $code, ?int $openCount): void {
    CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', $code)
        ->firstOrFail()
        ->update(['active' => false]);
    Opportunity::factory()->for($this->workspace)->create();

    $data = json_decode((string) resolve(AggregateCrmTool::class)->handle(new Request(['group_by' => 'stage'])), true);

    expect(Arr::only($data, ['total_count', 'open_count', 'open_amount', 'won_amount', 'lost_amount']))->toBe([
        'total_count' => 1,
        'open_count' => $openCount,
        'open_amount' => null,
        'won_amount' => null,
        'lost_amount' => null,
    ]);
})->with([
    'amount' => ['amount', 1],
    'stage' => ['stage', null],
]);

it('counts every deal when the stages exceed the row cap', function (): void {
    $stage = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->firstOrFail();
    Opportunity::factory()->count(101)->for($this->workspace)->create()
        ->each(fn (Opportunity $opportunity) => $opportunity->saveCustomAttributeValue($stage, (string) Str::ulid()));

    $data = json_decode((string) resolve(AggregateCrmTool::class)->handle(new Request(['group_by' => 'stage'])), true);

    expect($data)
        ->toMatchArray(['total_count' => 101, 'open_count' => 101, 'truncated' => true])
        ->and($data['rows'])->toHaveCount(100);
});

it('reports accurate grand totals when company groups exceed the row cap', function (): void {
    Company::factory()->count(101)->for($this->workspace)->create()->each(function (Company $company): void {
        Opportunity::factory()->for($this->workspace)->create(['company_id' => $company->getKey()]);
    });

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'company']));

    $data = json_decode($response, true);

    expect($data['total_count'])->toBe(101)
        ->and($data['rows'])->toHaveCount(100)
        ->and($data['truncated'])->toBeTrue();
});

it('leaves out deleted records and keeps companies that share a name apart', function (): void {
    [$first, $second] = Company::factory()->count(2)->for($this->workspace)->create(['name' => 'Acme'])->all();
    $deleted = Company::factory()->for($this->workspace)->create(['name' => 'Gone', 'deleted_at' => now()]);

    foreach ([$first, $second, $deleted] as $company) {
        Opportunity::factory()->for($this->workspace)->create(['company_id' => $company->getKey()]);
    }
    Opportunity::factory()->for($this->workspace)->create(['company_id' => $first->getKey(), 'deleted_at' => now()]);

    $data = json_decode((string) resolve(AggregateCrmTool::class)->handle(new Request(['group_by' => 'company'])), true);

    expect($data['total_count'])->toBe(3)
        ->and(array_column($data['rows'], 'count'))->toBe([1, 1, 1])
        ->and(array_column($data['rows'], 'label'))->toEqualCanonicalizing(['Acme', 'Acme', 'No Company']);
});

it('returns an error for invalid group_by value', function (): void {
    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'invalid']));

    $data = json_decode($response, true);
    expect($data)->toBeArray()
        ->and($data)->toHaveKey('error');
});

it('returns grand total of zero when no opportunities exist', function (): void {
    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'stage']));

    $data = json_decode($response, true);
    expect($data['total_count'])->toBe(0)
        ->and((float) $data['total_amount'])->toBe(0.0);
});

it('respects tenant scope and does not leak cross-tenant data', function (): void {
    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $otherWorkspace = $otherUser->currentWorkspace;

    TenantContextService::setTenantId($otherWorkspace->getKey());
    Auth::guard('web')->setUser($otherUser);
    resolve(CreateOpportunity::class)->execute($otherUser, [
        'name' => 'Other Workspace Deal',
        'custom_attributes' => ['amount' => 99999],
    ]);

    TenantContextService::setTenantId($this->workspace->getKey());
    Auth::guard('web')->setUser($this->user);

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'company']));

    $data = json_decode($response, true);
    expect($data['total_count'])->toBe(0)
        ->and((float) $data['total_amount'])->toBe(0.0);
});

it('aggregates people per company', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    People::factory()->count(3)->for($this->workspace)->create(['company_id' => $acme->getKey()]);
    People::factory()->for($this->workspace)->create(['company_id' => null]);

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'people_per_company']));

    $data = json_decode($response, true);
    $rows = collect($data['rows']);

    expect($data['group_by'])->toBe('people_per_company')
        ->and($data)->not->toHaveKey('total_amount')
        ->and($rows->firstWhere('label', 'Acme')['count'])->toBe(3)
        ->and($rows->firstWhere('label', 'No company')['count'])->toBe(1)
        ->and($data['total_count'])->toBe(4)
        ->and($data['truncated'])->toBeFalse();
});

it('reports a company with no contacts as a zero row', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    Company::factory()->for($this->workspace)->create(['name' => 'Empty Co']);
    People::factory()->count(2)->for($this->workspace)->create(['company_id' => $acme->getKey()]);

    $tool = resolve(AggregateCrmTool::class);
    $data = json_decode($tool->handle(new Request(['group_by' => 'people_per_company'])), true);
    $rows = collect($data['rows']);

    expect($rows->firstWhere('label', 'Empty Co')['count'])->toBe(0)
        ->and($rows->firstWhere('label', 'Acme')['count'])->toBe(2)
        ->and($data['total_count'])->toBe(2);
});

it('keeps same-named companies as separate people_per_company rows', function (): void {
    $first = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $second = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    People::factory()->count(3)->for($this->workspace)->create(['company_id' => $first->getKey()]);
    People::factory()->for($this->workspace)->create(['company_id' => $second->getKey()]);

    $tool = resolve(AggregateCrmTool::class);
    $data = json_decode($tool->handle(new Request(['group_by' => 'people_per_company'])), true);

    $acmeRows = collect($data['rows'])->where('label', 'Acme')->values();

    expect($acmeRows)->toHaveCount(2)
        ->and($acmeRows->pluck('count')->sort()->values()->all())->toBe([1, 3])
        ->and($data['total_count'])->toBe(4);
});

it('does not leak another workspace\'s people into people_per_company counts', function (): void {
    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $otherWorkspace = $otherUser->currentWorkspace;
    $otherCompany = Company::factory()->for($otherWorkspace)->create(['name' => 'Other Co']);
    People::factory()->count(5)->for($otherWorkspace)->create(['company_id' => $otherCompany->getKey()]);

    People::factory()->for($this->workspace)->create(['company_id' => null]);

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'people_per_company']));

    $data = json_decode($response, true);
    $rows = collect($data['rows']);

    expect($data['total_count'])->toBe(1)
        ->and($rows->firstWhere('label', 'Other Co'))->toBeNull();
});

it('aggregates tasks by status option label', function (): void {
    $todoId = resolveTaskOptionId((string) $this->workspace->getKey(), 'status', 'To do');
    $doneId = resolveTaskOptionId((string) $this->workspace->getKey(), 'status', 'Done');

    resolve(CreateTask::class)->execute($this->user, [
        'title' => 'Task 1',
        'custom_attributes' => ['status' => $todoId],
    ]);
    resolve(CreateTask::class)->execute($this->user, [
        'title' => 'Task 2',
        'custom_attributes' => ['status' => $todoId],
    ]);
    resolve(CreateTask::class)->execute($this->user, [
        'title' => 'Task 3',
        'custom_attributes' => ['status' => $doneId],
    ]);

    // A task with other custom attributes set but status left unset must still land in "Unset".
    resolve(CreateTask::class)->execute($this->user, [
        'title' => 'Task 4',
        'custom_attributes' => ['priority' => resolveTaskOptionId((string) $this->workspace->getKey(), 'priority', 'High')],
    ]);

    // A task with no custom_attributes payload at all must also land in "Unset".
    Task::factory()->for($this->workspace)->create(['title' => 'Task 5']);

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'task_status']));

    $data = json_decode($response, true);
    $rows = collect($data['rows']);

    expect($data['group_by'])->toBe('task_status')
        ->and($data)->not->toHaveKey('total_amount')
        ->and($rows->pluck('label'))->toContain('To do')
        ->and($rows->firstWhere('label', 'To do')['count'])->toBe(2)
        ->and($rows->firstWhere('label', 'Done')['count'])->toBe(1)
        ->and($rows->firstWhere('label', 'Unset')['count'])->toBe(2)
        ->and($data['total_count'])->toBe(5)
        ->and($data['truncated'])->toBeFalse();
});

it('refuses task_status when the status field is inactive instead of counting every task as unset', function (): void {
    resolve(CreateTask::class)->execute($this->user, [
        'title' => 'Task 1',
        'custom_attributes' => ['status' => resolveTaskOptionId((string) $this->workspace->getKey(), 'status', 'To do')],
    ]);

    CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'status')
        ->update(['active' => false]);

    $tool = resolve(AggregateCrmTool::class);
    $data = json_decode($tool->handle(new Request(['group_by' => 'task_status'])), true);

    expect($data)->toHaveKey('error')
        ->and($data['error'])->toContain('status')
        ->and($data)->not->toHaveKey('rows');
});

it('aggregates tasks by priority option label', function (): void {
    $highId = resolveTaskOptionId((string) $this->workspace->getKey(), 'priority', 'High');
    $lowId = resolveTaskOptionId((string) $this->workspace->getKey(), 'priority', 'Low');

    resolve(CreateTask::class)->execute($this->user, [
        'title' => 'Urgent task',
        'custom_attributes' => ['priority' => $highId],
    ]);
    resolve(CreateTask::class)->execute($this->user, [
        'title' => 'Low priority task',
        'custom_attributes' => ['priority' => $lowId],
    ]);
    Task::factory()->for($this->workspace)->create(['title' => 'No priority task']);

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'task_priority']));

    $data = json_decode($response, true);
    $rows = collect($data['rows']);

    expect($data['group_by'])->toBe('task_priority')
        ->and($rows->firstWhere('label', 'High')['count'])->toBe(1)
        ->and($rows->firstWhere('label', 'Low')['count'])->toBe(1)
        ->and($rows->firstWhere('label', 'Unset')['count'])->toBe(1)
        ->and($data['total_count'])->toBe(3);
});

it('does not leak another workspace\'s tasks into task_status counts', function (): void {
    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $otherWorkspace = $otherUser->currentWorkspace;

    Auth::guard('web')->setUser($otherUser);
    TenantContextService::setTenantId($otherWorkspace->getKey());

    $otherTodoId = resolveTaskOptionId((string) $otherWorkspace->getKey(), 'status', 'To do');
    resolve(CreateTask::class)->execute($otherUser, [
        'title' => 'Other workspace task',
        'custom_attributes' => ['status' => $otherTodoId],
    ]);

    Auth::guard('web')->setUser($this->user);
    TenantContextService::setTenantId($this->workspace->getKey());

    $tool = resolve(AggregateCrmTool::class);
    $response = $tool->handle(new Request(['group_by' => 'task_status']));

    $data = json_decode($response, true);
    expect($data['total_count'])->toBe(0);
});

it('reports the true people total when the company group list is capped', function (): void {
    // Regression: total_count used to sum the capped rows, so a workspace with more
    // companies than MAX_COMPANY_GROUPS silently under-reported its own headcount,
    // which is the invented-number failure this tool exists to prevent.
    $companies = Company::factory()->count(52)->for($this->workspace)->create();

    foreach ($companies as $company) {
        People::factory()->for($this->workspace)->create(['company_id' => $company->getKey()]);
    }

    $tool = resolve(AggregateCrmTool::class);
    $data = json_decode($tool->handle(new Request(['group_by' => 'people_per_company'])), true);

    expect($data['rows'])->toHaveCount(50)
        ->and($data['truncated'])->toBeTrue()
        ->and($data['total_count'])->toBe(52)
        ->and(array_sum(array_column($data['rows'], 'count')))->toBe(50);
});

it('refuses people_per_company for a user who may not view contacts', function (): void {
    $unverified = User::factory()->unverified()->withPersonalWorkspace()->create();
    Auth::guard('web')->setUser($unverified);

    expect(fn (): string => resolve(AggregateCrmTool::class)->handle(new Request(['group_by' => 'people_per_company'])))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(403));
});

it('refuses task_status for a user who may not view tasks', function (): void {
    $unverified = User::factory()->unverified()->withPersonalWorkspace()->create();
    Auth::guard('web')->setUser($unverified);

    expect(fn (): string => resolve(AggregateCrmTool::class)->handle(new Request(['group_by' => 'task_status'])))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(403));
});

it('refuses a date range on the count-only groupings instead of ignoring it', function (): void {
    $tool = resolve(AggregateCrmTool::class);

    foreach (['people_per_company', 'task_status', 'task_priority'] as $groupBy) {
        $data = json_decode($tool->handle(new Request([
            'group_by' => $groupBy,
            'date_from' => '2026-01-01',
        ])), true);

        expect($data)->toHaveKey('error')
            ->and($data)->not->toHaveKey('rows');
    }

    $data = json_decode($tool->handle(new Request(['group_by' => 'stage', 'date_from' => '2026-01-01'])), true);

    expect($data)->not->toHaveKey('error');
});
