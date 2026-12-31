<?php

declare(strict_types=1);

use App\Filament\Pages\Workspace\CustomAttributes;
use App\Filament\Pages\Workspace\Members;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Http\Controllers\RecordRedirectController;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\ProposalPlanService;
use Relaticle\Chat\Tools\Task\CreateTaskTool;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(RecordRedirectController::class);

dataset('mapped record types', [
    'company' => ['company', Company::class],
    'people' => ['people', People::class],
    'opportunity' => ['opportunity', Opportunity::class],
    'task' => ['task', Task::class],
    'note' => ['note', Note::class],
]);

it('redirects to the exact panel url for each mapped type', function (string $type, string $modelClass): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $record = $modelClass::factory()->for($workspace)->create();

    $expectedUrl = match ($type) {
        'company' => CompanyResource::getUrl('view', ['record' => $record->getKey()], panel: 'app', tenant: $workspace),
        'people' => PeopleResource::getUrl('view', ['record' => $record->getKey()], panel: 'app', tenant: $workspace),
        'opportunity' => OpportunityResource::getUrl('view', ['record' => $record->getKey()], panel: 'app', tenant: $workspace),
        'task' => TaskResource::getUrl('index', ['task' => $record->getKey()], panel: 'app', tenant: $workspace),
        'note' => NoteResource::getUrl('index', [
            'tableAction' => EditAction::getDefaultName(),
            'tableActionRecord' => $record->getKey(),
        ], panel: 'app', tenant: $workspace),
    };

    $this->actingAs($user)
        ->get("/r/{$type}/{$record->getKey()}")
        ->assertRedirect($expectedUrl);
})->with('mapped record types');

it("redirects to the record's own workspace panel when the record belongs to a non-current workspace", function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $currentWorkspace = $user->currentWorkspace;

    $otherWorkspace = Workspace::factory()->create(['user_id' => $user->getKey()]);
    $user->workspaces()->attach($otherWorkspace, ['role' => 'admin']);

    $company = Company::factory()->for($otherWorkspace)->create();

    $expectedUrl = CompanyResource::getUrl('view', ['record' => $company->getKey()], panel: 'app', tenant: $otherWorkspace);

    $this->actingAs($user)
        ->get("/r/company/{$company->getKey()}")
        ->assertRedirect($expectedUrl);

    expect($expectedUrl)->toContain($otherWorkspace->slug)
        ->and($expectedUrl)->not->toContain($currentWorkspace->slug);
});

it('shows a gone page for a soft deleted record in the user workspace', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $company = Company::factory()->for($workspace)->create();
    $company->delete();

    $this->actingAs($user)
        ->get("/r/company/{$company->getKey()}")
        ->assertStatus(410)
        ->assertViewIs('chat::record-gone')
        ->assertSee(__('This record no longer exists'));

    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    Feature::flushCache();

    $this->get("/r/company/{$company->getKey()}")
        ->assertStatus(410)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Steps/Notice')
            ->where('notice', 'record_gone')
            ->where('strings.heading', __('This record no longer exists')));
});

it('404s for a record outside every workspace the user belongs to', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $other = Company::factory()->create(); // unrelated workspace

    $this->actingAs($user)->get("/r/company/{$other->getKey()}")->assertNotFound();
});

it('still 404s a soft deleted record outside every workspace the user belongs to', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $other = Company::factory()->create(); // unrelated workspace
    $other->delete();

    $this->actingAs($user)->get("/r/company/{$other->getKey()}")->assertNotFound();
});

it('404s for an unknown type', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $this->actingAs($user)->get('/r/wormhole/123')->assertNotFound();
});

it('404s for an authenticated request to a well-formed but nonexistent record id', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $this->actingAs($user)->get('/r/company/'.(string) Str::ulid())->assertNotFound();
});

it('requires auth', function (): void {
    $this->get('/r/company/123')->assertRedirect(route('login'));
});

it('redirects to the management page for an own custom attribute', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    TenantContextService::setTenantId($user->currentWorkspace->getKey());

    $field = CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $user->currentWorkspace->getKey(),
        'entity_type' => 'people',
    ]);

    TenantContextService::setTenantId(null);

    $expectedUrl = CustomAttributes::getUrl(panel: 'app', tenant: $user->currentWorkspace).'?'.http_build_query([
        'currentEntityType' => 'people',
    ]);

    $this->actingAs($user)
        ->get("/r/custom_attribute/{$field->getKey()}")
        ->assertRedirect($expectedUrl);
});

it('redirects a workspace invitation reference straight to the Members page', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $expectedUrl = Members::getUrl(panel: 'app', tenant: $workspace);

    $this->actingAs($user)
        ->get('/r/workspace_invitations/'.(string) Str::ulid())
        ->assertRedirect($expectedUrl);
});

it('404s for an email reference, which has no record page to open', function (string $type): void {
    config()->set('relaticle.features.email_integration', true);
    Feature::flushCache();

    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user)->get("/r/{$type}/".(string) Str::ulid())->assertNotFound();
})->with(['emails', 'email_drafts']);

it('404s for a custom attribute belonging to another workspace', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    TenantContextService::setTenantId($owner->currentWorkspace->getKey());

    $field = CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $owner->currentWorkspace->getKey(),
        'entity_type' => 'people',
    ]);

    TenantContextService::setTenantId(null);

    $stranger = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($stranger)->get("/r/custom_attribute/{$field->getKey()}")->assertNotFound();
});

/** @param  list<string>  $titles */
function proposeTasksForRedirect(User $user, array $titles): PendingAction
{
    test()->actingAs($user);
    Filament::setTenant($user->currentWorkspace);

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

    resolve(CreateTaskTool::class)
        ->setConversationId($conversationId)
        ->setTurnId((string) Str::ulid())
        ->handle(new Request(['records' => array_map(static fn (string $title): array => ['title' => $title], $titles)]));

    return PendingAction::query()->where('conversation_id', $conversationId)->sole();
}

it('opens the record an approved proposal created when the link carries the proposal id', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $proposal = proposeTasksForRedirect($user, ['Call Jane']);
    resolve(ProposalPlanService::class)->approveAll($proposal, $user);
    $task = Task::query()->where('title', 'Call Jane')->sole();

    $this->actingAs($user)
        ->get("/r/task/{$proposal->getKey()}")
        ->assertRedirect(TaskResource::getUrl('index', ['task' => $task->getKey()], panel: 'app', tenant: $user->currentWorkspace));
});

it('shows the gone page when the record a proposal created was deleted since', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $proposal = proposeTasksForRedirect($user, ['Call Jane']);
    resolve(ProposalPlanService::class)->approveAll($proposal, $user);
    Task::query()->where('title', 'Call Jane')->sole()->delete();

    $this->actingAs($user)->get("/r/task/{$proposal->getKey()}")->assertGone();
});

it('404s for a proposal id that names no single record', function (Closure $decide, string $type): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $proposal = proposeTasksForRedirect($user, ['Call Jane', 'Send the contract']);
    $decide($proposal, $user);

    $this->actingAs($user)->get("/r/{$type}/{$proposal->getKey()}")->assertNotFound();
})->with([
    'a proposal still pending' => [fn (PendingAction $proposal, User $user): null => null, 'task'],
    'a discarded proposal' => [fn (PendingAction $proposal, User $user) => resolve(PendingActionService::class)->reject($proposal, $user), 'task'],
    'a proposal that created two records' => [fn (PendingAction $proposal, User $user) => resolve(ProposalPlanService::class)->approveAll($proposal, $user), 'task'],
]);

it('404s for an approved proposal linked under another record type', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $proposal = proposeTasksForRedirect($user, ['Call Jane']);
    resolve(ProposalPlanService::class)->approveAll($proposal, $user);

    $this->actingAs($user)->get("/r/company/{$proposal->getKey()}")->assertNotFound();
});

it('404s for an approved proposal that belongs to someone else', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $proposal = proposeTasksForRedirect($owner, ['Call Jane']);
    resolve(ProposalPlanService::class)->approveAll($proposal, $owner);

    $this->actingAs(User::factory()->withPersonalWorkspace()->create())
        ->get("/r/task/{$proposal->getKey()}")
        ->assertNotFound();
});
