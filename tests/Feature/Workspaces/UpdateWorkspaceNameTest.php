<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Pages\CreateWorkspace;
use App\Livewire\App\Workspaces\UpdateWorkspaceName;
use App\Models\User;
use App\Models\Workspace;
use App\Rules\WithoutWebLink;
use App\Support\WorkspaceUrlPrefix;
use App\Web\Workspaces\Controllers\WorkspaceController;
use Filament\Facades\Filament;
use Illuminate\Support\Uri;
use Livewire\Livewire;

mutates(WorkspaceController::class, WorkspaceUrlPrefix::class, WithoutWebLink::class);

test('workspace name and slug can be updated', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'New Name', 'slug' => 'new-name'])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasNoFormErrors();

    $workspace = $user->currentWorkspace->fresh();

    expect($workspace->name)->toBe('New Name')
        ->and($workspace->slug)->toBe('new-name');
});

test('a workspace cannot be renamed to a name with a web link', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());
    $workspace = $user->currentWorkspace;
    $component = Livewire::test(UpdateWorkspaceName::class, ['workspace' => $workspace]);

    $names = [
        'Вам одобрено. Войдите-HTTPS://example.com',
        'Log in at WWW.example.com',
        'Claim today: calendar.example.com/abc123',
        'Write to tg://resolve?domain=example',
    ];

    foreach ($names as $name) {
        $component
            ->fillForm(['name' => $name, 'slug' => $workspace->slug])
            ->call('updateWorkspaceName', $workspace)
            ->assertHasFormErrors(['name' => WithoutWebLink::class]);
    }

    expect($workspace->fresh()->name)->toBe($workspace->name);
});

test('a workspace can be named after a plain domain or with a slash', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());
    $workspace = $user->currentWorkspace;
    $component = Livewire::test(UpdateWorkspaceName::class, ['workspace' => $workspace]);

    foreach (['Acme.ai', 'Smith & Co. / Berlin', 'R&D/Ops', 'St. John/Mary'] as $name) {
        $component
            ->fillForm(['name' => $name, 'slug' => $workspace->slug])
            ->call('updateWorkspaceName', $workspace)
            ->assertHasNoFormErrors();

        expect($workspace->fresh()->name)->toBe($name);
    }
});

test('slug is required', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'Test Workspace', 'slug' => ''])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasFormErrors(['slug' => 'required']);
});

test('slug must be at least 3 characters', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'Test Workspace', 'slug' => 'ab'])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasFormErrors(['slug']);
});

test('slug must match valid format', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'Test Workspace', 'slug' => 'Invalid Slug!'])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasFormErrors(['slug']);
});

test('reserved slug is rejected on workspace update', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'Admin', 'slug' => 'admin'])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasFormErrors(['slug']);
});

test('slug must be unique across workspaces', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    Workspace::factory()->create(['slug' => 'taken-slug']);

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'Test Workspace', 'slug' => 'taken-slug'])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasFormErrors(['slug']);
});

test('workspace can keep its own slug on update', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $currentSlug = $user->currentWorkspace->slug;

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'Different Name', 'slug' => $currentSlug])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasNoFormErrors()
        ->assertNotified();
});

test('slug change triggers redirect and still notifies', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'New Name', 'slug' => 'completely-new-slug'])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();
});

test('same slug does not trigger redirect', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $currentSlug = $user->currentWorkspace->slug;

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->fillForm(['name' => 'Different Name', 'slug' => $currentSlug])
        ->call('updateWorkspaceName', $user->currentWorkspace)
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertNoRedirect();
});

test('the slug field is prefixed with the workspace address', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $panel = Filament::getPanel('app');
    $host = Uri::of((string) config('app.url'))->host();

    expect(WorkspaceUrlPrefix::get())->toBe($host.'/'.$panel->getPath().'/');

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $user->currentWorkspace])
        ->assertSuccessful()
        ->assertSee(WorkspaceUrlPrefix::get());
});

test('the create workspace wizard shows the same slug prefix', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->create());

    Livewire::test(CreateWorkspace::class)
        ->assertSuccessful()
        ->assertSee(WorkspaceUrlPrefix::get());
});

test('a non-owner sees the name and URL read-only and cannot save them', function (WorkspaceRole $role): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => $role->value]);

    $this->actingAs($member);

    Livewire::test(UpdateWorkspaceName::class, ['workspace' => $workspace])
        ->assertFormFieldDisabled('name')
        ->assertFormFieldDisabled('slug')
        ->assertSee(__('workspaces.sections.update_workspace_name.read_only'))
        ->assertDontSeeText(__('workspaces.actions.save'))
        ->call('updateWorkspaceName', $workspace)
        ->assertForbidden();

    expect($workspace->fresh()->name)->toBe($workspace->name);
})->with([WorkspaceRole::Admin, WorkspaceRole::Viewer]);
