<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Enums\WorkspaceRole;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Http\Controllers\ProposalDockController;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\ProposalDockDecisions;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Tests\Helpers\ProposalCardFixture;

mutates(ProposalDockController::class, ProposalDockDecisions::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->open = fn (PendingAction $proposal): TestResponse => $this->postJson(route('chat.proposals'), ['act' => 'show', 'id' => $proposal->getKey()])->assertOk();
    $this->decide = fn (PendingAction $proposal): TestResponse => $this->postJson(route('chat.proposals'), ['act' => 'createCurrent', 'state' => ($this->open)($proposal)->json('state')])->assertOk();
    $this->eventNames = fn (TestResponse $response): array => $response->collect('events')->pluck('name')->all();
});

it('keeps a batch open when a record fails and keeps the earlier commits', function (): void {
    Bus::fake();
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Old name']);

    $action = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => null,
        'action_class' => 'App\\Actions\\Company\\UpdateCompany',
        'operation' => PendingActionOperation::Update,
        'entity_type' => 'company',
        'action_data' => [
            '_batch' => true,
            'records' => [
                ['_record_id' => (string) $company->getKey(), '_model_class' => Company::class, 'name' => 'New name'],
                ['_record_id' => '01J00000000000000000000000', '_model_class' => Company::class, 'name' => 'Ghost'],
            ],
        ],
        'display_data' => [
            'title' => 'Update 2 companies',
            'summary' => 'Update 2 companies',
            'items' => [
                ['summary' => 'Update company "Old name"', 'fields' => []],
                ['summary' => 'Update company "Ghost"', 'fields' => []],
            ],
        ],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $failed = ($this->decide)($action)->assertJsonPath('card.steps.0.id', $action->getKey());

    expect(($this->eventNames)($failed))->toContain('proposal:resolve-failed')->not->toContain('proposal:resolved')
        ->and($failed->json('errors.resolve'))->toContain('Update company "Ghost"')->not->toContain('Update 2 companies');

    expect($company->fresh()->name)->toBe('New name')
        ->and($action->fresh()->status)->toBe(PendingActionStatus::Pending)
        ->and($action->fresh()->result_data['items'][0]['status'] ?? null)->toBe('approved');
});

it('deletes only the rows of a delete batch still in, and nothing before approval', function (): void {
    Bus::fake();
    $tasks = Task::factory()->count(2)->for($this->workspace)->create();

    $action = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => null,
        'action_class' => 'App\\Actions\\Task\\DeleteTask',
        'operation' => PendingActionOperation::Delete,
        'entity_type' => 'task',
        'action_data' => [
            '_batch' => true,
            'records' => $tasks->map(fn (Task $t): array => ['_record_id' => $t->getKey(), '_model_class' => Task::class])->all(),
        ],
        'display_data' => [
            'title' => 'Delete 2 Tasks',
            'summary' => 'Delete 2 tasks',
            'items' => $tasks->map(fn (Task $t): array => [
                'summary' => "Delete Task \"{$t->title}\"",
                'fields' => [['label' => 'Name', 'value' => $t->title]],
            ])->all(),
        ],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $without = $this->postJson(route('chat.proposals'), ['act' => 'toggleLeftOutRow', 'step' => $action->getKey(), 'index' => 1, 'state' => ($this->open)($action)->json('state')])->assertOk();

    expect(Task::query()->whereKey($tasks[1]->getKey())->exists())->toBeTrue()
        ->and(Task::query()->whereKey($tasks[0]->getKey())->exists())->toBeTrue()
        ->and($action->fresh()->status)->toBe(PendingActionStatus::Pending);

    $this->postJson(route('chat.proposals'), ['act' => 'createCurrent', 'state' => $without->json('state')])->assertOk()->assertJsonPath('card', null);

    expect($action->fresh()->status)->toBe(PendingActionStatus::Approved)
        ->and(Task::query()->whereKey($tasks[0]->getKey())->exists())->toBeFalse()
        ->and(Task::query()->whereKey($tasks[1]->getKey())->exists())->toBeTrue();
});

it('opens no field on a delete proposal', function (): void {
    $task = Task::factory()->for($this->workspace)->create();

    $action = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => null,
        'action_class' => 'App\\Actions\\Task\\DeleteTask',
        'operation' => PendingActionOperation::Delete,
        'entity_type' => 'task',
        'action_data' => ['_record_ids' => [$task->getKey()], '_model_class' => Task::class],
        'display_data' => ['title' => 'Delete Task', 'summary' => "Delete Task \"{$task->title}\"", 'fields' => [['label' => 'Name', 'value' => $task->title]]],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $shown = ($this->open)($action);
    $refused = $this->postJson(route('chat.proposals'), ['act' => 'editField', 'step' => $action->getKey(), 'code' => 'title', 'state' => $shown->json('state')])->assertOk();

    expect(collect($shown->json('card.steps.0.rows'))->where('canEdit', true)->all())->toBe([])
        ->and($refused->json('state.editingFieldCode'))->toBeNull()
        ->and($refused->json('openField'))->toBeNull();
});

it('surfaces a failure when the assignee left the workspace between proposal and approval', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);

    $action = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => null,
        'action_class' => 'App\\Actions\\Task\\CreateTask',
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'task',
        'action_data' => ['title' => 'Follow up call', 'assignee_ids' => [(string) $member->getKey()]],
        'display_data' => ['title' => 'Create Task', 'summary' => 'Create task "Follow up call"', 'fields' => []],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $this->workspace->users()->detach($member);

    $failed = ($this->decide)($action);

    expect(($this->eventNames)($failed))->toContain('proposal:resolve-failed')
        ->and($failed->json('errors.resolve'))->toBeString()
        ->and(Task::query()->where('title', 'Follow up call')->exists())->toBeFalse()
        ->and($action->fresh()->status)->toBe(PendingActionStatus::Pending)
        ->and($action->fresh()->result_data['last_error'] ?? null)->toBeString()->not->toBe('');
});

it('says on the card why an approval failed, so it is never a silent no-op', function (): void {
    $action = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => null,
        'action_class' => 'App\\Actions\\Task\\CreateTask',
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'task',
        'action_data' => ['title' => 'Ghost assignee', 'assignee_ids' => [(string) User::factory()->create()->getKey()]],
        'display_data' => ['title' => 'Create Task', 'summary' => 'Create task "Ghost assignee"', 'fields' => []],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    expect(($this->decide)($action)->json('errors.resolve'))->toContain('not in your workspace');
});

it('links an approved custom attribute to its settings page', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::customAttribute($this->user, 'people', 'Age', 'number');

    $record = ($this->decide)($action)->collect('events')->firstWhere('name', 'proposal:resolved')['detail']['record'] ?? null;

    expect($record)->toMatchArray(['type' => 'custom_attribute', 'label' => 'Age'])
        ->and((string) $record['url'])->toContain('currentEntityType=people');
});

it('surfaces a readable error on the card when the field name was taken after the proposal', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::customAttribute($this->user, 'people', 'Age', 'number');

    CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Age',
        'code' => 'age',
        'type' => 'number',
    ]);

    $failed = ($this->decide)($action);

    expect(($this->eventNames)($failed))->toContain('proposal:resolve-failed')
        ->and($failed->json('errors.resolve'))->toBeString()
        ->and($action->fresh()->status)->toBe(PendingActionStatus::Pending)
        ->and(CustomAttribute::query()->withoutGlobalScopes()->where('entity_type', 'people')->where('name', 'Age')->count())->toBe(1);
});

it('never puts a database error message on the card or in the transcript', function (): void {
    Bus::fake();

    $action = ProposalCardFixture::proposal($this->user, ['name' => null], ['title' => 'Create Company', 'summary' => 'Create a company']);

    $failed = ($this->decide)($action);
    $shown = $failed->getContent();

    expect(($this->eventNames)($failed))->toContain('proposal:resolve-failed')->not->toContain('proposal:resolved')
        ->and($failed->json('errors.resolve'))->toBe('This change could not be saved. Please try again.')
        ->and($shown)->not->toContain('SQLSTATE')
        ->and($shown)->not->toContain('insert into')
        ->and($shown)->not->toContain('Connection: pgsql')
        ->and($shown)->not->toContain('companies');

    expect($action->fresh()->status)->toBe(PendingActionStatus::Pending);
    expect(Company::query()->where('workspace_id', $this->workspace->getKey())->count())->toBe(0);
});

it('leaves the winning approval untouched when a second tab approves the same proposal', function (): void {
    Bus::fake();

    $action = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => null,
        'action_class' => CreateCompany::class,
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'company',
        'action_data' => ['name' => 'Fabrikam Inc'],
        'display_data' => ['title' => 'Create Company', 'summary' => 'Create company "Fabrikam Inc"', 'fields' => []],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);
    $winningResult = ['id' => '01ff0000000000000000000001', 'type' => 'company'];

    $secondTab = ($this->open)($action);

    $firstTabWins = true;
    PendingAction::retrieved(function (PendingAction $loaded) use (&$firstTabWins, $action, $winningResult): void {
        if (! $firstTabWins || $loaded->getKey() !== $action->getKey()) {
            return;
        }

        $firstTabWins = false;
        PendingAction::query()->whereKey($action->getKey())->update([
            'status' => PendingActionStatus::Approved,
            'resolved_at' => now(),
            'result_data' => $winningResult,
        ]);
    });

    $this->postJson(route('chat.proposals'), ['act' => 'createCurrent', 'state' => $secondTab->json('state')])->assertOk();

    expect($firstTabWins)->toBeFalse()
        ->and($action->fresh()->status)->toBe(PendingActionStatus::Approved)
        ->and($action->fresh()->result_data)->toBe($winningResult)
        ->and(Company::query()->where('name', 'Fabrikam Inc')->exists())->toBeFalse();
});

it('tells an approver demoted since the proposal that their role no longer allows it, and writes nothing', function (): void {
    Bus::fake();

    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member->fresh());

    $result = resolve(CreateCompanyTool::class)->handle(new Request(['records' => [['name' => 'Demoted Co']]]));

    expect($result)->toContain('pending_action');

    $action = PendingAction::query()->where('user_id', $member->getKey())->sole();

    $shown = ($this->open)($action);

    $this->workspace->users()->updateExistingPivot($member->getKey(), ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($member->fresh());

    $failed = $this->postJson(route('chat.proposals'), ['act' => 'createCurrent', 'state' => $shown->json('state')])->assertOk();

    expect(($this->eventNames)($failed))->toContain('proposal:resolve-failed')->not->toContain('proposal:resolved')
        ->and($failed->json('errors.resolve'))->toBe(__('You no longer have permission to make this change.'))
        ->and($action->fresh()->result_data['last_error'] ?? null)->toBe(__('You no longer have permission to make this change.'))
        ->and($action->fresh()->status)->toBe(PendingActionStatus::Pending)
        ->and(Company::query()->where('name', 'Demoted Co')->exists())->toBeFalse();
});
