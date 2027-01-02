<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Resources\CompanyResource;
use App\Livewire\App\CommandMenu;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\TaskAssignedNotification;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;

mutates(CommandMenu::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
});

it('opens a create form with the typed name and the usual defaults', function (): void {
    livewire(CommandMenu::class)
        ->mountAction('createCompany', ['name' => 'google'])
        ->assertActionDataSet(['name' => 'google', 'account_owner_id' => $this->user->getKey()]);
});

it('fills the title of a task or a note', function (string $action): void {
    livewire(CommandMenu::class)
        ->mountAction($action, ['name' => 'Call Halden'])
        ->assertActionDataSet(['title' => 'Call Halden', 'relations' => []]);
})->with(['createTask', 'createNote']);

it('links a new note to the chosen record', function (string $type, string $model, string $relation): void {
    $record = $model::factory()->for($this->workspace)->create(['name' => 'Halden Solar']);

    livewire(CommandMenu::class)
        ->mountAction('createNote', ['type' => $type, 'id' => (string) $record->getKey()])
        ->assertActionDataSet(['relations' => ["{$type}:{$record->getKey()}"]])
        ->setActionData(['title' => 'Site visit'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNoRedirect();

    $note = Note::query()->sole();

    expect($note->{$relation}->modelKeys())->toBe([$record->getKey()])
        ->and($note->workspace_id)->toBe($this->workspace->getKey())
        ->and($note->creator_id)->toBe($this->user->getKey());
})->with([
    'company' => ['company', Company::class, 'companies'],
    'person' => ['people', People::class, 'people'],
    'opportunity' => ['opportunity', Opportunity::class, 'opportunities'],
]);

it('links a new task to the chosen record', function (): void {
    $company = Company::factory()->for($this->workspace)->create();

    livewire(CommandMenu::class)
        ->mountAction('createTask', ['type' => 'company', 'id' => (string) $company->getKey()])
        ->setActionData(['title' => 'Call Halden'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Task::query()->sole()->companies->modelKeys())->toBe([$company->getKey()]);
});

it('keeps the linked record when one more is created right after', function (string $action, string $model): void {
    $company = Company::factory()->for($this->workspace)->create();

    livewire(CommandMenu::class)
        ->mountAction($action, ['type' => 'company', 'id' => (string) $company->getKey()])
        ->setActionData(['title' => 'First'])
        ->callMountedAction(['another' => true])
        ->assertActionDataSet(['title' => null])
        ->setActionData(['title' => 'Second'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($model::query()->where('title', 'Second')->sole()->companies->modelKeys())->toBe([$company->getKey()]);
})->with([['createNote', Note::class], ['createTask', Task::class]]);

it('creates a note without a record', function (): void {
    livewire(CommandMenu::class)
        ->callAction('createNote', ['title' => 'Site visit'])
        ->assertHasNoFormErrors();

    expect(Note::query()->sole()->companies)->toBeEmpty();
});

it('links nothing when the chosen record is gone or belongs to another workspace', function (): void {
    $foreign = Company::factory()->for(Workspace::factory()->create())->create();
    $deleted = Company::factory()->for($this->workspace)->create();
    $deleted->delete();

    foreach ([$foreign, $deleted] as $record) {
        livewire(CommandMenu::class)
            ->mountAction('createNote', ['type' => 'company', 'id' => (string) $record->getKey()])
            ->assertActionDataSet(['relations' => []]);
    }
});

it('refuses a create form to a viewer', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer->refresh());

    foreach (['createTask', 'createNote', 'createCompany', 'createPeople', 'createOpportunity'] as $action) {
        livewire(CommandMenu::class)->assertActionHidden($action);
    }
});

it('opens a new company on its own page', function (): void {
    $menu = livewire(CommandMenu::class)
        ->callAction('createCompany', ['name' => 'Halden Solar'])
        ->assertHasNoFormErrors();

    $menu->assertRedirect(CompanyResource::getUrl('view', ['record' => Company::query()->where('name', 'Halden Solar')->sole()]));
});

it('refreshes the page it stays on, and not the one it leaves', function (): void {
    livewire(CommandMenu::class)
        ->callAction('createCompany', ['name' => 'Halden Solar'])
        ->assertNotDispatched('ai-write-completed');

    livewire(CommandMenu::class)
        ->mountAction('createCompany')
        ->setActionData(['name' => 'Kovra Systems'])
        ->callMountedAction(['another' => true])
        ->assertDispatched('ai-write-completed');

    livewire(CommandMenu::class)
        ->callAction('createTask', ['title' => 'Call Halden'])
        ->assertDispatched('ai-write-completed')
        ->assertDispatched('related-record-created');
});

it('tells a new assignee about their task', function (): void {
    Notification::fake();
    $assignee = User::factory()->create();
    $this->workspace->users()->attach($assignee, ['role' => WorkspaceRole::Member->value]);

    livewire(CommandMenu::class)
        ->callAction('createTask', ['title' => 'Call Halden', 'assignees' => [$assignee->getKey()]])
        ->assertHasNoFormErrors();

    Notification::assertSentTo($assignee, TaskAssignedNotification::class);
});

it('opens a visible meeting and refuses another', function (): void {
    $mailbox = fn (User $user): ConnectedAccount => ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $user->id]));
    $own = Meeting::factory()->create(['workspace_id' => $this->workspace->id, 'connected_account_id' => $mailbox($this->user)->id, 'title' => 'Halden kickoff']);
    $hidden = Meeting::factory()->create(['workspace_id' => $this->workspace->id, 'connected_account_id' => $mailbox(User::factory()->create())->id]);

    livewire(CommandMenu::class)
        ->call('openMeeting', (string) $own->getKey())
        ->assertActionMounted('view')
        ->assertMountedActionModalSee('Halden kickoff');
    livewire(CommandMenu::class)->call('openMeeting', (string) $hidden->getKey())->assertNotFound();
});
