<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Policies\WorkspacePolicy;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Subscription;
use Relaticle\Cloud\Billing\SidebarBillingState;
use Relaticle\Cloud\Billing\StripeBilling;
use Relaticle\Cloud\Billing\UpgradeOffers;

mutates(WorkspacePolicy::class, SidebarBillingState::class, StripeBilling::class, UpgradeOffers::class);

beforeEach(function (): void {
    withHostedBilling();
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['trial_ends_at' => now()->addDays(9)])->save();
    $this->url = route('app.companies.index', $this->workspace);
});

it('offers the owner of a trial the plans, and leads to billing once a payment failed', function (): void {
    $this->actingAs($this->owner)->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('frame.canInvite', true)
        ->where('frame.billing.action', __('cloud::billing.sidebar.keep_pro'))
        ->where('frame.billing.isUrgent', false)
        ->where('frame.billing.url', null)
        ->where('frame.billing.opensPlans', true)
        ->has('frame.upgrade.plans'));

    Subscription::factory()->pastDue()->create(['workspace_id' => $this->workspace->getKey()]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('frame.billing.isUrgent', true)
        ->where('frame.billing.url', route('app.billing', $this->workspace))
        ->where('frame.billing.opensPlans', false));
});

it('offers an admin and a member no billing, and only the admin may invite', function (WorkspaceRole $role, bool $canInvite): void {
    $user = User::factory()->create();
    $this->workspace->users()->attach($user, ['role' => $role->value]);

    $this->actingAs($user)->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('frame.canInvite', $canInvite)
        ->where('frame.billing', null)
        ->where('frame.upgrade', null));
})->with([
    'admin' => [WorkspaceRole::Admin, true],
    'member' => [WorkspaceRole::Member, false],
]);
