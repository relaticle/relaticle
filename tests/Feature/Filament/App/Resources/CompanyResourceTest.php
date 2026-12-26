<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\CompanyResource\RelationManagers\MeetingsRelationManager;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectInput\RecordSelectInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RelationshipPicker\RelationshipPickerComponent;
use Tests\Helpers\RecordFieldFixture;

mutates(CompanyResource::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));
});

it('can render the index page', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->assertOk();
});

it('draws the company list first and loads its rows in a second request', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Northwind Traders']);

    livewire(ListCompanies::class)
        ->assertSeeHtml('fi-ta-table-loading-ctn')
        ->assertSeeHtml('fi-ta-skeleton-bar')
        ->assertDontSee('Northwind Traders')
        ->loadTable()
        ->assertDontSeeHtml('fi-ta-table-loading-ctn')
        ->assertDontSeeHtml('fi-ta-skeleton-bar')
        ->assertSee('Northwind Traders');
});

it('describes an empty list in one line', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->assertSee('Companies you add or import appear here.');
});

it('leaves the empty list description off a search or filter that finds nothing', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Acme',
        'creation_source' => CreationSource::WEB,
    ]);

    livewire(ListCompanies::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'name', 'condition' => 'contains', 'value' => 'zzqx-no-match']])
        ->assertCountTableRecords(0)
        ->assertDontSee('Companies you add or import appear here.');

    livewire(ListCompanies::class)
        ->loadTable()
        ->set('tableFilters.conditions.rules', [['field' => 'creation_source', 'condition' => 'is_any_of', 'value' => [CreationSource::IMPORT->value]]])
        ->assertCountTableRecords(0)
        ->assertDontSee('Companies you add or import appear here.');
});

it('can render the view page', function (): void {
    $record = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $record->getKey()])
        ->assertOk();
});

it('registers the meetings relation manager on the company view page', function (): void {
    $record = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $managers = livewire(ViewCompany::class, ['record' => $record->getKey()])
        ->instance()
        ->getRelationManagers();

    expect($managers)->toContain(MeetingsRelationManager::class);
});

// Column metadata is checked against a single mounted table rather than one
// dataset case per column: mounting the page dominates the cost, and Filament's
// assertion messages already name the offending column.
it('exposes the expected table columns', function (): void {
    $columns = ['name', 'accountOwner.name', 'creator.name', 'deleted_at', 'created_at', 'updated_at'];
    $renderable = ['name', 'accountOwner.name', 'creator.name', 'created_at', 'updated_at'];

    $table = livewire(ListCompanies::class)->loadTable();

    foreach ($columns as $column) {
        $table->assertTableColumnExists($column)
            ->assertTableColumnVisible($column);
    }

    foreach ($renderable as $column) {
        $table->assertCanRenderTableColumn($column);
    }

    $table->assertCanNotRenderTableColumn('deleted_at');
});

it('can sort `:dataset` column', function (string $column): void {
    $records = Company::factory(3)->recycle([$this->user, $this->workspace])->create();

    $sortingKey = data_get($records->first(), $column) instanceof BackedEnum
        ? fn (Model $record) => data_get($record, $column)->value
        : $column;

    livewire(ListCompanies::class)
        ->loadTable()
        ->toggleAllTableColumns()
        ->sortTable($column)
        ->assertCanSeeTableRecords($records->sortBy($sortingKey), inOrder: true)
        ->sortTable($column, 'desc')
        ->assertCanSeeTableRecords($records->sortByDesc($sortingKey), inOrder: true);
})->with(['name', 'accountOwner.name', 'creator.name', 'deleted_at', 'created_at', 'updated_at']);

it('narrows the list with a contains rule on its name', function (): void {
    $records = Company::factory(3)->recycle([$this->user, $this->workspace])->create();
    $value = $records->first()->name;

    livewire(ListCompanies::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'name', 'condition' => 'contains', 'value' => $value]])
        ->assertCanSeeTableRecords($records->filter(fn (Model $record): bool => $record->name === $value))
        ->assertCanNotSeeTableRecords($records->filter(fn (Model $record): bool => $record->name !== $value));
});

it('narrows the list by accountOwner to the records one member holds', function (): void {
    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($colleague, ['role' => 'member']);
    $mine = Company::factory()->recycle([$this->user, $this->workspace])->create(['account_owner_id' => $this->user->getKey()]);
    $theirs = Company::factory()->recycle([$this->user, $this->workspace])->create(['account_owner_id' => $colleague->getKey()]);

    livewire(ListCompanies::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'accountOwner', 'condition' => 'is_any_of', 'value' => [$colleague->getKey()]]])
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$mine]);
});

it('narrows the list by creator to the records one member holds', function (): void {
    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($colleague, ['role' => 'member']);
    $mine = Company::factory()->recycle([$this->user, $this->workspace])->create(['creator_id' => $this->user->getKey()]);
    $theirs = Company::factory()->recycle([$this->user, $this->workspace])->create(['creator_id' => $colleague->getKey()]);

    livewire(ListCompanies::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'creator', 'condition' => 'is_any_of', 'value' => [$colleague->getKey()]]])
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$mine]);
});

it('cannot display trashed records by default', function (): void {
    $records = Company::factory()->count(4)->recycle([$this->user, $this->workspace])->create();
    $trashedRecords = Company::factory()->trashed()->count(6)->recycle([$this->user, $this->workspace])->create();

    livewire(ListCompanies::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records)
        ->assertCanNotSeeTableRecords($trashedRecords)
        ->assertCountTableRecords(4);
});

it('can paginate records', function (): void {
    $records = Company::factory(30)->recycle([$this->user, $this->workspace])->create();

    // Fetch records with the same sort order as the table (created_at DESC)
    $sortedRecords = Company::query()
        ->whereIn('id', $records->pluck('id'))
        ->orderBy('created_at', 'desc')
        ->get();

    livewire(ListCompanies::class)
        ->loadTable()
        ->assertCanSeeTableRecords($sortedRecords->take(25), inOrder: true)
        ->call('gotoPage', 2)
        ->assertCanSeeTableRecords($sortedRecords->skip(25), inOrder: true);
});

it('offers a per page choice only once there is more than one page of records', function (): void {
    Company::factory(25)->recycle([$this->user, $this->workspace])->create();

    livewire(ListCompanies::class)
        ->loadTable()
        ->assertDontSeeHtml('fi-pagination-records-per-page-select');

    Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ListCompanies::class)
        ->loadTable()
        ->assertSeeHtml('fi-pagination-records-per-page-select');
});

it('can bulk delete records', function (): void {
    $records = Company::factory(5)->recycle([$this->user, $this->workspace])->create();

    livewire(ListCompanies::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records)
        ->selectTableRecords($records)
        // NOTE: Using direct action array instead of TestAction::make()->bulk()
        // because TestAction triggers unnecessary form building during bulk actions
        ->callAction([['name' => 'delete', 'context' => ['table' => true, 'bulk' => true]]])
        ->assertNotified()
        ->assertCanNotSeeTableRecords($records);

    $this->assertSoftDeleted($records);
});

it('can create a company', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => 'Acme Corp',
        ])
        ->assertHasNoActionErrors();

    $this->assertDatabaseHas(Company::class, [
        'name' => 'Acme Corp',
        'workspace_id' => $this->workspace->id,
    ]);
});

it('can edit a company', function (): void {
    $record = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $record->getKey()])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Updated Company',
        ])
        ->assertHasNoActionErrors();

    expect($record->refresh()->name)->toBe('Updated Company');
});

it('offers delete for a company in the bulk bar, not on its row', function (): void {
    $record = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ListCompanies::class)
        ->loadTable()
        ->assertActionDoesNotExist(TestAction::make('delete')->table($record))
        ->assertActionExists(TestAction::make('delete')->table()->bulk());
});

it('validates name is required on create', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => null,
        ])
        ->assertHasActionErrors(['name' => 'required']);
});

it('refuses a name longer than the column holds', function (): void {
    livewire(ListCompanies::class)
        ->callAction('create', data: [
            'name' => str_repeat('a', 256),
        ])
        ->assertHasActionErrors(['name' => 'max']);
});

it('has `:dataset` filter', function (string $filter): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->assertTableFilterExists($filter);
})->with(['conditions', 'trashed']);

it('sets creator_id and workspace_id via observer when creating a company', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => 'Observer Test Corp',
        ])
        ->assertHasNoActionErrors();

    $company = Company::query()->where('name', 'Observer Test Corp')->first();

    expect($company->creator_id)->toBe($this->user->id)
        ->and($company->workspace_id)->toBe($this->workspace->id);
});

it('authorizes workspace member to view and update own workspace company', function (): void {
    $record = Company::factory()->recycle([$this->user, $this->workspace])->create();

    expect($this->user->can('view', $record))->toBeTrue()
        ->and($this->user->can('update', $record))->toBeTrue()
        ->and($this->user->can('delete', $record))->toBeTrue();
});

it('denies non-workspace-member from viewing another workspace company', function (): void {
    $otherUser = User::factory()->withWorkspace()->create();
    $otherWorkspace = $otherUser->currentWorkspace;

    $this->actingAs($otherUser);
    $record = Company::factory()->for($otherWorkspace)->create();
    $this->actingAs($this->user);

    expect($this->user->can('view', $record))->toBeFalse()
        ->and($this->user->can('update', $record))->toBeFalse()
        ->and($this->user->can('delete', $record))->toBeFalse();
});

// --- Issue #282 Bug 3: adding a new tag while editing adds it to the option list ---

it('adds a newly typed tags-input value to the option list when editing a company', function (): void {
    $cf = CustomAttribute::forceCreate([
        'tenant_id' => $this->workspace->id,
        'code' => 'edit_labels282',
        'name' => 'Edit Labels',
        'type' => 'tags-input',
        'entity_type' => 'company',
        'sort_order' => 50,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);
    $cf->options()->forceCreate([
        'custom_attribute_id' => $cf->id,
        'tenant_id' => $this->workspace->id,
        'name' => 'Existing',
        'sort_order' => 1,
    ]);

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->callAction(
            TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'),
            data: [
                'name' => $company->name,
                'custom_attributes' => ['edit_labels282' => ['Existing', 'TypedDuringEdit']],
            ],
        )
        ->assertHasNoActionErrors();

    $optionNames = $cf->refresh()->options->pluck('name')->all();
    expect($optionNames)->toContain('Existing')
        ->toContain('TypedDuringEdit');
});

it('keeps the slash menu but not the document canvas on a rich-editor field added to companies', function (): void {
    CustomAttribute::forceCreate([
        'tenant_id' => $this->workspace->id,
        'code' => 'account_plan',
        'name' => 'Account plan',
        'type' => 'rich-editor',
        'entity_type' => 'company',
        'sort_order' => 50,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);

    $page = livewire(ListCompanies::class)
        ->loadTable()
        ->mountAction('create')
        ->instance();

    $editor = collect($page->getSchema($page->getMountedActionSchemaName())->getFlatComponents(withHidden: true))
        ->first(fn (Component $component): bool => $component instanceof RichEditor);

    expect($editor->getToolbarButtons())->toBe([])
        ->and($editor->getExtraAttributes())->toHaveKey('data-slash-menu')
        ->and($editor->getExtraAttributes())->not->toHaveKey('class');
});

it('renders a select option name as text on the create form when option colours are on', function (): void {
    $field = CustomAttribute::forceCreate([
        'tenant_id' => $this->workspace->id,
        'code' => 'pipeline_stage',
        'name' => 'Pipeline stage',
        'type' => 'select',
        'entity_type' => 'company',
        'sort_order' => 50,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData(enable_option_colors: true),
    ]);

    $payload = '<img src=x onerror=alert(1)>';

    $option = $field->options()->forceCreate([
        'custom_attribute_id' => $field->id,
        'tenant_id' => $this->workspace->id,
        'name' => $payload,
        'sort_order' => 1,
    ]);

    $page = livewire(ListCompanies::class)
        ->loadTable()
        ->mountAction('create')
        ->instance();

    $select = collect($page->getSchema($page->getMountedActionSchemaName())->getFlatComponents(withHidden: true))
        ->first(fn (Component $component): bool => $component instanceof Select && $component->getName() === 'custom_attributes.pipeline_stage');

    expect($select->isHtmlAllowed())->toBeTrue()
        ->and($select->getOptions()[$option->id])->toBe(e($payload));
});

it('words every option picker and every record picker the same way on the create form', function (): void {
    foreach (['select', 'multi-select'] as $order => $type) {
        CustomAttribute::forceCreate([
            'tenant_id' => $this->workspace->id,
            'code' => "picker_{$order}",
            'name' => "Picker {$order}",
            'type' => $type,
            'entity_type' => 'company',
            'sort_order' => 60 + $order,
            'active' => true,
            'system_defined' => false,
        ]);
    }

    RecordFieldFixture::paired($this->workspace, 'company', 'people', 'contacts', 'employer');
    RecordFieldFixture::record($this->workspace, 'company', 'opportunity', 'referrals');

    $page = livewire(ListCompanies::class)
        ->mountAction('create')
        ->instance();

    $components = collect($page->getSchema($page->getMountedActionSchemaName())->getFlatComponents(withHidden: true));

    $optionPickers = $components
        ->filter(fn (Component $component): bool => $component instanceof Select && str_starts_with((string) $component->getName(), 'custom_attributes.picker_'))
        ->map(fn (Select $select): array => [$select->getPlaceholder(), (string) $select->getSearchPrompt()])
        ->values()
        ->all();

    $recordPickers = $components
        ->filter(fn (Component $component): bool => $component instanceof RelationshipPickerComponent || $component instanceof RecordSelectInputComponent)
        ->map(fn (RelationshipPickerComponent|RecordSelectInputComponent $picker): array => [$picker->getEmptyStateLabel(), $picker->getPlaceholder(), $picker->getAddLabel()])
        ->values()
        ->all();

    expect($optionPickers)->toBe([
        ['Select option…', 'Search options…'],
        ['Select option…', 'Search options…'],
    ])->and($recordPickers)->toBe([
        ['Select record…', 'Search records…', 'Add record…'],
        ['Select record…', 'Search records…', 'Add record…'],
    ]);
});

it('records a company created in the panel as created on the web', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->callAction('create', data: ['name' => 'Panel Made'])
        ->assertHasNoActionErrors();

    expect(Company::query()->where('name', 'Panel Made')->sole()->creation_source)->toBe(CreationSource::WEB);
});

it('heads every column but the record name with an icon and an escaped label', function (): void {
    CustomAttribute::forceCreate([
        'tenant_id' => $this->workspace->id,
        'code' => 'tier',
        'name' => '<b>Tier</b>',
        'type' => 'text',
        'entity_type' => 'company',
        'sort_order' => 50,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);

    $hasIcon = fn (Column $column): bool => str_contains((string) $column->getLabel(), '<svg');

    livewire(ListCompanies::class)
        ->loadTable()
        ->assertTableColumnExists('name', fn (Column $column): bool => ! $hasIcon($column))
        ->assertTableColumnExists('accountOwner.name', $hasIcon)
        ->assertTableColumnExists('created_at', $hasIcon)
        ->assertTableColumnExists('custom_attributes.tier', function (Column $column) use ($hasIcon): bool {
            $label = (string) $column->getLabel();

            return $hasIcon($column)
                && str_contains($label, '&lt;b&gt;Tier&lt;/b&gt;')
                && ! str_contains($label, '<b>Tier</b>');
        });
});
