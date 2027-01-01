<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Services\FilterBar\FilterFieldCatalog;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Http\Controllers\ProposalDockController;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Queries\ProposalConflictsQuery;
use Relaticle\Chat\Queries\ProposalRepeatsQuery;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\ProposalDockDecisions;
use Relaticle\Chat\Services\ProposalDockView;
use Relaticle\Chat\Support\AttributeIcon;
use Relaticle\Chat\Support\RecordChipRenderer;
use Relaticle\Chat\Support\RecordReferenceResolver;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\Opportunity\CreateOpportunityTool;
use Relaticle\Chat\Tools\Opportunity\UpdateOpportunityTool;
use Relaticle\Chat\Tools\People\CreatePersonTool;
use Relaticle\Chat\Tools\Task\CreateTaskTool;
use Relaticle\Chat\Tools\Task\DeleteTaskTool;
use Relaticle\Chat\Tools\Task\UpdateTaskTool;
use Relaticle\Chat\Tools\Workspace\InviteWorkspaceMemberTool;
use Tests\Helpers\ProposalCardFixture;

mutates(ProposalDockController::class, ProposalDockDecisions::class, ProposalDockView::class, ProposalConflictsQuery::class, ProposalRepeatsQuery::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->dock = fn (string $act, array $detail = [], ?TestResponse $after = null): TestResponse => $this->postJson(
        route('chat.proposals'),
        ['act' => $act, 'state' => $after?->json('state'), ...$detail],
    )->assertOk();
    $this->open = fn (PendingAction $proposal): TestResponse => ($this->dock)('show', ['id' => $proposal->getKey()]);
    $this->companyNames = fn (): array => Company::query()->where('workspace_id', $this->workspace->getKey())->orderBy('name')->pluck('name')->all();
});

function lifecycleConversationFor(User $user): string
{
    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->currentWorkspace->getKey(),
        'title' => '',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $conversationId;
}

/**
 * @param  array<string, mixed>  $records
 */
function lifecycleProposeIn(string $tool, string $conversationId, array $records): PendingAction
{
    resolve($tool)
        ->setConversationId($conversationId)
        ->setTurnId((string) Str::ulid())
        ->handle(new Request(['records' => $records]));

    return PendingAction::query()->where('conversation_id', $conversationId)->latest('id')->firstOrFail();
}

/**
 * @return list<string>
 */
function lifecycleTexts(?array $line): array
{
    return array_map(static fn (array $pair): string => (string) ($pair['text'] ?? implode(', ', $pair['values'])), [...$line['pairs'] ?? [], ...$line['long'] ?? []]);
}

/**
 * @return list<array<string, mixed>>
 */
function lifecycleItems(TestResponse $shown): array
{
    return array_merge(...array_column($shown->json('card.steps.0.groups'), 'items'));
}

it('shows no card when no proposal is asked for', function (): void {
    ($this->dock)('show')->assertJsonPath('card', null)->assertJsonPath('state.pendingActionId', null);
});

it('shows the record a proposal creates with the icon of its kind', function (string $entity): void {
    $action = ProposalCardFixture::proposal($this->user,
        ['name' => 'Acme Corp'],
        ['title' => 'Create', 'summary' => 'Create "Acme Corp"', 'fields' => [['label' => 'Name', 'value' => 'Acme Corp']]],
    );

    if ($entity === 'custom_attribute') {
        $action->update(['entity_type' => 'custom_attribute', 'action_class' => CreateCustomAttribute::class, 'action_data' => ['entity_type' => 'company', 'name' => 'Acme Corp', 'type' => 'text']]);
    }

    ($this->open)($action)
        ->assertJsonPath('state.pendingActionId', $action->getKey())
        ->assertJsonPath('card.steps.0.recordType', $entity)
        ->assertJsonPath('card.steps.0.recordLabel', 'Acme Corp')
        ->assertJsonPath('card.steps.0.entityIcon', RecordChipRenderer::iconPath($entity));
})->with(['company', 'custom_attribute']);

it('focuses a clicked batch record and moves a decided one to the first record still open', function (): void {
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta', 'Gamma']);
    $stepId = (string) $action->getKey();

    $shown = ($this->open)($action)->assertJsonPath('state.cursor', 0);
    $focused = ($this->dock)('editField', ['step' => $stepId, 'index' => 2, 'code' => 'name'], $shown)->assertJsonPath('state.cursor', 2);
    ($this->dock)('editField', ['step' => $stepId, 'index' => 1, 'code' => 'name'], $focused)->assertJsonPath('state.cursor', 1);

    $action->update(['result_data' => ['items' => ['0' => ['status' => 'approved']]]]);

    $reopened = ($this->open)($action)->assertJsonPath('state.cursor', 1);
    ($this->dock)('editField', ['step' => $stepId, 'index' => 0, 'code' => 'name'], $reopened)->assertJsonPath('state.cursor', 1);
});

it('shows no card for a proposal that expired', function (): void {
    $action = ProposalCardFixture::proposal($this->user, ['name' => 'Stale'], ['title' => 't', 'summary' => 's', 'fields' => []]);
    $action->update(['expires_at' => now()->subMinute()]);

    ($this->open)($action)->assertJsonPath('card', null)->assertJsonPath('state.pendingActionId', null);
});

it('tells the page when the proposal lapsed before the decision', function (string $act, bool $namesStep): void {
    $action = ProposalCardFixture::proposal($this->user, ['name' => 'Stale'], ['title' => 't', 'summary' => 's', 'fields' => []]);
    $shown = ($this->open)($action);

    $action->update(['expires_at' => now()->subMinute()]);

    $decided = ($this->dock)($act, $namesStep ? ['step' => $action->getKey()] : [], $shown);

    expect($decided->collect('events')->where('name', 'proposal:lapsed')->pluck('detail.pendingActionId')->all())->toBe([$action->getKey()])
        ->and(Company::query()->where('name', 'Stale')->exists())->toBeFalse()
        ->and($action->refresh()->status)->toBe(PendingActionStatus::Pending);
})->with([
    'create' => ['createCurrent', false],
    'discard' => ['discardCurrent', false],
    'approve all' => ['approveAll', false],
    'discard all' => ['discardAll', false],
    'approve a step' => ['approveStep', true],
    'reject a step' => ['rejectStep', true],
]);

it('approves a proposal from one click and closes the card', function (string $kind, string $act, array $names): void {
    Bus::fake();
    $action = $kind === 'single'
        ? ProposalCardFixture::proposal($this->user, ['name' => 'Acme Corp'], ['title' => 'Create Company', 'summary' => 'Create company "Acme Corp"', 'fields' => [['label' => 'Name', 'value' => 'Acme Corp']]])
        : ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);

    $decided = ($this->dock)($act, after: ($this->open)($action))
        ->assertJsonPath('card', null)
        ->assertJsonPath('state.pendingActionId', null);

    expect($decided->collect('events')->pluck('name')->all())->toContain('proposal:resolved')
        ->and(($this->companyNames)())->toBe($names)
        ->and($action->refresh()->status)->toBe(PendingActionStatus::Approved);
})->with([
    'a single record' => ['single', 'createCurrent', ['Acme Corp']],
    'every batch record' => ['batch', 'createCurrent', ['Alpha', 'Beta']],
    'every batch record from the primary button' => ['batch', 'approveAll', ['Alpha', 'Beta']],
]);

it('finishes a batch on its last open record', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);
    $action->update(['result_data' => ['items' => ['0' => ['status' => 'approved', 'id' => 'x']], 'ids' => ['x']]]);

    $shown = ($this->open)($action)->assertJsonPath('state.cursor', 1);
    ($this->dock)('createCurrent', after: $shown)->assertJsonPath('card', null);

    expect($action->refresh()->status)->toBe(PendingActionStatus::Approved)
        ->and(($this->companyNames)())->toBe(['Beta']);
});

it('discards the whole batch from one click', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);

    $discarded = ($this->dock)('discardCurrent', after: ($this->open)($action))->assertJsonPath('card', null);

    expect($discarded->collect('events')->where('name', 'proposal:resolved')->pluck('detail.decision')->all())->toBe(['rejected'])
        ->and(($this->companyNames)())->toBe([])
        ->and($action->refresh()->status)->toBe(PendingActionStatus::Rejected);
});

it('writes nothing for a left-out row and creates the rest', function (int $leftOut, array $names): void {
    Bus::fake();
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta', 'Gamma']);

    $without = ($this->dock)('toggleLeftOutRow', ['step' => $action->getKey(), 'index' => $leftOut], ($this->open)($action))
        ->assertJsonPath('state.cursor', 0)
        ->assertJsonPath('card.primary.label', 'Approve 2 changes');

    expect(Company::query()->count())->toBe(0);

    ($this->dock)('createCurrent', after: $without)->assertJsonPath('card', null);

    expect(($this->companyNames)())->toBe($names)
        ->and($action->refresh()->status)->not->toBe(PendingActionStatus::Pending);
})->with([
    'the first row' => [0, ['Beta', 'Gamma']],
    'the last row' => [2, ['Alpha', 'Beta']],
]);

it('reports a failed approval on the card and keeps the proposal open', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);
    $action->update(['action_class' => 'stdClass']);

    $failed = ($this->dock)('createCurrent', after: ($this->open)($action))
        ->assertJsonPath('state.pendingActionId', $action->getKey())
        ->assertJsonPath('card.steps.0.id', $action->getKey());

    expect($failed->collect('events')->pluck('name')->all())->toContain('proposal:resolve-failed')->not->toContain('proposal:resolved')
        ->and($failed->json('errors.resolve'))->toBeString()
        ->and($action->refresh()->status)->toBe(PendingActionStatus::Pending)
        ->and(Company::query()->count())->toBe(0);
});

it('decides nothing while a field is open for editing', function (string $act): void {
    Bus::fake();
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);

    $editing = ($this->dock)('editField', ['step' => $action->getKey(), 'index' => 0, 'code' => 'name'], ($this->open)($action))
        ->assertJsonPath('state.editingFieldCode', 'name')
        ->assertJsonPath('card.primary.isBlocked', true)
        ->assertJsonPath('card.discard.isBlocked', true);

    expect(($this->dock)($act, after: $editing)->collect('events')->all())->toBe([])
        ->and($action->refresh()->status)->toBe(PendingActionStatus::Pending)
        ->and(Company::query()->count())->toBe(0);
})->with(['createCurrent', 'approveAll', 'discardCurrent', 'discardAll', 'approveFromKeyboard']);

it('approves the whole batch from the keyboard shortcut', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);

    ($this->dock)('approveFromKeyboard', after: ($this->open)($action))->assertJsonPath('card', null);

    expect(($this->companyNames)())->toBe(['Alpha', 'Beta']);
});

it('approves nothing from the shortcut when every row of a batch is left out', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);
    $stepId = (string) $action->getKey();

    $first = ($this->dock)('toggleLeftOutRow', ['step' => $stepId, 'index' => 0], ($this->open)($action));
    $both = ($this->dock)('toggleLeftOutRow', ['step' => $stepId, 'index' => 1], $first)->assertJsonPath('card.primary', null);

    ($this->dock)('approveFromKeyboard', after: $both)->assertJsonPath('state.pendingActionId', $stepId);

    expect($action->refresh()->status)->toBe(PendingActionStatus::Pending);
});

it('leaves a batch row out and keeps it again, never a decided row', function (): void {
    $action = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);
    $stepId = (string) $action->getKey();

    $without = ($this->dock)('toggleLeftOutRow', ['step' => $stepId, 'index' => 1], ($this->open)($action))
        ->assertJsonPath('state.leftOutRows', [$stepId => [1]])
        ->assertJsonPath('card.primary.label', 'Approve 1 change');
    $kept = ($this->dock)('toggleLeftOutRow', ['step' => $stepId, 'index' => 1], $without)
        ->assertJsonPath('state.leftOutRows', [$stepId => []])
        ->assertJsonPath('card.primary.label', 'Approve 2 changes');
    ($this->dock)('toggleLeftOutRow', ['step' => $stepId, 'index' => 7], $kept)->assertJsonPath('state.leftOutRows', [$stepId => []]);
});

it('leaves an unchecked field out of the write and records it', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::proposal($this->user,
        ['name' => 'Acme Corp', 'account_owner_id' => $this->user->getKey()],
        ['title' => 'Create Company', 'summary' => 'Create company "Acme Corp"', 'fields' => [
            ['label' => 'Name', 'code' => 'name', 'value' => 'Acme Corp'],
            ['label' => 'Account owner', 'code' => 'account_owner_id', 'value' => 'Someone'],
        ]],
    );

    $without = ($this->dock)('toggleField', ['code' => 'account_owner_id'], ($this->open)($action))
        ->assertJsonPath('state.excludedFields', ['account_owner_id'])
        ->assertJsonPath('card.steps.0.rows.1.isLeftOut', true);

    ($this->dock)('createCurrent', after: $without)->assertJsonPath('card', null);

    $company = Company::query()->where('workspace_id', $this->workspace->getKey())->where('name', 'Acme Corp')->sole();

    expect($company->account_owner_id)->toBeNull()
        ->and($action->refresh()->result_data['excluded'] ?? null)->toBe(['account_owner_id'])
        ->and($action->action_data)->toHaveKey('account_owner_id');
});

it('leaves a field out and keeps it again, but never the title', function (): void {
    $action = ProposalCardFixture::proposal($this->user,
        ['name' => 'Acme Corp', 'account_owner_id' => $this->user->getKey()],
        ['title' => 'Create Company', 'summary' => 'Create company "Acme Corp"', 'fields' => [
            ['label' => 'Name', 'code' => 'name', 'value' => 'Acme Corp'],
            ['label' => 'Account owner', 'code' => 'account_owner_id', 'value' => 'Someone'],
        ]],
    );

    $shown = ($this->open)($action);
    ($this->dock)('toggleField', ['code' => 'name'], $shown)->assertJsonPath('state.excludedFields', []);
    $without = ($this->dock)('toggleField', ['code' => 'account_owner_id'], $shown)->assertJsonPath('state.excludedFields', ['account_owner_id']);
    ($this->dock)('toggleField', ['code' => 'account_owner_id'], $without)->assertJsonPath('state.excludedFields', []);
});

it('offers no field exclusion on a batch, which leaves out whole rows instead', function (): void {
    Bus::fake();
    $records = [
        ['name' => 'Alpha', 'account_owner_id' => $this->user->getKey()],
        ['name' => 'Beta', 'account_owner_id' => $this->user->getKey()],
    ];
    $items = array_map(static fn (array $record): array => [
        'title' => $record['name'],
        'summary' => "Create company \"{$record['name']}\"",
        'fields' => [
            ['label' => 'Name', 'code' => 'name', 'value' => $record['name']],
            ['label' => 'Account owner', 'code' => 'account_owner_id', 'value' => 'Someone'],
        ],
    ], $records);
    $action = ProposalCardFixture::proposal($this->user, ['_batch' => true, 'records' => $records], ['title' => 'Create Companies', 'summary' => 'Create 2 companies', 'items' => $items]);

    $toggled = ($this->dock)('toggleField', ['code' => 'account_owner_id'], ($this->open)($action))->assertJsonPath('state.excludedFields', []);
    ($this->dock)('createCurrent', after: $toggled);

    expect(Company::query()->where('workspace_id', $this->workspace->getKey())->pluck('account_owner_id', 'name')->filter()->keys()->sort()->values()->all())->toBe(['Alpha', 'Beta']);
});

it('refuses to approve an update whose every change is left out', function (string $act): void {
    Bus::fake();
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Stable Inc', 'account_owner_id' => null]);
    $action = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => null,
        'action_class' => 'App\\Actions\\Company\\UpdateCompany',
        'operation' => PendingActionOperation::Update,
        'entity_type' => 'company',
        'action_data' => ['_record_id' => (string) $company->getKey(), '_model_class' => Company::class, 'account_owner_id' => $this->user->getKey()],
        'display_data' => [
            'title' => 'Update Company',
            'summary' => 'Update company "Stable Inc"',
            'fields' => [['label' => 'Account owner', 'code' => 'account_owner_id', 'old' => 'Nobody', 'new' => 'Someone']],
        ],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $without = ($this->dock)('toggleField', ['code' => 'account_owner_id'], ($this->open)($action))->assertJsonPath('card.primary.isBlocked', true);
    ($this->dock)($act, after: $without);

    expect($action->refresh()->status)->toBe(PendingActionStatus::Pending)
        ->and($company->refresh()->account_owner_id)->toBeNull();
})->with(['createCurrent', 'approveFromKeyboard']);

it('shows the old value when a setting changes from zero', function (): void {
    $action = ProposalCardFixture::proposal($this->user,
        ['name' => 'Acme Corp'],
        ['title' => 'Update Custom Attribute', 'summary' => 'Update custom attribute "Amount"', 'fields' => [['label' => 'Decimal Places', 'old' => '0', 'new' => '2']]],
    );

    expect(collect(($this->open)($action)->json('card.steps.0.rows'))->firstWhere('label', 'Decimal Places'))->toMatchArray(['before' => '0', 'text' => '2']);
});

it('names the record a single proposal creates on its buttons and offers the shortcut', function (): void {
    $action = ProposalCardFixture::proposal($this->user, ['name' => 'Solo Inc'], ['title' => 'Create Company', 'summary' => 'Solo Inc', 'fields' => [['label' => 'Name', 'value' => 'Solo Inc']]]);

    ($this->open)($action)
        ->assertJsonPath('card.isPlan', false)
        ->assertJsonPath('card.steps.0.name', 'Solo Inc')
        ->assertJsonPath('card.primary.label', 'Create company')
        ->assertJsonPath('card.primary.hasShortcut', true)
        ->assertJsonPath('card.discard.label', 'Discard');
});

it('lists every record of a standalone batch with one decision', function (): void {
    $names = ['Alpha', 'Beta', 'Gamma', 'Delta', 'Epsilon', 'Zeta'];
    $action = ProposalCardFixture::batchCompany($this->user, $names);

    $shown = ($this->open)($action)
        ->assertJsonPath('card.primary.label', 'Approve 6 changes')
        ->assertJsonPath('card.primary.hasShortcut', true)
        ->assertJsonPath('card.discard.label', 'Discard all');

    expect(array_column(lifecycleItems($shown), 'label'))->toBe($names);

    $without = ($this->dock)('toggleLeftOutRow', ['step' => $action->getKey(), 'index' => 4], $shown)
        ->assertJsonPath('card.primary.label', 'Approve 5 changes');

    expect(array_column(lifecycleItems($without), 'isLeftOut', 'label'))->toBe(['Alpha' => false, 'Beta' => false, 'Gamma' => false, 'Delta' => false, 'Epsilon' => true, 'Zeta' => false]);
});

it('says a value every new record shares once above the rows, with its field icon', function (): void {
    $companies = collect(['Fernhill Logistics', 'Marlow Dental'])
        ->map(fn (string $name): Company => Company::factory()->for($this->workspace)->create(['name' => $name]));
    $step = lifecycleProposeIn(CreateTaskTool::class, lifecycleConversationFor($this->user), $companies->map(fn (Company $company): array => [
        'title' => "Follow up with {$company->name}",
        'company_ids' => [(string) $company->getKey()],
        'assignee_ids' => [(string) $this->user->getKey()],
    ])->all());

    $shown = ($this->open)($step);
    $assignee = collect($shown->json('card.steps.0.shared.pairs'))->firstWhere('text', $this->user->name);
    $rows = array_merge(...array_map(static fn (array $item): array => lifecycleTexts($item['line']), lifecycleItems($shown)));

    expect($assignee['glyph'] ?? null)->toBe(AttributeIcon::path(FilterFieldCatalog::columnIcon('assignees.name')))
        ->and($rows)->not->toContain($this->user->name)
        ->and(implode(' ', $rows))->toContain('Fernhill Logistics')->toContain('Marlow Dental');
});

it('says a change every updated record shares once, never again on its rows', function (): void {
    $tasks = Task::factory()->count(3)->for($this->workspace)->create();
    resolve(UpdateTaskTool::class)->handle(new Request(['records' => $tasks->map(fn (Task $task): array => [
        'id' => (string) $task->getKey(),
        'custom_attributes' => ['priority' => 'High'],
    ])->all()]));

    $shown = ($this->open)(PendingAction::query()->where('user_id', $this->user->getKey())->sole());

    expect(lifecycleTexts($shown->json('card.steps.0.shared')))->toContain('High');

    foreach (lifecycleItems($shown) as $item) {
        expect(lifecycleTexts($item['line']))->not->toContain('High');
    }
});

it('keeps a custom attribute named like a built-in row on every row when only the built-in value is shared', function (): void {
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'code' => 'company_alias', 'name' => 'Company', 'type' => 'text']);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $step = lifecycleProposeIn(CreatePersonTool::class, lifecycleConversationFor($this->user), [
        ['name' => 'Jane Doe', 'company_id' => (string) $company->getKey(), 'custom_attributes' => ['company_alias' => 'Acme East']],
        ['name' => 'John Roe', 'company_id' => (string) $company->getKey(), 'custom_attributes' => ['company_alias' => 'Acme West']],
    ]);

    $shown = ($this->open)($step);

    expect(lifecycleTexts($shown->json('card.steps.0.shared')))->toContain('Acme')
        ->and(array_map(static fn (array $item): array => lifecycleTexts($item['line']), lifecycleItems($shown)))->toBe([['Acme East'], ['Acme West']]);
});

it('labels a row value whose icon the shared header already shows', function (): void {
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'opportunity', 'code' => 'renewal_date', 'name' => 'Renewal date', 'type' => 'date']);
    $step = lifecycleProposeIn(CreateOpportunityTool::class, lifecycleConversationFor($this->user), [
        ['name' => 'Acme renewal', 'custom_attributes' => ['close_date' => '2027-03-01', 'renewal_date' => '2027-06-01']],
        ['name' => 'Globex renewal', 'custom_attributes' => ['close_date' => '2027-03-01', 'renewal_date' => '2027-09-01']],
    ]);

    $shown = ($this->open)($step);
    $rowLabels = array_merge(...array_map(static fn (array $item): array => array_column($item['line']['pairs'], 'hidesLabel', 'label') === [] ? [] : [array_column($item['line']['pairs'], 'hidesLabel', 'label')], lifecycleItems($shown)));

    expect(array_column($shown->json('card.steps.0.shared.pairs'), 'hidesLabel', 'label'))->toBe(['Close Date' => false])
        ->and($rowLabels)->toBe([['Renewal date' => false], ['Renewal date' => false]]);
});

it('shows every value of an invitation batch on its own row, labelled', function (): void {
    $step = lifecycleProposeIn(InviteWorkspaceMemberTool::class, lifecycleConversationFor($this->user), [
        ['email' => 'dana@example.com', 'role' => 'member'],
        ['email' => 'eli@example.com', 'role' => 'member'],
    ]);

    $shown = ($this->open)($step)->assertJsonPath('card.steps.0.shared', null);

    foreach (lifecycleItems($shown) as $item) {
        expect(collect($item['line']['pairs'])->firstWhere('label', 'Role'))->toMatchArray(['text' => 'Member', 'hidesLabel' => false]);
    }
});

it('lets an icon stand in only for a label that names nothing the value does not', function (): void {
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'task', 'code' => 'billable', 'name' => 'Billable', 'type' => 'checkbox']);
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'task', 'code' => 'follow_up_at', 'name' => 'Follow-up at', 'type' => 'date-time']);
    $teammate = User::factory()->create(['name' => 'Maya Chen']);
    $this->workspace->users()->attach($teammate, ['role' => 'member']);
    [$acme, $globex] = [Company::factory()->for($this->workspace)->create(['name' => 'Acme']), Company::factory()->for($this->workspace)->create(['name' => 'Globex'])];
    $conversationId = lifecycleConversationFor($this->user);

    $tasks = lifecycleProposeIn(CreateTaskTool::class, $conversationId, [
        ['title' => 'Call Acme', 'company_ids' => [(string) $acme->getKey()], 'assignee_ids' => [(string) $this->user->getKey()], 'custom_attributes' => ['priority' => 'High', 'billable' => true, 'due_date' => '2027-01-10T09:00:00Z', 'follow_up_at' => '2027-06-01T10:00:00Z']],
        ['title' => 'Call Globex', 'company_ids' => [(string) $globex->getKey()], 'assignee_ids' => [(string) $teammate->getKey()], 'custom_attributes' => ['priority' => 'Low', 'billable' => false, 'due_date' => '2027-01-11T09:00:00Z', 'follow_up_at' => '2027-09-01T10:00:00Z']],
    ]);
    $companies = lifecycleProposeIn(CreateCompanyTool::class, $conversationId, [
        ['name' => 'Initech', 'account_owner_id' => (string) $this->user->getKey()],
        ['name' => 'Umbrella', 'account_owner_id' => (string) $teammate->getKey()],
    ]);

    $hidden = fn (PendingAction $step): array => collect(lifecycleItems(($this->open)($step)))
        ->flatMap(static fn (array $item): array => $item['line']['pairs'])
        ->mapWithKeys(static fn (array $pair): array => [$pair['label'] => $pair['hidesLabel']])
        ->all();

    expect($hidden($tasks))->toMatchArray(['Linked companies' => true, 'Priority' => false, 'Billable' => false, 'Assignees' => false, 'Due Date' => false, 'Follow-up at' => false])
        ->and($hidden($companies))->toMatchArray(['Account Owner' => false]);
});

it('never opens the field editor on a value the batch header states once', function (): void {
    $step = lifecycleProposeIn(CreateTaskTool::class, lifecycleConversationFor($this->user), [
        ['title' => 'Call Jane', 'custom_attributes' => ['priority' => 'High']],
        ['title' => 'Call John', 'custom_attributes' => ['priority' => 'High']],
    ]);

    $shown = ($this->open)($step);

    expect(collect($shown->json('card.steps.0.shared.pairs'))->firstWhere('text', 'High')['canEdit'] ?? null)->toBeFalse();

    ($this->dock)('editField', ['step' => $step->getKey(), 'code' => 'priority'], $shown)->assertJsonPath('card.steps.0.shared.editing', null);
});

it('words a delete as the count it deletes and gives it no shortcut', function (): void {
    $tasks = Task::factory()->count(2)->for($this->workspace)->create();
    app(DeleteTaskTool::class)->handle(new Request(['ids' => $tasks->pluck('id')->all()]));

    ($this->open)(PendingAction::query()->where('user_id', $this->user->getKey())->sole())
        ->assertJsonPath('card.primary.label', 'Delete 2 tasks')
        ->assertJsonPath('card.primary.isDestructive', true)
        ->assertJsonPath('card.primary.hasShortcut', false)
        ->assertJsonPath('card.discard.label', 'Discard');
});

it('shows a row warning without the shortcut until that row is left out', function (): void {
    $warning = 'Removes 3 options from Stage for good.';
    $action = ProposalCardFixture::proposal($this->user,
        ['_batch' => true, 'records' => [['name' => 'Acme'], ['name' => 'Globex']]],
        ['title' => 'Create Companies', 'summary' => 'Create 2 companies', 'items' => [
            ['summary' => 'Create company "Acme"', 'fields' => [['label' => 'Name', 'value' => 'Acme']]],
            ['summary' => 'Create company "Globex"', 'fields' => [['label' => 'Name', 'value' => 'Globex']], 'warning' => $warning],
        ]],
    );

    $shown = ($this->open)($action)->assertJsonPath('card.primary.hasShortcut', false)->assertSee($warning);
    ($this->dock)('toggleLeftOutRow', ['step' => $action->getKey(), 'index' => 1], $shown)
        ->assertJsonPath('card.primary.hasShortcut', true)
        ->assertDontSee($warning);
});

it('deletes nothing when the shortcut reaches a single delete card', function (): void {
    $task = Task::factory()->for($this->workspace)->create();
    app(DeleteTaskTool::class)->handle(new Request(['ids' => [$task->getKey()]]));
    $action = PendingAction::query()->where('user_id', $this->user->getKey())->sole();

    ($this->dock)('approveFromKeyboard', after: ($this->open)($action));

    expect($action->refresh()->status)->toBe(PendingActionStatus::Pending)
        ->and(Task::query()->whereKey($task->getKey())->exists())->toBeTrue();
});

describe('an edit made after the proposal', function (): void {
    beforeEach(function (): void {
        Bus::fake();
        $this->travelTo(now()->setTime(14, 30));
        $this->teammate = User::factory()->create(['name' => 'Maya Chen', 'current_workspace_id' => $this->workspace->getKey()]);
        $this->workspace->users()->attach($this->teammate, ['role' => 'member']);
        $this->opportunity = Opportunity::factory()->for($this->workspace)->create([
            'name' => 'Figma Enterprise Renewal',
            'custom_attributes' => ['amount' => 10000],
        ]);
        $this->travel(5)->seconds();

        $this->propose = function (array $records): PendingAction {
            resolve(UpdateOpportunityTool::class)->handle(new Request(['records' => $records]));

            return PendingAction::query()->where('user_id', $this->user->getKey())->latest()->firstOrFail();
        };
        $this->editAs = function (User $editor, array $data): void {
            $viewer = auth()->user();
            $this->actingAs($editor);
            resolve(UpdateOpportunity::class)->execute($editor, $this->opportunity->fresh(), $data);
            $this->actingAs($viewer);
        };
        $this->amount = fn (): float => (float) $this->opportunity->fresh()->load('customAttributeValues.customAttribute.options')->getCustomAttributeValue(
            $this->opportunity->customAttributes()->where('code', 'amount')->firstOrFail(),
        );
    });

    it('names who set the field and when, and asks for Overwrite without the shortcut', function (): void {
        $proposal = ($this->propose)([['id' => $this->opportunity->getKey(), 'custom_attributes' => ['amount' => 48000]]]);
        $this->travel(2)->minutes();
        ($this->editAs)($this->teammate, ['custom_attributes' => ['amount' => 20000]]);

        $shown = ($this->open)($proposal)
            ->assertJsonPath('card.steps.0.overwrite', 'Maya Chen set Amount to $20,000.00 at 2:32 PM, after Rela proposed this. Approving replaces that change.')
            ->assertJsonPath('card.primary.label', 'Overwrite')
            ->assertJsonPath('card.primary.hasShortcut', false)
            ->assertDontSee('$10,000.00');

        expect(collect($shown->json('card.steps.0.rows'))->firstWhere('code', 'amount')['before'] ?? null)->toBe('$20,000.00');

        ($this->dock)('createCurrent', after: $shown)->assertJsonPath('errors', [])->assertJsonPath('card', null);

        expect($proposal->refresh()->status)->toBe(PendingActionStatus::Approved)
            ->and(($this->amount)())->toBe(48000.0);
    });

    it('keeps Approve and its shortcut when the edit cannot be overwritten', function (string $when): void {
        if ($when === 'before') {
            ($this->editAs)($this->teammate, ['custom_attributes' => ['amount' => 20000]]);
            $this->travel(2)->minutes();
        }

        $proposal = ($this->propose)([['id' => $this->opportunity->getKey(), 'custom_attributes' => ['amount' => 48000]]]);

        if ($when === 'other field') {
            $this->travel(2)->minutes();
            ($this->editAs)($this->teammate, ['name' => 'Figma Renewal 2027']);
        }

        ($this->open)($proposal)
            ->assertJsonPath('card.steps.0.overwrite', null)
            ->assertJsonPath('card.primary.hasShortcut', true)
            ->assertJsonPath('card.primary.label', fn (string $label): bool => $label !== 'Overwrite');
    })->with(['before', 'other field']);

    it('refuses an approval that would overwrite an edit the card never showed, then shows it', function (): void {
        $proposal = ($this->propose)([['id' => $this->opportunity->getKey(), 'custom_attributes' => ['amount' => 48000]]]);
        $shown = ($this->open)($proposal)->assertJsonPath('card.steps.0.overwrite', null);

        $this->travel(2)->minutes();
        ($this->editAs)($this->teammate, ['custom_attributes' => ['amount' => 20000]]);

        $refused = ($this->dock)('createCurrent', after: $shown)
            ->assertJsonPath('errors.resolve', 'This record changed while you were reviewing. Check the change, then decide again.')
            ->assertSee('Maya Chen set Amount to $20,000.00 at 2:32 PM');

        expect($refused->collect('events')->pluck('name')->all())->not->toContain('proposal:resolved')
            ->and($proposal->refresh()->status)->toBe(PendingActionStatus::Pending)
            ->and(($this->amount)())->toBe(20000.0);

        ($this->dock)('createCurrent', after: $refused)->assertJsonPath('card', null);

        expect(($this->amount)())->toBe(48000.0);
    });

    it('never overwrites from the keyboard shortcut', function (): void {
        $proposal = ($this->propose)([['id' => $this->opportunity->getKey(), 'custom_attributes' => ['amount' => 48000]]]);
        $this->travel(2)->minutes();
        ($this->editAs)($this->teammate, ['custom_attributes' => ['amount' => 20000]]);

        ($this->dock)('approveFromKeyboard', after: ($this->open)($proposal));

        expect($proposal->refresh()->status)->toBe(PendingActionStatus::Pending)
            ->and(($this->amount)())->toBe(20000.0);
    });

    it('drops the warning once the edited field is left out of the write', function (): void {
        $proposal = ($this->propose)([[
            'id' => $this->opportunity->getKey(),
            'name' => 'Figma Enterprise Renewal 2027',
            'custom_attributes' => ['amount' => 48000],
        ]]);
        $this->travel(2)->minutes();
        ($this->editAs)($this->teammate, ['custom_attributes' => ['amount' => 20000]]);

        $shown = ($this->open)($proposal)->assertJsonPath('card.steps.0.overwrite', fn (?string $notice): bool => $notice !== null);
        ($this->dock)('toggleField', ['code' => 'amount'], $shown)
            ->assertJsonPath('card.steps.0.overwrite', null)
            ->assertJsonPath('card.primary.hasShortcut', true);
    });

    it('warns when somebody changed the field the proposal sets', function (string $field, string $shownBefore): void {
        $figma = Company::factory()->for($this->workspace)->create(['name' => 'Figma']);
        $notion = Company::factory()->for($this->workspace)->create(['name' => 'Notion']);
        [$proposed, $edited, $label] = match ($field) {
            'name' => [['name' => 'Figma Enterprise Renewal 2027'], ['name' => 'Figma Renewal FY27'], 'Name'],
            'company' => [['company_id' => $figma->getKey()], ['company_id' => $notion->getKey()], 'Company'],
        };
        $proposal = ($this->propose)([['id' => $this->opportunity->getKey(), ...$proposed]]);
        $this->travel(2)->minutes();
        ($this->editAs)($this->teammate, $edited);

        $shown = ($this->open)($proposal)
            ->assertJsonPath('card.steps.0.overwrite', "Maya Chen set {$label} to {$shownBefore} at 2:32 PM, after Rela proposed this. Approving replaces that change.")
            ->assertJsonPath('card.primary.label', 'Overwrite');

        expect(collect($shown->json('card.steps.0.rows'))->firstWhere('label', $label)['before'] ?? null)->toBe($shownBefore);
    })->with([
        'a rename' => ['name', 'Figma Renewal FY27'],
        'a relinked company' => ['company', 'Notion'],
    ]);

    it('says you made the change when the viewer edited the record', function (): void {
        $proposal = ($this->propose)([['id' => $this->opportunity->getKey(), 'custom_attributes' => ['amount' => 48000]]]);
        $this->travel(2)->minutes();
        ($this->editAs)($this->user, ['custom_attributes' => ['amount' => 20000]]);

        ($this->open)($proposal)->assertSee('You set Amount to $20,000.00 at 2:32 PM, after Rela proposed this.');
    });

    it('warns on the batch row whose record changed and drops the shortcut for the whole batch', function (): void {
        $other = Opportunity::factory()->for($this->workspace)->create(['name' => 'Notion Expansion']);
        $proposal = ($this->propose)([
            ['id' => $this->opportunity->getKey(), 'custom_attributes' => ['amount' => 48000]],
            ['id' => $other->getKey(), 'custom_attributes' => ['amount' => 9000]],
        ]);
        $this->travel(2)->minutes();
        ($this->editAs)($this->teammate, ['custom_attributes' => ['amount' => 20000]]);

        $shown = ($this->open)($proposal)
            ->assertJsonPath('card.primary.label', 'Approve 2 changes')
            ->assertJsonPath('card.primary.hasShortcut', false);

        expect(array_values(array_filter(array_column(lifecycleItems($shown), 'overwrite'))))->toHaveCount(1)
            ->and(lifecycleItems($shown)[0]['overwrite'])->toStartWith('Maya Chen set Amount to $20,000.00 at 2:32 PM');

        $without = ($this->dock)('toggleLeftOutRow', ['step' => $proposal->getKey(), 'index' => 0], $shown)
            ->assertJsonPath('card.primary.hasShortcut', true);

        expect(array_filter(array_column(lifecycleItems($without), 'overwrite')))->toBe([]);
    });
});

describe('a create that repeats a record approved earlier in the conversation', function (): void {
    beforeEach(function (): void {
        Bus::fake();
        $this->conversationId = lifecycleConversationFor($this->user);
        $this->proposeTasks = fn (array $titles, ?string $conversationId = null): PendingAction => lifecycleProposeIn(
            CreateTaskTool::class,
            $conversationId ?? $this->conversationId,
            array_map(static fn (string $title): array => ['title' => $title], $titles),
        );
        resolve(PendingActionService::class)->approve(($this->proposeTasks)(['Call Jane']), $this->user);
        $this->task = Task::query()->where('title', 'Call Jane')->sole();
    });

    it('says the record exists, links to it and still creates the second one on approval', function (): void {
        $again = ($this->proposeTasks)(['  call jane']);

        $shown = ($this->open)($again)
            ->assertJsonPath('card.steps.0.repeat.text', '"Call Jane" was created earlier in this conversation. Approving adds another task with that name.')
            ->assertJsonPath('card.steps.0.repeat.url', resolve(RecordReferenceResolver::class)->referenceUrl('task', (string) $this->task->getKey()))
            ->assertJsonPath('card.primary.hasShortcut', true);

        ($this->dock)('approveAll', after: $shown);

        expect(Task::query()->whereRaw('lower(trim(title)) = ?', ['call jane'])->count())->toBe(2);
    });

    it('marks only the repeated row of a batch', function (): void {
        $shown = ($this->open)(($this->proposeTasks)(['Send the contract', 'Call Jane']));

        expect(array_column(lifecycleItems($shown), 'repeat', 'label'))->toMatchArray(['Send the contract' => null])
            ->and(lifecycleItems($shown)[1]['repeat'])->not->toBeNull();
    });

    it('stays quiet when the earlier record does not stand in this conversation', function (string $case): void {
        $title = 'Call Jane';

        if ($case === 'another conversation') {
            $again = ($this->proposeTasks)([$title], lifecycleConversationFor($this->user));
        } elseif ($case === 'deleted') {
            $this->task->delete();
            $again = ($this->proposeTasks)([$title]);
        } else {
            $title = 'Send the contract';
            resolve(PendingActionService::class)->reject(($this->proposeTasks)([$title]), $this->user);
            $again = ($this->proposeTasks)([$title]);
        }

        ($this->open)($again)
            ->assertJsonPath('card.steps.0.recordLabel', $title)
            ->assertJsonPath('card.steps.0.repeat', null);
    })->with(['another conversation', 'deleted', 'discarded']);
});
