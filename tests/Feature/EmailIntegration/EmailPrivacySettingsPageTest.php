<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Actions\AddWorkspaceEmailVisibilityEntries;
use Relaticle\EmailIntegration\Actions\UpdateWorkspaceContactCreationSettingsAction;
use Relaticle\EmailIntegration\Actions\UpdateWorkspaceEmailVisibilityEntryAction;
use Relaticle\EmailIntegration\Data\NewAddresses;
use Relaticle\EmailIntegration\Enums\ContactCreationMode;
use Relaticle\EmailIntegration\Enums\EmailVisibilityEnforcement;
use Relaticle\EmailIntegration\Http\Controllers\EmailPrivacyController;
use Relaticle\EmailIntegration\Http\Controllers\EmailVisibilityController;
use Relaticle\EmailIntegration\Http\ViewModels\EmailPrivacyViewModel;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    EmailPrivacyController::class,
    EmailVisibilityController::class,
    EmailPrivacyViewModel::class,
    AddWorkspaceEmailVisibilityEntries::class,
    UpdateWorkspaceEmailVisibilityEntryAction::class,
    UpdateWorkspaceContactCreationSettingsAction::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->url = "/app/{$this->workspace->slug}/workspace/email/privacy";
});

it('opens the tab named in the url and falls back to visibility for an unknown tab', function (string $requested, string $expected): void {
    $this->get("{$this->url}?tab={$requested}")->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('EmailSettings/Privacy')
        ->where('title', __("filament/pages/email-privacy-settings.tabs.{$expected}"))
        ->has($expected === 'visibility' ? 'visibility' : 'creation'));
})->with([
    'retired sharing tab' => ['sharing', 'visibility'],
    'record creation' => ['record_creation', 'record_creation'],
    'unknown' => ['outbox', 'visibility'],
]);

it('explains each enforcement level and each record creation mode', function (): void {
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('enforcements', fn (Collection $levels): bool => $levels->pluck('description', 'label')->all() === collect(EmailVisibilityEnforcement::cases())->mapWithKeys(fn (EmailVisibilityEnforcement $level): array => [$level->getLabel() => $level->getDescription()])->all()));

    $this->get("{$this->url}?tab=record_creation")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('modes', fn (Collection $modes): bool => $modes->pluck('badge', 'value')->filter()->keys()->all() === [ContactCreationMode::Selective->value]
            && $modes->pluck('description')->all() === array_map(fn (ContactCreationMode $mode): string => $mode->getDescription(), ContactCreationMode::cases())));
});

it('protects the domain of the members as a system default row', function (): void {
    $this->user->update(['email' => 'owner@thefireflytech.com']);
    WorkspaceEmailBlocklist::factory()->protected()->domain('thefireflytech.com')->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->user->id]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('visibility.rows', fn (Collection $rows): bool => $rows->map(fn (array $row): array => [$row['address'], $row['enforcement'], $row['addedBy'], $row['id']])->all() === [
            [__('filament/pages/email-privacy-settings.visibility.table.members_row'), 'protected', __('filament/pages/email-privacy-settings.visibility.table.system_default'), null],
            ['thefireflytech.com', 'protected', __('filament/pages/email-privacy-settings.visibility.table.system_default'), null],
        ]));
});

it('lets an admin member open the privacy page and change record creation', function (): void {
    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    $admin->switchWorkspace($this->workspace);
    $this->actingAs($admin);

    $this->get($this->url)->assertOk();
    $this->putJson("/app/{$this->workspace->slug}/frame/record-creation", ['mode' => 'all', 'creates_companies' => false])
        ->assertOk()
        ->assertJson(['title' => 'Privacy settings saved.']);

    expect($this->workspace->fresh()->only(['contact_creation_mode', 'auto_create_companies']))->toBe(['contact_creation_mode' => ContactCreationMode::All, 'auto_create_companies' => false]);
});

it('updates enforcement level for a custom visibility entry', function (): void {
    $entry = WorkspaceEmailBlocklist::factory()->protected()->email('legal@acme.com')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    resolve(UpdateWorkspaceEmailVisibilityEntryAction::class)->execute(
        $this->workspace,
        $this->user,
        $entry,
        EmailVisibilityEnforcement::Blocked,
    );

    expect($entry->fresh()->enforcement_level)->toBe(EmailVisibilityEnforcement::Blocked);
});

it('turns off company creation in the action when record creation is None', function (): void {
    $this->workspace->update(['auto_create_companies' => true]);

    resolve(UpdateWorkspaceContactCreationSettingsAction::class)->execute(
        $this->workspace,
        $this->user,
        ContactCreationMode::None,
        true,
    );

    $workspace = $this->workspace->fresh();

    expect($workspace->contact_creation_mode)->toBe(ContactCreationMode::None);
    expect($workspace->auto_create_companies)->toBeFalse();
});

it('forbids a non-admin member from changing record creation settings', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($member, ['role' => 'member']);

    expect(fn () => resolve(UpdateWorkspaceContactCreationSettingsAction::class)->execute(
        $this->workspace,
        $member,
        ContactCreationMode::All,
        false,
    ))->toThrow(HttpException::class);

    expect($this->workspace->fresh()->contact_creation_mode)->toBe(ContactCreationMode::Selective);
});

it('forbids a non-admin member from changing workspace email visibility', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($member, ['role' => 'member']);

    expect(fn () => resolve(AddWorkspaceEmailVisibilityEntries::class)->execute(
        $this->workspace,
        $member,
        new NewAddresses(['blocked@example.com'], []),
    ))->toThrow(HttpException::class);
});
