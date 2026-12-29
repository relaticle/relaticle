<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Workspace\Members;
use App\Filament\Resources\CompanyResource;
use App\Models\User;
use App\Policies\WorkspacePolicy;
use Filament\Facades\Filament;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Subscription;
use Relaticle\Cloud\Billing\Filament\Billing;
use Relaticle\Cloud\Billing\Filament\BillingPanelHooks;
use Relaticle\Cloud\Billing\SidebarBillingState;
use Relaticle\Cloud\Billing\StripeBilling;

mutates(WorkspacePolicy::class, SidebarBillingState::class, BillingPanelHooks::class, StripeBilling::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['trial_ends_at' => now()->addDays(9)])->save();
});

function billingSidebarFooterHtml(string $html): string
{
    $start = strpos($html, 'fi-sidebar-footer-activation');

    if ($start === false) {
        return '';
    }

    $end = strpos($html, 'action-modals', $start);

    return $end === false ? substr($html, $start) : substr($html, $start, $end - $start);
}

test('the owner sees both the invite row and the upgrade modal button', function (): void {
    withHostedBilling();

    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);

    $footer = billingSidebarFooterHtml($this->get(Dashboard::getUrl(tenant: $this->workspace))->assertOk()->getContent());

    expect($footer)
        ->toContain('open-invite-workspace-members')
        ->toContain(__('cloud::billing.sidebar.keep_pro'))
        ->toContain("id: 'upgrade-plan'");
});

test('an admin sees the invite row but no billing controls', function (): void {
    withHostedBilling();

    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    $this->actingAs($admin);
    Filament::setTenant($this->workspace);

    $footer = billingSidebarFooterHtml($this->get(Dashboard::getUrl(tenant: $this->workspace))->assertOk()->getContent());

    expect($footer)
        ->toContain('open-invite-workspace-members')
        ->not->toContain(Billing::getUrl())
        ->not->toContain("id: 'upgrade-plan'");
});

test('a member sees neither the invite row nor billing controls', function (): void {
    withHostedBilling();

    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($member);
    Filament::setTenant($this->workspace);

    $footer = billingSidebarFooterHtml($this->get(Dashboard::getUrl(tenant: $this->workspace))->assertOk()->getContent());

    expect($footer)
        ->not->toContain('open-invite-workspace-members')
        ->not->toContain(Members::getUrl())
        ->not->toContain(Billing::getUrl())
        ->not->toContain("id: 'upgrade-plan'");
});

test('the React pages get the same offer for the owner and none for an admin', function (): void {
    withHostedBilling();
    config()->set('relaticle.features.react_companies', [$this->workspace->getKey()]);
    $url = CompanyResource::getUrl(panel: 'app', tenant: $this->workspace);

    $this->actingAs($this->owner)->get($url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('frame.billing.action', __('cloud::billing.sidebar.keep_pro'))
        ->where('frame.billing.isUrgent', false)
        ->where('frame.billing.url', null)
        ->where('frame.billing.modal', 'upgrade-plan'));

    Subscription::factory()->pastDue()->create(['workspace_id' => $this->workspace->getKey()]);

    $this->get($url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('frame.billing.isUrgent', true)
        ->where('frame.billing.url', Billing::getUrl(panel: 'app', tenant: $this->workspace))
        ->where('frame.billing.modal', null));

    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    $this->actingAs($admin)->get($url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('frame.billing', null));
});
