<?php

declare(strict_types=1);

use App\Contracts\Billing as BillingContract;
use App\Data\StageOptionSettings;
use App\Enums\CustomFields\OpportunityField;
use App\Enums\CustomFields\TaskField;
use App\Enums\WorkspaceRole;
use App\Features\Billing as BillingFeature;
use App\Features\EmailIntegration;
use App\Filament\Pages\EditWorkspace;
use App\Filament\Pages\Workspace\ActivityLog;
use App\Filament\Pages\Workspace\CustomFields;
use App\Filament\Pages\Workspace\Members;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Providers\Filament\AppPanelProvider;
use App\Services\NoBilling;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Relaticle\Cloud\Billing\StripeBilling;
use Relaticle\CustomFields\Data\CustomFieldSettingsData;
use Relaticle\CustomFields\Livewire\ManageFieldsTable;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountSettingsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailPrivacySettingsPage;
use Relaticle\ImportWizard\Filament\Pages\ImportHistory;

mutates(AppPanelProvider::class, Members::class, CustomFields::class, EmailAccountsPage::class, EmailPrivacySettingsPage::class, ActivityLog::class, ImportHistory::class, NoBilling::class, StripeBilling::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
});

/** @return list<string> */
function workspaceTabLabels(object $page): array
{
    return collect($page->getSubNavigation())
        ->filter(fn (NavigationItem $item): bool => $item->isVisible())
        ->map(fn (NavigationItem $item): string => $item->getLabel())
        ->values()
        ->all();
}

/** @return list<string> */
function activeWorkspaceTabLabels(object $page): array
{
    return collect($page->getSubNavigation())
        ->filter(fn (NavigationItem $item): bool => $item->isActive())
        ->map(fn (NavigationItem $item): string => $item->getLabel())
        ->values()
        ->all();
}

test('every workspace settings page renders the same tab strip', function (): void {
    withHostedBilling();

    $expected = [
        __('workspaces.tabs.general'),
        __('workspaces.tabs.members'),
        __('workspaces.tabs.custom_fields'),
        __('workspaces.tabs.email'),
        __('workspaces.tabs.import_history'),
        __('workspaces.tabs.activity'),
        __('workspaces.tabs.billing'),
    ];

    foreach ([EditWorkspace::class, Members::class, CustomFields::class, EmailAccountsPage::class, EmailPrivacySettingsPage::class, ImportHistory::class, ActivityLog::class] as $page) {
        expect(workspaceTabLabels(resolve($page)))
            ->toBe($expected, "[{$page}] should render the full tab strip");
    }
});

test('workspace settings tabs live under the workspace url without duplicate standalone routes', function (): void {
    expect(CustomFields::getSlug())->toBe('workspace/custom-fields')
        ->and(Members::getSlug())->toBe('workspace/members')
        ->and(EmailAccountsPage::getSlug())->toBe('workspace/email')
        ->and(EmailPrivacySettingsPage::getSlug())->toBe('workspace/email/privacy')
        ->and(ActivityLog::getSlug())->toBe('workspace/activity')
        ->and(Route::has('filament.app.pages.custom-fields'))->toBeFalse()
        ->and(Route::has('filament.app.pages.workspace.custom-fields'))->toBeTrue()
        ->and(Route::has('filament.app.email-settings.pages.accounts'))->toBeFalse()
        ->and(Route::has('filament.app.pages.workspace.email'))->toBeTrue();
});

test('the custom attributes page reads custom attributes in its tab, title and heading', function (): void {
    $response = $this->get(CustomFields::getUrl(tenant: $this->workspace))
        ->assertSuccessful()
        ->assertDontSee('Custom Fields');

    expect($response->getContent())->toMatch('/<title[^>]*>\s*Custom attributes/')
        ->and(__('workspaces.tabs.custom_fields'))->toBe('Custom attributes');
});

test('a workspace admin can open every tab', function (): void {
    foreach ([
        EditWorkspace::getUrl(tenant: $this->workspace),
        Members::getUrl(tenant: $this->workspace),
        CustomFields::getUrl(tenant: $this->workspace),
        EmailAccountsPage::getUrl(tenant: $this->workspace),
        EmailPrivacySettingsPage::getUrl(tenant: $this->workspace),
        ImportHistory::getUrl(tenant: $this->workspace),
        ActivityLog::getUrl(tenant: $this->workspace),
    ] as $url) {
        $this->get($url)->assertSuccessful();
    }
});

test('a user outside the workspace cannot open the members tab', function (): void {
    $url = Members::getUrl(tenant: $this->workspace);

    // Filament's tenancy answers 404 rather than 403 so it does not leak that
    // the workspace exists.
    $this->actingAs(User::factory()->withWorkspace()->create())
        ->get($url)
        ->assertNotFound();
});

test('the tab strip hides admin-only tabs from members without the admin role', function (): void {
    withHostedBilling();

    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($member);

    expect(workspaceTabLabels(resolve(EditWorkspace::class)))
        ->not->toContain(__('workspaces.tabs.activity'))
        ->and(workspaceTabLabels(resolve(ImportHistory::class)))
        ->toContain(__('workspaces.tabs.import_history'))
        ->not->toContain(__('workspaces.tabs.billing'))
        ->not->toContain(__('workspaces.tabs.activity'));
});

test('the tab strip hides import history from a viewer', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);

    $this->actingAs($viewer);

    expect(workspaceTabLabels(resolve(EditWorkspace::class)))
        ->not->toContain(__('workspaces.tabs.import_history'));
});

test('a workspace member reaches their email accounts without the workspace email tabs', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($member);

    expect(workspaceTabLabels(resolve(EditWorkspace::class)))->toContain(__('workspaces.tabs.email'));

    $this->get(EmailAccountsPage::getUrl(tenant: $this->workspace))
        ->assertSuccessful()
        ->assertDontSee(__('filament/pages/email-privacy-settings.tabs.aria'))
        ->assertDontSee(__('filament/pages/email-privacy-settings.tabs.record_creation'));

    $this->get(EmailPrivacySettingsPage::getUrl(tenant: $this->workspace))->assertForbidden();
});

test('a workspace admin sees the workspace email tabs next to accounts', function (): void {
    $this->get(EmailAccountsPage::getUrl(tenant: $this->workspace))
        ->assertSuccessful()
        ->assertSeeInOrder([
            __('filament/pages/email-accounts.navigation_label'),
            __('filament/pages/email-privacy-settings.tabs.visibility'),
            __('filament/pages/email-privacy-settings.tabs.record_creation'),
        ])
        ->assertSee(EmailPrivacySettingsPage::getUrl(['tab' => 'record_creation'], tenant: $this->workspace), escape: false);
});

test('the workspace email settings no longer serve a templates page', function (): void {
    $this->get("/app/{$this->workspace->slug}/workspace/email/templates")->assertNotFound();
});

test('a workspace admin can open the members tab', function (): void {
    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    $this->actingAs($admin)
        ->get(Members::getUrl(tenant: $this->workspace))
        ->assertSuccessful();
});

test('a workspace member cannot open the members tab', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($member)
        ->get(Members::getUrl(tenant: $this->workspace))
        ->assertForbidden();
});

test('a workspace admin can open the custom fields tab, and a member cannot', function (): void {
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($admin)
        ->get(CustomFields::getUrl(tenant: $this->workspace))
        ->assertSuccessful();

    $this->actingAs($member)
        ->get(CustomFields::getUrl(tenant: $this->workspace))
        ->assertForbidden();
});

test('the custom fields form refuses the domain type and still creates a text field', function (): void {
    $create = fn (string $name, string $type): Testable => livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->callAction('createField', ['name' => $name, 'type' => $type, 'entity_type' => 'company']);

    $create('Second domains', 'domain')->assertHasActionErrors(['type']);
    $create('Plain probe', 'text')->assertHasNoActionErrors();

    $created = CustomField::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->whereIn('name', ['Second domains', 'Plain probe'])
        ->pluck('type', 'name');

    expect($created->all())->toBe(['Plain probe' => 'text']);
});

test('the custom fields form refuses a name that differs from another only in case', function (): void {
    $field = CustomField::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'renewal_notes',
        'name' => 'Renewal notes',
    ]);
    $other = CustomField::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'other_notes',
        'name' => 'Other notes',
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->callAction('createField', ['name' => 'RENEWAL NOTES', 'code' => 'renewal_notes_2', 'type' => 'text', 'entity_type' => 'company'])
        ->assertHasActionErrors(['name']);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('editField', ['fieldId' => $other->getKey()])
        ->fillForm(['name' => 'renewal Notes'])
        ->callMountedAction()
        ->assertHasActionErrors(['name']);

    expect(CustomField::query()->where('tenant_id', $this->workspace->getKey())->whereRaw('lower(name) = ?', ['renewal notes'])->pluck('id')->all())
        ->toBe([$field->getKey()]);
});

test('the custom fields form holds the attribute and option caps', function (): void {
    config([
        'chat.max_custom_fields_per_entity' => CustomField::query()->withoutGlobalScopes()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'company')->count(),
        'chat.max_field_options' => 3,
    ]);
    $priority = CustomField::query()->forEntity(Task::class)->where('code', TaskField::PRIORITY)->sole();

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->callAction('createField', ['name' => 'One too many', 'code' => 'one_too_many', 'type' => 'text', 'entity_type' => 'company'])
        ->assertHasActionErrors(['name']);

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'task'])
        ->mountAction('editField', ['fieldId' => $priority->getKey()]);

    $table->set('mountedActions.0.data.options', [...$table->get('mountedActions.0.data.options'), 'fourth' => ['name' => 'Urgent']])
        ->callMountedAction()
        ->assertHasActionErrors(['options']);

    expect(CustomField::query()->where('code', 'one_too_many')->exists())->toBeFalse()
        ->and($priority->options()->count())->toBe(3);
});

test('the custom fields create form offers no searchable toggle', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm(['type' => 'text'])
        ->assertSchemaComponentExists('settings.visible_in_list', 'mountedActionSchema0')
        ->assertSchemaComponentHidden('settings.searchable', 'mountedActionSchema0');
});

test('the custom fields edit form offers no searchable toggle and keeps a stored value', function (): void {
    $field = CustomField::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'edit_probe',
        'name' => 'Edit probe',
        'settings' => new CustomFieldSettingsData(searchable: true),
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->assertSchemaComponentExists('settings.visible_in_list', 'mountedActionSchema0')
        ->assertSchemaComponentHidden('settings.searchable', 'mountedActionSchema0')
        ->fillForm(['settings.visible_in_list' => false])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $settings = $field->fresh()->settings;

    expect($settings->visible_in_list)->toBeFalse()
        ->and($settings->searchable)->toBeTrue();
});

test('the custom fields edit form keeps a stage celebration while it saves colors and names', function (bool $colorsOn): void {
    $field = CustomField::query()->forEntity(Opportunity::class)->where('code', OpportunityField::STAGE)->sole();
    $field->update(['settings' => [...$field->settings->toArray(), 'enable_option_colors' => $colorsOn]]);
    $option = $field->options->first();
    $option->update(['settings' => new StageOptionSettings(color: '#ef4444', celebrate: true)]);

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'opportunity'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $stored = fn (): StageOptionSettings => $option->fresh()->settings;

    expect($stored()->celebrate)->toBeTrue()
        ->and($stored()->color)->toBe('#ef4444');

    if ($colorsOn) {
        $table->mountAction('editField', ['fieldId' => $field->getKey()])
            ->fillForm(['options' => $field->options->mapWithKeys(fn ($item): array => ["record-{$item->getKey()}" => [
                'name' => $item->name,
                'settings' => ['color' => $item->is($option) ? '#22c55e' : $item->settings->color],
            ]])->all()])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        expect($stored()->color)->toBe('#22c55e')
            ->and($stored()->celebrate)->toBeTrue();
    }
})->with(['option colors off' => [false], 'option colors on' => [true]]);

test('removing an option on the custom fields edit form clears the value records held', function (): void {
    $field = CustomField::query()->forEntity(Task::class)->where('code', TaskField::PRIORITY)->sole();
    $removed = $field->options->first();
    $task = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $task->saveCustomFieldValue($field, $removed->getKey());

    livewire(ManageFieldsTable::class, ['entityType' => 'task'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->set('mountedActions.0.data.options', $field->options
            ->reject(fn ($option): bool => $option->is($removed))
            ->mapWithKeys(fn ($option): array => ["record-{$option->getKey()}" => ['name' => $option->name]])
            ->all())
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($removed->fresh())->toBeNull()
        ->and(CustomFieldValue::query()->holdingOption($field, (string) $removed->getKey())->exists())->toBeFalse()
        ->and($task->fresh()->getCustomFieldValue($field))->toBeNull();
});

test('the custom fields edit form refuses to rename or remove the task Done status', function (string $change): void {
    $field = CustomField::query()->forEntity(Task::class)->where('code', TaskField::STATUS)->sole();
    $done = TaskField::doneOption($field->options);
    $path = "mountedActions.0.data.options.record-{$done->getKey()}";

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'task'])
        ->mountAction('editField', ['fieldId' => $field->getKey()]);

    $change === 'rename'
        ? $table->set("{$path}.name", 'Finished')
        : $table->set('mountedActions.0.data.options', collect($table->get('mountedActions.0.data.options'))->except("record-{$done->getKey()}")->all());

    $table->callMountedAction()->assertHasActionErrors(['options']);

    expect($done->fresh()?->name)->toBe($done->name);
})->with(['rename', 'remove']);

function mountFieldsTableThenDemoteAdmin(object $test): array
{
    $admin = User::factory()->create(['current_workspace_id' => $test->workspace->getKey()]);
    $test->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    $test->actingAs($admin);
    Filament::setTenant($test->workspace);

    $field = CustomField::factory()->create([
        'tenant_id' => $test->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'demotion_probe',
        'name' => 'Demotion probe',
        'sort_order' => 5,
    ]);
    $company = Company::factory()->recycle([$test->user, $test->workspace])->create();
    $value = CustomFieldValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'company',
        'entity_id' => $company->getKey(),
        'custom_field_id' => $field->getKey(),
        'tenant_id' => $test->workspace->getKey(),
        'text_value' => 'kept',
    ]);

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'company']);

    $test->workspace->users()->updateExistingPivot($admin->id, ['role' => WorkspaceRole::Viewer->value]);
    $admin->unsetRelation('workspaces');
    $admin->refresh();
    Filament::setTenant($test->workspace);

    livewire(CustomFields::class)->assertForbidden();

    return [$table, $field, $value];
}

test('an admin demoted after mounting the fields table cannot delete a field definition', function (): void {
    [$table, $field, $value] = mountFieldsTableThenDemoteAdmin($this);

    $table->call('mountAction', 'deleteField', ['fieldId' => $field->getKey()])->assertForbidden();

    expect(CustomField::query()->whereKey($field->getKey())->exists())->toBeTrue()
        ->and(CustomFieldValue::query()->whereKey($value->getKey())->exists())->toBeTrue();
});

test('an admin demoted after mounting the fields table cannot edit a field definition', function (): void {
    [$table, $field] = mountFieldsTableThenDemoteAdmin($this);

    $table->call('mountAction', 'editField', ['fieldId' => $field->getKey()])->assertForbidden();

    expect($field->fresh()->name)->toBe('Demotion probe');
});

test('an admin demoted after mounting the fields table cannot reorder field definitions', function (): void {
    [$table, $field] = mountFieldsTableThenDemoteAdmin($this);

    $table->call('updateFieldsOrder', [$field->getKey()])->assertForbidden();

    expect($field->fresh()->sort_order)->toBe(5);
});

test('the custom fields table renders a field name as text, never as markup', function (string $name, string $escaped): void {
    CustomField::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'markup_probe',
        'name' => $name,
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->assertSeeHtml($escaped)
        ->assertDontSeeHtml($name);
})->with([
    'image onerror' => ['<img src=x onerror=alert(1)>', '&lt;img src=x onerror=alert(1)&gt;'],
    'script tag' => ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'],
]);

test('the tab strip drops billing when the feature is off', function (): void {
    Feature::define(BillingFeature::class, false);

    expect(workspaceTabLabels(resolve(EditWorkspace::class)))
        ->not->toContain(__('workspaces.tabs.billing'));
});

test('the tab strip drops billing when no provider offers a billing page', function (): void {
    withHostedBilling();
    app()->instance(BillingContract::class, new NoBilling);

    expect(workspaceTabLabels(resolve(EditWorkspace::class)))
        ->not->toContain(__('workspaces.tabs.billing'));
});

test('the tenant menu drops billing when the feature is off', function (): void {
    Feature::define(BillingFeature::class, false);

    $panel = Filament::getPanel('app');
    Filament::setCurrentPanel($panel);

    $items = collect($panel->getTenantMenuItems())
        ->filter(fn (Action $item): bool => $item->isVisible())
        ->keys()
        ->all();

    expect($items)->not->toContain('billing');
});

test('each page highlights its own tab even when no page route is current', function (): void {
    withHostedBilling();

    $tabs = [
        EditWorkspace::class => __('workspaces.tabs.general'),
        Members::class => __('workspaces.tabs.members'),
        CustomFields::class => __('workspaces.tabs.custom_fields'),
        EmailAccountsPage::class => __('workspaces.tabs.email'),
        EmailPrivacySettingsPage::class => __('workspaces.tabs.email'),
        EmailAccountSettingsPage::class => __('workspaces.tabs.email'),
        ImportHistory::class => __('workspaces.tabs.import_history'),
        ActivityLog::class => __('workspaces.tabs.activity'),
    ];

    foreach ($tabs as $page => $label) {
        expect(activeWorkspaceTabLabels(resolve($page)))
            ->toBe([$label], "[{$page}] should highlight only its own tab");
    }
});

test('the tenant menu lists billing directly under workspace settings', function (): void {
    withHostedBilling();

    $panel = Filament::getPanel('app');
    Filament::setCurrentPanel($panel);

    $items = collect($panel->getTenantMenuItems())
        ->filter(fn (Action $item): bool => $item->isVisible())
        ->keys()
        ->all();

    expect($items)->toBe(['profile', 'billing', 'register'])
        ->and($panel->getTenantMenuItems()['billing']->getSort())->toBeLessThan(0);
});

function visibleWorkspaceSettingsMenuItem(): ?Action
{
    $panel = Filament::getPanel('app');
    Filament::setCurrentPanel($panel);

    return $panel->getTenantMenuItems()['profile'] ?? null;
}

function actAsWorkspaceRole(object $test, WorkspaceRole $role): void
{
    $user = User::factory()->create();
    $test->workspace->users()->attach($user, ['role' => $role->value]);

    $test->actingAs($user);
    Filament::setTenant($test->workspace);
}

test('the tenant menu opens workspace settings on the first tab each role can open', function (?WorkspaceRole $role, string $page): void {
    withHostedBilling();

    if ($role instanceof WorkspaceRole) {
        actAsWorkspaceRole($this, $role);
    }

    $settings = visibleWorkspaceSettingsMenuItem();

    expect($settings)->toBeInstanceOf(Action::class)
        ->and($settings->getLabel())->toBe(__('workspaces.edit_workspace'))
        ->and($settings->getUrl())->toBe($page::getUrl(tenant: $this->workspace));
})->with([
    'owner' => [null, EditWorkspace::class],
    'admin' => [WorkspaceRole::Admin, EditWorkspace::class],
    'member' => [WorkspaceRole::Member, EditWorkspace::class],
    'viewer' => [WorkspaceRole::Viewer, EditWorkspace::class],
]);

test('a viewer without email still reaches workspace settings on the general tab', function (): void {
    withHostedBilling();
    Feature::define(EmailIntegration::class, false);

    actAsWorkspaceRole($this, WorkspaceRole::Viewer);

    expect(visibleWorkspaceSettingsMenuItem()?->getUrl())->toBe(EditWorkspace::getUrl(tenant: $this->workspace));
});

test('only a role that manages billing sees billing in the tenant menu and the tab strip', function (?WorkspaceRole $role, bool $seesBilling): void {
    withHostedBilling();

    if ($role instanceof WorkspaceRole) {
        actAsWorkspaceRole($this, $role);
    }

    $panel = Filament::getPanel('app');
    Filament::setCurrentPanel($panel);

    expect(array_key_exists('billing', $panel->getTenantMenuItems()))->toBe($seesBilling)
        ->and(in_array(__('workspaces.tabs.billing'), workspaceTabLabels(resolve(EditWorkspace::class)), true))->toBe($seesBilling);
})->with([
    'owner' => [null, true],
    'admin' => [WorkspaceRole::Admin, false],
    'member' => [WorkspaceRole::Member, false],
    'viewer' => [WorkspaceRole::Viewer, false],
]);

test('the legacy team urls redirect permanently to their workspace pages', function (?string $legacyPage, string $page): void {
    $this->get(route('filament.app.team.redirect', ['tenant' => $this->workspace->slug, 'page' => $legacyPage]))
        ->assertRedirect($page::getUrl(tenant: $this->workspace))
        ->assertStatus(301);
})->with([
    'general' => [null, EditWorkspace::class],
    'members' => ['members', Members::class],
    'activity' => ['activity', ActivityLog::class],
    'custom fields' => ['custom-fields', CustomFields::class],
]);

test('the legacy team url only redirects known pages', function (): void {
    $this->get("/app/{$this->workspace->slug}/team/billing")->assertNotFound();
});

test('custom attribute tabs name each record type in the user language', function (): void {
    Locales::apply('de');

    $tabs = Livewire::test(CustomFields::class)->instance()->entityTypes();

    expect($tabs->all())->toBe([
        'opportunity' => 'Verkaufschancen',
        'people' => 'Personen',
        'company' => 'Unternehmen',
        'note' => 'Notizen',
        'task' => 'Aufgaben',
    ]);
});
