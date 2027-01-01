<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Actions\DeleteEmailTemplatesAction;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Policies\EmailTemplatePolicy;

mutates(EmailTemplate::class, EmailTemplatePolicy::class, DeleteEmailTemplatesAction::class, ComposerTemplateController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

it('lets a workspace admin change and delete an orphaned shared template', function (): void {
    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => 'admin']);
    $admin->switchWorkspace($this->workspace);
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $admin->getKey(), 'workspace_id' => $this->workspace->getKey()]));

    $orphan = EmailTemplate::factory()->shared()->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => null,
        'name' => 'Left behind',
    ]);

    $this->actingAs($admin);

    $this->get(route('app.email', $this->workspace).'?tab=templates')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.data', fn (Collection $rows): bool => $rows->pluck('can', 'name')->all() === ['Left behind' => ['update' => true, 'delete' => true]]));

    $this->deleteJson("/app/{$this->workspace->slug}/frame/composer/templates", ['ids' => [$orphan->getKey()]])
        ->assertOk()
        ->assertJsonPath('status', 'success');

    expect(EmailTemplate::query()->whereKey($orphan->getKey())->exists())->toBeFalse();
});

it('denies template writes to a creator who no longer belongs to the workspace', function (): void {
    $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $otherWorkspace->users()->attach($this->user, ['role' => 'member']);

    $template = EmailTemplate::factory()->create([
        'workspace_id' => $otherWorkspace->id,
        'created_by' => $this->user->id,
    ]);

    expect($this->user->can('update', $template))->toBeTrue();

    $otherWorkspace->users()->detach($this->user);
    $this->user->unsetRelation('workspaces');

    expect($this->user->can('update', $template))->toBeFalse()
        ->and($this->user->can('delete', $template))->toBeFalse()
        ->and($this->user->can('forceDelete', $template))->toBeFalse()
        ->and($this->user->can('restore', $template))->toBeFalse();
});
