<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Contracts\Billing as BillingContract;
use App\Data\StageOptionSettings;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\OptionColor;
use App\Enums\WorkspaceRole;
use App\Features\Billing as BillingFeature;
use App\Features\EmailIntegration;
use App\Filament\Pages\EditWorkspace;
use App\Filament\Pages\Workspace\ActivityLog;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Filament\Pages\Workspace\Members;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\NoBilling;
use App\Support\CurrentWorkspace;
use App\Support\Locales;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Workspaces\Controllers\ActivityController;
use App\Web\Workspaces\Controllers\MemberController;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Navigation\NavigationItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Relaticle\Cloud\Billing\StripeBilling;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldManager;
use Relaticle\CustomAttributes\Livewire\ManageFieldsTable;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountSettingsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailPrivacySettingsPage;
use Relaticle\EmailIntegration\Http\Controllers\EmailPrivacyController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxController;
use Relaticle\ImportWizard\Filament\Pages\ImportHistory;
use Relaticle\ImportWizard\Http\Controllers\ImportHistoryController;

mutates(
    MemberController::class,
    AttributeController::class,
    MailboxController::class,
    EmailPrivacyController::class,
    ActivityController::class,
    ImportHistoryController::class,
    NoBilling::class,
    StripeBilling::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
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
        __('workspaces.tabs.custom_attributes'),
        __('workspaces.tabs.email'),
        __('workspaces.tabs.import_history'),
        __('workspaces.tabs.activity'),
        __('workspaces.tabs.billing'),
    ];

    foreach ([EditWorkspace::class, Members::class, CustomAttributes::class, EmailAccountsPage::class, EmailPrivacySettingsPage::class, ImportHistory::class, ActivityLog::class] as $page) {
        expect(workspaceTabLabels(resolve($page)))
            ->toBe($expected, "[{$page}] should render the full tab strip");
    }
});

test('workspace settings tabs live under the workspace url without duplicate standalone routes', function (): void {
    expect(CustomAttributes::getSlug())->toBe('workspace/custom-attributes')
        ->and(Members::getSlug())->toBe('workspace/members')
        ->and(EmailAccountsPage::getSlug())->toBe('workspace/email')
        ->and(EmailPrivacySettingsPage::getSlug())->toBe('workspace/email/privacy')
        ->and(ActivityLog::getSlug())->toBe('workspace/activity')
        ->and(Route::has('app.custom-attributes'))->toBeFalse()
        ->and(Route::has('app.workspace.custom-attributes'))->toBeTrue()
        ->and(Route::has('app.email-settings.pages.accounts'))->toBeFalse()
        ->and(Route::has('app.workspace.email'))->toBeTrue();
});

test('the custom attributes page reads custom attributes in its tab, title and heading', function (): void {
    $response = $this->get(route('app.workspace.custom-attributes', $this->workspace))
        ->assertSuccessful()
        ->assertDontSee('Custom Attributes');

    expect($response->getContent())->toMatch('/<title[^>]*>\s*Custom attributes/')
        ->and(__('workspaces.tabs.custom_attributes'))->toBe('Custom attributes');
});

test('a workspace admin can open every tab', function (): void {
    foreach ([
        route('app.workspace', $this->workspace),
        route('app.workspace.members', $this->workspace),
        route('app.workspace.custom-attributes', $this->workspace),
        route('app.workspace.email', $this->workspace),
        route('app.workspace.email.privacy', $this->workspace),
        route('app.import-history', $this->workspace),
        route('app.workspace.activity', $this->workspace),
    ] as $url) {
        $this->get($url)->assertSuccessful();
    }
});

test('a user outside the workspace cannot open the members tab', function (): void {
    $url = route('app.workspace.members', $this->workspace);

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

    $this->get(route('app.workspace.email', $this->workspace))
        ->assertSuccessful()
        ->assertDontSee(__('filament/pages/email-privacy-settings.tabs.aria'))
        ->assertDontSee(__('filament/pages/email-privacy-settings.tabs.record_creation'));

    $this->get(route('app.workspace.email.privacy', $this->workspace))->assertForbidden();
});

test('a workspace admin sees the workspace email tabs next to accounts', function (): void {
    $this->get(route('app.workspace.email', $this->workspace))
        ->assertSuccessful()
        ->assertSeeInOrder([
            __('filament/pages/email-accounts.navigation_label'),
            __('filament/pages/email-privacy-settings.tabs.visibility'),
            __('filament/pages/email-privacy-settings.tabs.record_creation'),
        ])
        ->assertSee(route('app.workspace.email.privacy', ['workspace' => $this->workspace, 'tab' => 'record_creation']), escape: false);
});

test('the workspace email settings no longer serve a templates page', function (): void {
    $this->get("/app/{$this->workspace->slug}/workspace/email/templates")->assertNotFound();
});

test('a workspace admin can open the members tab', function (): void {
    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    $this->actingAs($admin)
        ->get(route('app.workspace.members', $this->workspace))
        ->assertSuccessful();
});

test('a workspace member cannot open the members tab', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($member)
        ->get(route('app.workspace.members', $this->workspace))
        ->assertForbidden();
});

test('a workspace admin can open the custom attributes tab, and a member cannot', function (): void {
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($admin)
        ->get(route('app.workspace.custom-attributes', $this->workspace))
        ->assertSuccessful();

    $this->actingAs($member)
        ->get(route('app.workspace.custom-attributes', $this->workspace))
        ->assertForbidden();
});

test('the custom attributes form refuses the domain type and still creates a text field', function (): void {
    $create = fn (string $name, string $type): Testable => livewire('manage-fields-table', ['entityType' => 'company'])
        ->callAction('createField', ['name' => $name, 'type' => $type, 'entity_type' => 'company']);

    $create('Second domains', 'domain')->assertHasActionErrors(['type']);
    $create('Plain probe', 'text')->assertHasNoActionErrors();

    $created = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->whereIn('name', ['Second domains', 'Plain probe'])
        ->pluck('type', 'name');

    expect($created->all())->toBe(['Plain probe' => 'text']);
});

test('the custom attributes list does not look each attribute up again for its row menu', function (): void {
    DB::enableQueryLog();
    livewire(ManageFieldsTable::class, ['entityType' => 'company'])->assertOk();

    $lookups = collect(DB::getQueryLog())->pluck('query')
        ->filter(fn (string $sql): bool => str_contains($sql, '"custom_attributes"."id" = ?'));

    expect($lookups)->toBeEmpty();
});

test('the custom attributes create form submits with create in italian, never save', function (): void {
    app()->setLocale('it');

    $action = livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->instance()
        ->getMountedAction();

    expect($action->getModalSubmitAction()->getLabel())->toBe('Crea')
        ->and($action->getModalHeading())->not->toContain('Salva');
});

test('the custom attributes create form offers no retired setting toggles', function (string $setting): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm(['type' => 'text'])
        ->assertSchemaComponentExists('settings.unique_per_entity_type', 'mountedActionSchema0')
        ->assertSchemaComponentDoesNotExist($setting, 'mountedActionSchema0');
})->with('retired custom attribute settings');

test('the custom attributes edit form offers no retired setting toggles and keeps a stored value', function (string $setting): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'edit_probe',
        'name' => 'Edit probe',
        'settings' => new CustomAttributeSettingsData(searchable: true),
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->assertSchemaComponentDoesNotExist($setting, 'mountedActionSchema0')
        ->fillForm(['settings.unique_per_entity_type' => true])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $settings = $field->fresh()->settings;

    expect($settings->unique_per_entity_type)->toBeTrue()
        ->and($settings->searchable)->toBeTrue();
})->with('retired custom attribute settings');

test('the custom attributes edit form keeps an existing encrypted attribute encrypted', function (): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'vat_probe',
        'name' => 'VAT probe',
        'settings' => new CustomAttributeSettingsData(encrypted: true),
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->assertSchemaComponentDoesNotExist('settings.encrypted', 'mountedActionSchema0')
        ->fillForm(['name' => 'VAT number'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($field->fresh())
        ->name->toBe('VAT number')
        ->settings->encrypted->toBeTrue();
});

test('the custom attributes create form never encrypts a new attribute', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm(['type' => 'text', 'name' => 'Tax number', 'settings.encrypted' => true])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Tax number')->sole()->settings->encrypted)->toBeFalse();
});

test('the custom attributes form links a record field to many records, then to one', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'people'])
        ->mountAction('createField')
        ->fillForm(['type' => 'record', 'name' => 'Advisors', 'relationship.target_entity_type' => 'company', 'relationship.allow_multiple' => true])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $field = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Advisors')->sole();

    expect($field->targetEntityType())->toBe('company')
        ->and($field->allowsMultipleRecords())->toBeTrue();

    livewire(ManageFieldsTable::class, ['entityType' => 'people'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->fillForm(['relationship.allow_multiple' => false, 'relationship.keep_first' => true])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($field->fresh()->allowsMultipleRecords())->toBeFalse();
});

test('the relationship form reads its cardinality as a sentence with the record names in sentence case', function (string $locale, string $sentence): void {
    app()->setLocale($locale);

    livewire(ManageFieldsTable::class, ['entityType' => 'people'])
        ->mountAction('createField')
        ->fillForm([
            'type' => 'relationship',
            'relationship.target_entity_type' => 'company',
            'relationship.cardinality' => RelationshipCardinality::ManyToOne->value,
        ])
        ->assertSchemaComponentExists(
            'relationship.cardinality',
            checkComponentUsing: fn (Select $cardinality): bool => str_contains($cardinality->getContainer()->getParentComponent()->toHtml(), $sentence),
        );
})->with([
    'en' => ['en', 'Each person links to one company, and each company to many people.'],
    'de' => ['de', 'Jeder Datensatz aus Personen ist mit einem aus Unternehmen verknüpft, und jeder aus Unternehmen mit vielen aus Personen.'],
    'es' => ['es', 'Cada registro de personas enlaza con un registro de empresas, y cada registro de empresas con muchos registros de personas.'],
    'fr' => ['fr', 'Chaque enregistrement de type personnes est lié à un enregistrement de type entreprises, et chaque enregistrement de type entreprises à plusieurs enregistrements de type personnes.'],
    'it' => ['it', 'Ogni record di persone è collegato a un record di aziende, e ogni record di aziende a molti record di persone.'],
]);

test('the custom attributes form pairs a relationship field with one on the linked record', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'people'])
        ->mountAction('createField')
        ->fillForm([
            'type' => 'relationship',
            'name' => 'Referred by',
            'relationship.target_entity_type' => 'company',
            'relationship.cardinality' => RelationshipCardinality::ManyToOne->value,
            'relationship.paired_field_name' => 'Referrals',
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $near = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Referred by')->sole();
    $far = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'company')->where('name', 'Referrals')->sole();

    expect($near->targetEntityType())->toBe('company')
        ->and($near->allowsMultipleRecords())->toBeFalse()
        ->and($far->targetEntityType())->toBe('people')
        ->and($far->allowsMultipleRecords())->toBeTrue();
});

dataset('retired custom attribute settings', [
    'searchable' => 'settings.searchable',
    'visible in list' => 'settings.visible_in_list',
    'visible in view' => 'settings.visible_in_view',
    'list toggleable hidden' => 'settings.list_toggleable_hidden',
    'encrypted' => 'settings.encrypted',
]);

test('the custom attributes edit form keeps a stage celebration while it saves colors and names', function (bool $colorsOn): void {
    $field = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::STAGE)->sole();
    $field->update(['settings' => [...$field->settings->toArray(), 'enable_option_colors' => $colorsOn]]);
    $option = $field->options->first();
    $option->update(['settings' => new StageOptionSettings(color: '#ef4444', celebrate: true)]);

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'opportunity'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $stored = fn (): StageOptionSettings => $option->fresh()->settings;
    $won = $field->options->firstWhere('name', 'Closed Won');

    expect($stored()->celebrate)->toBeTrue()
        ->and($stored()->color)->toBe('#ef4444')
        ->and($won->fresh()->settings->category)->toBe(OptionCategory::Completed);

    if ($colorsOn) {
        $table->mountAction('editField', ['fieldId' => $field->getKey()]);
        $table->set('mountedActions.0.data.option_sections', collect($table->get('mountedActions.0.data.option_sections'))
            ->map(fn (array $section): array => array_map(fn (array $item): array => $item['id'] === (string) $option->getKey() ? [...$item, 'settings' => ['color' => OptionColor::Green->value]] : $item, $section))
            ->all())
            ->callMountedAction()
            ->assertHasNoActionErrors();

        expect($stored()->color)->toBe(OptionColor::Green->value)
            ->and($stored()->celebrate)->toBeTrue();
    }
})->with(['option colors off' => [false], 'option colors on' => [true]]);

test('the custom attributes edit form saves a stage field that has no completed option yet', function (): void {
    $field = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::STAGE)->sole();
    $field->options->each(fn (CustomAttributeOption $option): bool => $option->update(['settings' => new StageOptionSettings(color: $option->settings->color)]));
    $renamed = $field->options->first();

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'opportunity'])
        ->mountAction('editField', ['fieldId' => $field->getKey()]);

    $table->set('mountedActions.0.data.option_sections.uncategorized', collect($table->get('mountedActions.0.data.option_sections.uncategorized'))
        ->map(fn (array $item): array => $item['id'] === (string) $renamed->getKey() ? [...$item, 'name' => 'First touch'] : $item)
        ->all())
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($renamed->fresh()->name)->toBe('First touch')
        ->and($field->fresh()->optionsInCategory(OptionCategory::Completed))->toBeEmpty();
});

test('the custom attributes edit form still refuses to drop the last completed stage', function (): void {
    $field = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::STAGE)->sole();
    $completed = $field->optionsInCategory(OptionCategory::Completed)->pluck('id')->map(strval(...))->all();

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'opportunity'])
        ->mountAction('editField', ['fieldId' => $field->getKey()]);

    $table->set('mountedActions.0.data.option_sections.started', [
        ...$table->get('mountedActions.0.data.option_sections.started'),
        ...$table->get('mountedActions.0.data.option_sections.completed'),
    ])
        ->set('mountedActions.0.data.option_sections.completed', [])
        ->callMountedAction()
        ->assertHasActionErrors(['option_sections.completed']);

    expect($field->fresh()->optionsInCategory(OptionCategory::Completed)->pluck('id')->map(strval(...))->all())->toBe($completed);
});

test('the custom attributes edit form gives a stage the category of the section it is moved to', function (): void {
    $field = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::STAGE)->sole();
    $negotiation = $field->options->firstWhere('name', 'Negotiation/Review');

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'opportunity'])
        ->mountAction('editField', ['fieldId' => $field->getKey()]);
    $item = collect($table->get('mountedActions.0.data.option_sections.started'))
        ->search(fn (array $item): bool => $item['id'] === (string) $negotiation->getKey());

    $table->callAction(
        TestAction::make('moveOption')->schemaComponent('option_sections.started', schema: 'mountedActionSchema0')->arguments(['item' => $item]),
        data: ['section' => OptionCategory::Cancelled->value],
    )
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $options = $field->fresh()->options->sortBy('sort_order')->values();

    expect($negotiation->fresh()->settings->category)->toBe(OptionCategory::Cancelled)
        ->and($negotiation->fresh()->name)->toBe('Negotiation/Review')
        ->and($options->last()->is($negotiation))->toBeTrue()
        ->and($field->fresh()->optionsInCategory(OptionCategory::Started))->toHaveCount(6);
});

test('a status attribute added in the form starts with one option in each open and completed section', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'task'])
        ->mountAction('createField')
        ->fillForm(['type' => 'status', 'name' => 'Review state'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $field = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Review state')->sole();

    expect($field->options->sortBy('sort_order')->map(fn (CustomAttributeOption $option): ?OptionCategory => $option->settings->category)->values()->all())
        ->toBe([OptionCategory::Unstarted, OptionCategory::Started, OptionCategory::Completed]);
});

function mountFieldsTableThenDemoteAdmin(object $test): array
{
    $admin = User::factory()->create(['current_workspace_id' => $test->workspace->getKey()]);
    $test->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    $test->actingAs($admin);
    resolve(CurrentWorkspace::class)->set($test->workspace);

    $field = CustomAttribute::factory()->create([
        'tenant_id' => $test->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'demotion_probe',
        'name' => 'Demotion probe',
        'sort_order' => 5,
    ]);
    $company = Company::factory()->recycle([$test->user, $test->workspace])->create();
    $value = CustomAttributeValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'company',
        'entity_id' => $company->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'tenant_id' => $test->workspace->getKey(),
        'text_value' => 'kept',
    ]);

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'company']);

    $test->workspace->users()->updateExistingPivot($admin->id, ['role' => WorkspaceRole::Viewer->value]);
    $admin->unsetRelation('workspaces');
    $admin->refresh();
    resolve(CurrentWorkspace::class)->set($test->workspace);

    livewire(CustomAttributes::class)->assertForbidden();

    return [$table, $field, $value];
}

test('an admin demoted after mounting the fields table cannot delete a field definition', function (): void {
    [$table, $field, $value] = mountFieldsTableThenDemoteAdmin($this);

    $table->call('mountAction', 'deleteField', ['fieldId' => $field->getKey()])->assertForbidden();

    expect(CustomAttribute::query()->whereKey($field->getKey())->exists())->toBeTrue()
        ->and(CustomAttributeValue::query()->whereKey($value->getKey())->exists())->toBeTrue();
});

test('the fields table refuses to delete an active field that records still hold values for', function (): void {
    [, $field, $value] = mountFieldsTableThenDemoteAdmin($this);
    $this->actingAs($this->user);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->callAction('deleteField', arguments: ['fieldId' => $field->getKey()])
        ->assertNotified();

    expect(CustomAttribute::query()->whereKey($field->getKey())->exists())->toBeTrue()
        ->and(CustomAttributeValue::query()->whereKey($value->getKey())->exists())->toBeTrue();
});

test('the delete dialog names the attribute and counts only the records that hold a value', function (): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'retired_probe',
        'name' => 'Retired probe',
    ]);
    $holdValue = fn (?string $text): CustomAttributeValue => CustomAttributeValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'company',
        'entity_id' => Company::factory()->recycle([$this->user, $this->workspace])->create()->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'tenant_id' => $this->workspace->getKey(),
        'text_value' => $text,
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('deleteField', ['fieldId' => $field->getKey()])
        ->assertMountedActionModalSee([
            __('custom-attributes::custom-attributes.field.actions.delete_modal_heading', ['name' => 'Retired probe']),
            trans_choice('custom-attributes::custom-attributes.field.actions.delete_modal_description', 0),
            __('custom-attributes::custom-attributes.field.actions.delete_submit'),
        ]);

    $holdValue('kept');
    $holdValue('also kept');
    $holdValue(null);
    $holdValue('');
    $field->deactivate();

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('deleteField', ['fieldId' => $field->getKey()])
        ->assertMountedActionModalSee(trans_choice('custom-attributes::custom-attributes.field.actions.delete_modal_description', 2, ['count' => 2]))
        ->callMountedAction();

    expect(CustomAttribute::query()->withDeactivated()->whereKey($field->getKey())->exists())->toBeFalse();
});

test('the fields table edit form keeps a field on its record type', function (): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'stays_put',
        'name' => 'Stays put',
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->fillForm(['entity_type' => 'people', 'name' => 'Renamed'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($field->fresh())
        ->name->toBe('Renamed')
        ->entity_type->toBe('company');
});

test('the fields table opens the edit form for a field of a retired type', function (): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'file-upload',
        'code' => 'old_upload',
        'name' => 'Old upload',
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('editField', ['fieldId' => $field->getKey()])
        ->assertActionMounted('editField');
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

test('the custom attributes table renders a field name as text, never as markup', function (string $name, string $escaped): void {
    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'markup_probe',
        'name' => $name,
    ]);

    livewire('manage-fields-table', ['entityType' => 'company'])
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
        CustomAttributes::class => __('workspaces.tabs.custom_attributes'),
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
    resolve(CurrentWorkspace::class)->set($test->workspace);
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

    expect(visibleWorkspaceSettingsMenuItem()?->getUrl())->toBe(route('app.workspace', $this->workspace));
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
    $this->get(route('app.moved.team', ['workspace' => $this->workspace->slug, 'page' => $legacyPage]))
        ->assertRedirect($page::getUrl(tenant: $this->workspace))
        ->assertStatus(301);
})->with([
    'general' => [null, EditWorkspace::class],
    'members' => ['members', Members::class],
    'activity' => ['activity', ActivityLog::class],
    'custom attributes' => ['custom-attributes', CustomAttributes::class],
]);

test('the legacy team url only redirects known pages', function (): void {
    $this->get("/app/{$this->workspace->slug}/team/billing")->assertNotFound();
});

test('custom attribute tabs name each record type in the user language', function (): void {
    Locales::apply('de');

    $tabs = Livewire::test(CustomAttributes::class)->instance()->entityTypes();

    expect($tabs->all())->toBe([
        'opportunity' => 'Verkaufschancen',
        'people' => 'Personen',
        'company' => 'Unternehmen',
        'note' => 'Notizen',
        'task' => 'Aufgaben',
    ]);
});

test('record type names follow the locale after another locale resolved them', function (): void {
    expect(Entities::getEntity('people')->getLabelPlural())->toBe('People');

    Locales::apply('de');

    expect(Entities::getEntity('people')->getLabelPlural())->toBe('Personen')
        ->and(Entities::getEntity('company')->getLabelSingular())->toBe('Unternehmen');
});

test('custom attribute tabs name each record type the way the sidebar does', function (): void {
    $tabs = Livewire::test(CustomAttributes::class)->instance()->entityTypes();

    expect($tabs->all())->toBe([
        'opportunity' => 'Opportunities',
        'people' => 'People',
        'company' => 'Companies',
        'note' => 'Notes',
        'task' => 'Tasks',
    ]);
});

test('the custom attributes form offers option colors for every type with colored options', function (string $type): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm(['type' => $type])
        ->assertSchemaComponentExists('settings.enable_option_colors', 'mountedActionSchema0');
})->with(['select', 'multi-select', 'tags-input']);

test('the custom attributes form saves the currency and decimals of a currency attribute', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm([
            'type' => 'currency',
            'name' => 'Annual contract',
            'settings.additional.currency_code' => 'EUR',
            'settings.additional.decimal_places' => 0,
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $field = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Annual contract')->sole();

    expect($field->settings->additional)->toMatchArray(['currency_code' => 'EUR', 'decimal_places' => 0]);
});

test('the custom attributes form saves an option color on a multi-select attribute', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm([
            'type' => 'multi-select',
            'name' => 'Segments',
            'settings.enable_option_colors' => true,
            'options' => [['name' => 'Enterprise', 'settings' => ['color' => OptionColor::Green->value]]],
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $field = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Segments')->sole();

    expect($field->settings->enable_option_colors)->toBeTrue()
        ->and($field->options->sole()->settings->color)->toBe(OptionColor::Green->value);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm([
            'type' => 'select',
            'name' => 'Brand tier',
            'settings.enable_option_colors' => true,
            'options' => [['name' => 'Gold', 'settings' => ['color' => '#123456']]],
        ])
        ->callMountedAction()
        ->assertHasActionErrors(['options']);
});

test('the custom attributes form keeps record values on a renamed option and clears them from a removed one', function (): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'select',
        'code' => 'tier',
        'name' => 'Tier',
    ]);
    [$gold, $silver] = collect(['Gold', 'Silver'])->map(fn (string $name, int $index): CustomAttributeOption => CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'name' => $name,
        'sort_order' => $index + 1,
    ]))->all();
    $holding = fn (CustomAttributeOption $option): CustomAttributeValue => CustomAttributeValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'company',
        'entity_id' => Company::factory()->recycle([$this->user, $this->workspace])->create()->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'tenant_id' => $this->workspace->getKey(),
        'string_value' => (string) $option->getKey(),
    ]);
    $goldValue = $holding($gold);
    $silverValue = $holding($silver);

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'company'])->mountAction('editField', ['fieldId' => $field->getKey()]);
    $table->set('mountedActions.0.data.options', collect($table->get('mountedActions.0.data.options'))
        ->reject(fn (array $item): bool => $item['id'] === (string) $silver->getKey())
        ->map(fn (array $item): array => [...$item, 'name' => 'Platinum'])
        ->all())
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($field->fresh()->options->pluck('name')->all())->toBe(['Platinum'])
        ->and($goldValue->fresh()->string_value)->toBe((string) $gold->getKey())
        ->and($silverValue->fresh()->string_value)->toBeNull();
});

test('the custom attributes form saves no rename when its option change is refused', function (): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'select',
        'code' => 'secret_tier',
        'name' => 'Secret tier',
        'settings' => new CustomAttributeSettingsData(encrypted: true),
    ]);
    $silver = collect(['Gold', 'Silver'])->map(fn (string $name, int $index): CustomAttributeOption => CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'name' => $name,
        'sort_order' => $index + 1,
    ]))->last();

    $table = livewire(ManageFieldsTable::class, ['entityType' => 'company'])->mountAction('editField', ['fieldId' => $field->getKey()]);
    $table->set('mountedActions.0.data.name', 'Vault tier')
        ->set('mountedActions.0.data.options', collect($table->get('mountedActions.0.data.options'))
            ->reject(fn (array $item): bool => $item['id'] === (string) $silver->getKey())
            ->all())
        ->callMountedAction()
        ->assertHasActionErrors(['options']);

    expect($field->fresh()->name)->toBe('Secret tier')
        ->and($field->fresh()->options)->toHaveCount(2);
});

test('the custom attributes form stops at the attribute limit for a record type', function (): void {
    $existing = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'company')->count();
    config(['chat.max_custom_attributes_per_entity' => $existing]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->callAction('createField', ['name' => 'One too many', 'type' => 'text'])
        ->assertHasActionErrors(['name']);

    expect(CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'One too many')->exists())->toBeFalse();
});

test('the fields table refuses a record type it does not manage', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'not_an_entity'])->assertNotFound();

    expect(fn (): Testable => livewire(ManageFieldsTable::class, ['entityType' => 'company'])->set('entityType', 'not_an_entity'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('the custom attributes page falls back to the first record type for an unknown one', function (): void {
    $page = Livewire::withQueryParams(['currentEntityType' => 'not_an_entity'])->test(CustomAttributes::class);
    $first = $page->instance()->entityTypes()->keys()->first();

    $page->assertSet('currentEntityType', $first)
        ->call('setCurrentEntityType', 'people')
        ->assertSet('currentEntityType', 'people')
        ->call('setCurrentEntityType', 'not_an_entity')
        ->assertSet('currentEntityType', $first)
        ->set('currentEntityType', 'not_an_entity')
        ->assertSet('currentEntityType', $first);
});

test('the custom attributes form refuses a duplicate name on its own record type whatever record type the client sends', function (): void {
    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'region',
        'name' => 'Region',
    ]);
    $other = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'text',
        'code' => 'territory',
        'name' => 'Territory',
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->callAction('createField', ['name' => 'Region', 'type' => 'text', 'entity_type' => 'people'])
        ->assertHasActionErrors(['name' => 'unique']);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('editField', ['fieldId' => $other->getKey()])
        ->fillForm(['entity_type' => 'people', 'name' => 'Region'])
        ->callMountedAction()
        ->assertHasActionErrors(['name' => 'unique']);

    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'type' => 'text',
        'code' => 'alias',
        'name' => 'Alias',
    ]);
    $person = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'type' => 'text',
        'code' => 'nickname',
        'name' => 'Nickname',
    ]);

    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('editField', ['fieldId' => $person->getKey()])
        ->fillForm(['name' => 'Alias'])
        ->callMountedAction()
        ->assertHasActionErrors(['name' => 'unique']);

    expect(CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Region')->count())->toBe(1)
        ->and($other->fresh()->name)->toBe('Territory')
        ->and($person->fresh()->name)->toBe('Nickname');
});

test('the custom attributes form refuses an option name longer than the column holds', function (): void {
    $form = livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm(['type' => 'select', 'name' => 'Tier', 'options' => [['name' => str_repeat('a', 300)]]])
        ->callMountedAction()
        ->assertHasActionErrors();

    expect($form->errors()->all())->toContain(__('custom-attributes::custom-attributes.field.form.options.too_long', ['max' => 255]))
        ->and(CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Tier')->exists())->toBeFalse();
});

test('the custom attributes form refuses two options with the same name in any case', function (): void {
    $form = livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm(['type' => 'select', 'name' => 'Tier', 'options' => [['name' => 'Gold'], ['name' => 'gold']]])
        ->callMountedAction()
        ->assertHasActionErrors();

    expect($form->errors()->all())->toContain(__('custom-attributes::custom-attributes.field.form.options.duplicate'))
        ->and(CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Tier')->exists())->toBeFalse();
});

test('the custom attributes form saves no attribute when one of its options fails to save', function (): void {
    CustomAttributeOption::creating(fn (): never => throw new RuntimeException('option write failed'));

    expect(fn (): Testable => livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->fillForm(['type' => 'select', 'name' => 'Tier', 'options' => [['name' => 'Gold']]])
        ->callMountedAction())
        ->toThrow(RuntimeException::class, 'option write failed');

    expect(CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Tier')->exists())->toBeFalse();
});

test('the custom attributes type picker labels each type in the language of the render', function (): void {
    $typeOptions = fn (): string => implode(' ', livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->mountAction('createField')
        ->instance()
        ->getSchema('mountedActionSchema0')
        ->getComponent('type')
        ->getOptions());

    Locales::apply('de');

    expect($typeOptions())->toContain('>Datum</span>');

    Locales::apply('en');
    CustomAttributesType::clearResolvedInstance(FieldManager::class);

    expect($typeOptions())
        ->toContain('>'.__('custom-attributes::custom-attributes.field_types.date').'</span>')
        ->not->toContain('Datum');
});

test('recoloring an option of an encrypted select keeps its name readable', function (): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'type' => 'select',
        'code' => 'secret_tier',
        'name' => 'Secret tier',
        'settings' => new CustomAttributeSettingsData(encrypted: true),
    ]);
    $option = CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'name' => 'Gold',
        'sort_order' => 1,
    ]);

    resolve(SetCustomAttributeOptions::class)->execute($this->user, $field, [
        'options' => [['id' => (string) $option->getKey(), 'name' => 'Gold', 'was' => 'Gold', 'color' => OptionColor::Green->value]],
        'removed' => [],
    ]);

    expect($option->fresh())
        ->name->toBe('Gold')
        ->settings->color->toBe(OptionColor::Green->value);
});

test('the custom attributes page hides its counts while the fields are searched, and the table reports a change', function (): void {
    livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->set('search', 'zzqq')
        ->assertDispatched('fields-search-updated', searching: true)
        ->set('search', '')
        ->assertDispatched('fields-search-updated', searching: false)
        ->callAction('createField', ['name' => 'Region', 'type' => 'text'])
        ->assertDispatched('fields-changed');

    Livewire::test(CustomAttributes::class)
        ->assertSeeHtml('fi-badge-label')
        ->dispatch('fields-search-updated', searching: true)
        ->assertDontSeeHtml('fi-badge-label')
        ->call('setCurrentEntityType', 'people')
        ->assertSet('searchingFields', false)
        ->assertSeeHtml('fi-badge-label');
});

test('the custom attributes page counts only the bound workspace and nothing when none is bound', function (): void {
    User::factory()->withWorkspace()->create();
    $page = Livewire::test(CustomAttributes::class)->instance();
    $own = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->workspace->getKey())->count();

    expect(array_sum($page->entityFieldCounts()))->toBe($own);

    resolve(CurrentWorkspace::class)->forget();
    resolve(CurrentWorkspace::class)->forget();

    expect($page->entityFieldCounts())->toBe([]);
});

/** @return list<string> */
function activeFieldCodes(string $workspaceId): array
{
    return CustomAttribute::query()->where('tenant_id', $workspaceId)->where('entity_type', 'company')->where('active', true)->orderBy('sort_order')->pluck('code')->all();
}

test('move down swaps a field with the next one, and does nothing at the end of the list', function (): void {
    $before = activeFieldCodes($this->workspace->getKey());
    $id = fn (string $code): string => (string) CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'company')->where('code', $code)->sole()->getKey();
    $table = livewire(ManageFieldsTable::class, ['entityType' => 'company'])
        ->callAction('moveFieldDown', arguments: ['fieldId' => $id($before[0])]);

    $swapped = [$before[1], $before[0], ...array_slice($before, 2)];
    expect(activeFieldCodes($this->workspace->getKey()))->toBe($swapped);

    $table->callAction('moveFieldDown', arguments: ['fieldId' => $id(array_last($before))]);
    expect(activeFieldCodes($this->workspace->getKey()))->toBe($swapped);

    $table->callAction('moveFieldUp', arguments: ['fieldId' => $id($before[0])]);
    expect(activeFieldCodes($this->workspace->getKey()))->toBe($before);
});
