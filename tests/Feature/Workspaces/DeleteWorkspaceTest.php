<?php

declare(strict_types=1);

use App\Contracts\Billing;
use App\Models\User;
use App\Services\NoBilling;
use App\Web\Workspaces\Controllers\WorkspaceDeletionController;
use App\Web\Workspaces\ViewModels\WorkspaceViewModel;
use Illuminate\Support\Facades\Notification;
use Laravel\Cashier\Subscription;
use Relaticle\Cloud\Billing\StripeBilling;

mutates(NoBilling::class, StripeBilling::class, WorkspaceDeletionController::class, WorkspaceViewModel::class);

beforeEach(function (): void {
    Notification::fake();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->deletion = fn (): ?array => $this->get("/app/{$this->workspace->slug}/workspace")->assertOk()->inertiaProps('deletion');
});

it('plans no deletion of a personal workspace', function (): void {
    $this->workspace->forceFill(['personal_workspace' => true])->save();

    $this->post("/app/{$this->workspace->slug}/frame/deletion")->assertSessionHasErrors('workspace');

    expect($this->workspace->refresh()->scheduled_deletion_at)->toBeNull();
});

it('adds the billing notice to the question for a subscribed workspace', function (): void {
    withHostedBilling();
    Subscription::factory()->active()->create(['workspace_id' => $this->workspace->getKey(), 'type' => 'default']);

    expect(($this->deletion)()['question'])
        ->toContain(__('workspaces.modals.delete_workspace.notice', ['days' => 30]))
        ->toContain((string) resolve(Billing::class)->deletionNotice($this->workspace));
});

it('asks only about the grace period while billing is off', function (): void {
    Subscription::factory()->active()->create(['workspace_id' => $this->workspace->getKey(), 'type' => 'default']);

    expect(($this->deletion)()['question'])->toBe(__('workspaces.modals.delete_workspace.notice', ['days' => 30]));
});

it('states the configured grace period', function (): void {
    config(['relaticle.deletion.grace_period_days' => 14]);

    expect(($this->deletion)())
        ->notice->toContain('after a 14-day grace period')->not->toContain('30-day')
        ->question->toContain('You will have 14 days to cancel');
});
