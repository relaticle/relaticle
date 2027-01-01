<?php

declare(strict_types=1);

use App\Contracts\Billing as BillingContract;
use App\Enums\WorkspaceRole;
use App\Features\Billing as BillingFeature;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Services\NoBilling;
use App\Web\Frame\Presenters\AccountMenus;
use App\Web\Settings\Enums\SettingsPage;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\StripeBilling;

mutates(AccountMenus::class, NoBilling::class, SettingsMenu::class, SettingsPage::class, StripeBilling::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->as = function (?WorkspaceRole $role): User {
        if (! $role instanceof WorkspaceRole) {
            return $this->user;
        }

        $member = User::factory()->create();
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);
        $this->actingAs($member);

        return $member;
    };
    $this->menu = fn (string $route = 'app.workspace'): Collection => collect($this->get(route($route, $this->workspace))->assertOk()->inertiaProps('menu'));
    $this->workspaceMenu = fn (): array => $this->get(route('app.workspace', $this->workspace))->assertOk()->inertiaProps('frame.workspaceMenu');
});

it('lists the workspace pages each role can open beside a page, with billing for the owner', function (?WorkspaceRole $role, array $labels): void {
    withHostedBilling();
    ($this->as)($role);

    expect(($this->menu)()->pluck('label')->all())->toBe($labels);
})->with([
    'owner' => [null, ['General', 'Members', 'Custom attributes', 'Email and Calendar', 'Import History', 'Activity', 'Billing']],
    'admin' => [WorkspaceRole::Admin, ['General', 'Members', 'Custom attributes', 'Email and Calendar', 'Import History', 'Activity']],
    'member' => [WorkspaceRole::Member, ['General', 'Email and Calendar', 'Import History']],
    'viewer' => [WorkspaceRole::Viewer, ['General', 'Email and Calendar']],
]);

it('opens the pages the menu offers a role and refuses the others', function (?WorkspaceRole $role, array $open): void {
    ($this->as)($role);
    $pages = ['app.workspace', 'app.workspace.members', 'app.workspace.custom-attributes', 'app.workspace.email', 'app.workspace.email.privacy', 'app.import-history', 'app.workspace.activity'];

    $statuses = collect($pages)->mapWithKeys(fn (string $page): array => [$page => $this->get(route($page, $this->workspace))->status()])->all();

    expect($statuses)->toBe(collect($pages)->mapWithKeys(fn (string $page): array => [$page => in_array($page, $open, true) ? 200 : 403])->all());
})->with([
    'owner' => [null, ['app.workspace', 'app.workspace.members', 'app.workspace.custom-attributes', 'app.workspace.email', 'app.workspace.email.privacy', 'app.import-history', 'app.workspace.activity']],
    'admin' => [WorkspaceRole::Admin, ['app.workspace', 'app.workspace.members', 'app.workspace.custom-attributes', 'app.workspace.email', 'app.workspace.email.privacy', 'app.import-history', 'app.workspace.activity']],
    'member' => [WorkspaceRole::Member, ['app.workspace', 'app.workspace.email', 'app.import-history']],
    'viewer' => [WorkspaceRole::Viewer, ['app.workspace', 'app.workspace.email']],
]);

it('marks only the page that is open, and the email page for each page below it', function (string $route, array $parameters, string $label): void {
    $menu = collect($this->get(route($route, [$this->workspace, ...$parameters]))->assertOk()->inertiaProps('menu'));

    expect($menu->where('isActive', true)->pluck('label')->all())->toBe([$label]);
})->with([
    'general' => ['app.workspace', [], 'General'],
    'members' => ['app.workspace.members', [], 'Members'],
    'custom attributes' => ['app.workspace.custom-attributes', [], 'Custom attributes'],
    'email' => ['app.workspace.email', [], 'Email and Calendar'],
    'email privacy' => ['app.workspace.email.privacy', [], 'Email and Calendar'],
    'import history' => ['app.import-history', [], 'Import History'],
    'activity' => ['app.workspace.activity', [], 'Activity'],
]);

it('keeps the workspace pages under the workspace address and serves no old one', function (): void {
    $base = url("/app/{$this->workspace->slug}/workspace");

    expect(route('app.workspace.members', $this->workspace))->toBe("{$base}/members")
        ->and(route('app.workspace.custom-attributes', $this->workspace))->toBe("{$base}/custom-attributes")
        ->and(route('app.workspace.email', $this->workspace))->toBe("{$base}/email")
        ->and(route('app.workspace.email.privacy', $this->workspace))->toBe("{$base}/email/privacy")
        ->and(route('app.workspace.activity', $this->workspace))->toBe("{$base}/activity")
        ->and(Route::has('app.custom-attributes'))->toBeFalse()
        ->and(Route::has('app.email-settings.pages.accounts'))->toBeFalse();

    $this->get("{$base}/email/templates")->assertNotFound();
});

it('drops billing from both menus when nothing bills the workspace', function (bool $isFeatureOn): void {
    withHostedBilling();
    $isFeatureOn ? app()->instance(BillingContract::class, new NoBilling) : Feature::define(BillingFeature::class, false);
    Feature::purge(BillingFeature::class);

    expect(($this->menu)()->pluck('label'))->not->toContain('Billing')
        ->and(array_column(($this->workspaceMenu)()['before'], 'name'))->toBe(['profile']);
})->with([
    'the feature is off' => [false],
    'no provider offers a page' => [true],
]);

it('opens workspace settings from the workspace menu on the general page, with billing below it for the owner', function (?WorkspaceRole $role, array $before): void {
    withHostedBilling();
    ($this->as)($role);

    $menu = ($this->workspaceMenu)();

    expect(array_column($menu['before'], 'name'))->toBe($before)
        ->and($menu['before'][0])->label->toBe(__('workspaces.edit_workspace'))->url->toBe(route('app.workspace', $this->workspace))
        ->and(array_column($menu['after'], 'name'))->toBe(['register']);
})->with([
    'owner' => [null, ['profile', 'billing']],
    'admin' => [WorkspaceRole::Admin, ['profile']],
    'member' => [WorkspaceRole::Member, ['profile']],
    'viewer' => [WorkspaceRole::Viewer, ['profile']],
]);

it('still opens workspace settings on the general page for a viewer while email is off', function (): void {
    withHostedBilling();
    Feature::define(EmailIntegration::class, false);
    ($this->as)(WorkspaceRole::Viewer);

    expect(($this->workspaceMenu)()['before'][0]['url'])->toBe(route('app.workspace', $this->workspace))
        ->and(($this->menu)()->pluck('label')->all())->toBe(['General']);
});

it('sends the retired addresses on to their workspace pages for good', function (?string $old, string $page): void {
    $this->get(route('app.moved.team', ['workspace' => $this->workspace->slug, 'page' => $old]))
        ->assertStatus(301)
        ->assertRedirect(route($page, $this->workspace));
})->with([
    'general' => [null, 'app.workspace'],
    'members' => ['members', 'app.workspace.members'],
    'activity' => ['activity', 'app.workspace.activity'],
    'custom attributes' => ['custom-attributes', 'app.workspace.custom-attributes'],
]);

it('sends on only the retired addresses it knows', function (): void {
    $this->get("/app/{$this->workspace->slug}/team/billing")->assertNotFound();
});

it('keeps the workspace settings from a stranger', function (string $page): void {
    $this->actingAs(User::factory()->withWorkspace()->create())->get(route($page, $this->workspace))->assertNotFound();
})->with(['app.workspace', 'app.workspace.members', 'app.workspace.custom-attributes', 'app.workspace.email', 'app.import-history', 'app.workspace.activity']);
