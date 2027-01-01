<?php

declare(strict_types=1);

use App\Models\User;
use App\Rules\WithoutWebLink;
use App\Support\WorkspaceUrlPrefix;
use App\Web\Onboarding\ViewModels\NewWorkspaceViewModel;
use App\Web\Workspaces\Controllers\WorkspaceController;
use App\Web\Workspaces\ViewModels\WorkspaceViewModel;
use Illuminate\Support\Uri;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

mutates(NewWorkspaceViewModel::class, WithoutWebLink::class, WorkspaceController::class, WorkspaceUrlPrefix::class, WorkspaceViewModel::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->save = fn (string $name, ?string $slug = null): TestResponse => $this->put("/app/{$this->workspace->slug}/frame/workspace", ['name' => $name, 'slug' => $slug ?? $this->workspace->slug]);
});

it('refuses a name that carries a web link', function (string $name): void {
    $before = $this->workspace->name;

    ($this->save)($name)->assertSessionHasErrorsIn('updateWorkspaceName', 'name');

    expect($this->workspace->fresh()->name)->toBe($before);
})->with([
    'Вам одобрено. Войдите-HTTPS://example.com',
    'Log in at WWW.example.com',
    'Claim today: calendar.example.com/abc123',
    'Write to tg://resolve?domain=example',
]);

it('takes a name after a plain domain or with a slash', function (string $name): void {
    ($this->save)($name)->assertSessionHasNoErrors();

    expect($this->workspace->fresh()->name)->toBe($name);
})->with(['Acme.ai', 'Smith & Co. / Berlin', 'R&D/Ops', 'St. John/Mary']);

it('refuses an address shorter than three characters', function (): void {
    $before = $this->workspace->slug;

    ($this->save)('Test Workspace', 'ab')->assertSessionHasErrorsIn('updateWorkspaceName', 'slug');

    expect($this->workspace->fresh()->slug)->toBe($before);
});

it('shows the address of the app before the address of the workspace, on its page and on a new one', function (): void {
    $prefix = Uri::of((string) config('app.url'))->host().'/app/';

    expect(WorkspaceUrlPrefix::get())->toBe($prefix);
    $this->get("/app/{$this->workspace->slug}/workspace")->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('workspace.prefix', $prefix));
    $this->get(route('app.new'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('prefix', $prefix));
});
