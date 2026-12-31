<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Filament\Pages\AccessTokens;
use App\Filament\Pages\AllSettings;
use App\Filament\Pages\Appearance;
use App\Filament\Pages\EditProfile;
use App\Filament\Pages\NotificationPreferences;
use App\Filament\Pages\Security;
use App\Models\User;
use App\Web\Account\Controllers\AppearanceController;
use App\Web\Account\ViewModels\AppearanceViewModel;
use App\Web\Frame\Presenters\MenuLink;
use App\Web\Settings\Controllers\AllSettingsController;
use App\Web\Settings\Presenters\SettingsMenu;
use App\Web\Settings\ViewModels\AllSettingsViewModel;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Filament\Pages\AssistantSettings;

mutates(AllSettingsController::class, AllSettingsViewModel::class, AppearanceController::class, AppearanceViewModel::class, MenuLink::class, SettingsMenu::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    Feature::for(null)->activate(EmailIntegration::class);

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->home = "/app/{$this->workspace->slug}";
});

it('lists the settings a role can open', function (WorkspaceRole $role, array $pages): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);

    $this->actingAs($member)->get("{$this->home}/settings/all")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Settings/All')
        ->where('groups.0.label', 'Your account')
        ->where('groups.0.links', fn (Collection $links): bool => $links->pluck('label')->all() === ['Profile', 'Security', 'Notifications', 'Rela', 'Access Tokens', 'Appearance'])
        ->where('groups.1.label', $this->workspace->name)
        ->where('groups.1.links', fn (Collection $links): bool => $links->pluck('label')->all() === $pages));
})->with([
    'admin' => [WorkspaceRole::Admin, ['General', 'Members', 'Custom attributes', 'Email and Calendar', 'Import History', 'Activity']],
    'member' => [WorkspaceRole::Member, ['General', 'Email and Calendar', 'Import History']],
    'viewer' => [WorkspaceRole::Viewer, ['General', 'Email and Calendar']],
]);

it('leaves the access tokens out of every menu while the API is off', function (string $path, string $links): void {
    config()->set('jetstream.features', []);

    $this->get($this->home.$path)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where($links, fn (Collection $links): bool => $links->isNotEmpty() && $links->doesntContain('label', 'Access Tokens')));
})->with([
    'the list of all settings' => ['/settings/all', 'groups.0.links'],
    'the menu beside a page' => ['/settings/appearance', 'menu'],
]);

it('marks the open page in the menu beside it', function (): void {
    $this->get("{$this->home}/settings/appearance")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Account/Appearance')
        ->where('menu', fn (Collection $links): bool => $links->where('isActive', true)->pluck('url')->all() === [Appearance::getUrl(tenant: $this->workspace)])
        ->where('frame.settingsUrl', AllSettings::getUrl(tenant: $this->workspace)));
});

it('offers each theme and accent in the language of the member', function (): void {
    $this->user->forceFill(['locale' => 'de'])->save();

    $this->get("{$this->home}/settings/appearance")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('themes', ['system', 'light', 'dark'])
        ->has('accents', 9)
        ->where('accents.0.name', null)
        ->where('accents.1', ['name' => 'Blue', 'label' => 'Blau', 'color' => '#2563EB'])
        ->where('strings.title', 'Erscheinungsbild'));
});

it('leads the short address of the settings to the profile in React', function (): void {
    $this->followingRedirects()->get("{$this->home}/settings")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Account/Profile'));
});

it('visits the settings that are in React without a new document', function (): void {
    $this->get("{$this->home}/settings/all")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where(
        'frame.reactPages',
        fn (Collection $patterns): bool => collect(['/settings/all', '/settings/appearance', '/settings/profile', '/settings/security', '/settings/notifications', '/settings/assistant', '/settings/access-tokens'])->every(fn (string $path): bool => $patterns->contains(fn (string $pattern): bool => preg_match("~{$pattern}~", $this->home.$path) === 1)),
    ));
});

it('keeps the old settings for a workspace that is not on React', function (string $path, string $page): void {
    config()->set('relaticle.features.react_pages', []);

    $this->get($this->home.$path)->assertOk()->assertSeeLivewire($page);
})->with([
    ['/settings/all', AllSettings::class],
    ['/settings/appearance', Appearance::class],
    ['/settings/profile', EditProfile::class],
    ['/settings/security', Security::class],
    ['/settings/notifications', NotificationPreferences::class],
    ['/settings/assistant', AssistantSettings::class],
    ['/settings/access-tokens', AccessTokens::class],
]);

it('keeps the settings of a workspace from a stranger and a guest', function (string $path): void {
    $this->actingAs(User::factory()->withWorkspace()->create())->get($this->home.$path)->assertNotFound();

    auth()->logout();
    $this->get($this->home.$path)->assertRedirect(Filament::getLoginUrl());
})->with(['/settings/all', '/settings/appearance', '/settings/profile', '/settings/security', '/settings/notifications', '/settings/assistant', '/settings/access-tokens']);

it('takes no change of an account from a guest, a stranger or an open page of the old app', function (): void {
    $save = fn (): TestResponse => $this->putJson("{$this->home}/frame/account/notifications", ['type' => 'task_assigned', 'channel' => 'email', 'isOn' => true]);

    config()->set('relaticle.features.react_pages', []);
    $save()->assertGone();

    $stranger = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey(), $stranger->current_workspace_id]);
    $this->actingAs($stranger);
    $save()->assertNotFound();

    auth()->logout();
    $save()->assertUnauthorized();
});
