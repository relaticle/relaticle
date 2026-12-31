<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\OpportunityField;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\OpportunityResource\RelationManagers\MeetingsRelationManager;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;

mutates(OpportunityResource::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);

    openOpportunitiesOnTheList($this->user, $this->workspace);
});

it('can render the index page', function (): void {
    livewire(ListOpportunities::class)
        ->loadTable()
        ->assertOk();
});

it('describes an empty list in one line', function (): void {
    livewire(ListOpportunities::class)
        ->loadTable()
        ->assertSee('Opportunities you add or import appear here.');
});

it('can render the view page', function (): void {
    $record = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $record->getKey()])
        ->assertOk();
});

it('draws an uncolored option and the overflow count as gray badges when option colors are on', function (): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'opportunity',
        'type' => 'multi-select',
        'code' => 'segments',
        'settings' => new CustomAttributeSettingsData(enable_option_colors: true),
    ]);

    foreach (['Enterprise' => null, 'SMB' => null, 'Mid-market' => '#16a34a', 'Public sector' => null] as $name => $color) {
        $field->options()->create([
            'tenant_id' => $this->workspace->getKey(),
            'name' => $name,
            'sort_order' => $field->options()->count(),
            'settings' => ['color' => $color],
        ]);
    }

    Opportunity::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['segments' => $field->options()->orderBy('sort_order')->pluck('id')->all()],
    ]);

    $html = livewire(ListOpportunities::class)->html();

    expect($html)->toMatch('/<span class="fi-badge fi-size-sm">\s*Enterprise\s*</')
        ->toMatch('/<span class="fi-badge fi-size-sm">\s*\+1\s*</')
        ->toMatch('/<span class="fi-badge fi-size-sm fi-color" style="[^"]+">\s*Mid-market\s*</');
});

it('shows only the selected options of a `:dataset` attribute as badges on the record page', function (string $type): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'opportunity',
        'type' => $type,
        'code' => 'segments',
        'settings' => new CustomAttributeSettingsData(enable_option_colors: $type === 'multi-select'),
    ]);

    foreach (['Enterprise' => '#16a34a', 'SMB' => null, 'Mid-market' => null] as $name => $color) {
        $field->options()->create([
            'tenant_id' => $this->workspace->getKey(),
            'name' => $name,
            'sort_order' => $field->options()->count(),
            'settings' => ['color' => $color],
        ]);
    }

    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['segments' => $field->options()->whereIn('name', ['Enterprise', 'SMB'])->pluck('id')->all()],
    ]);

    $html = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->html();

    expect($html)->toMatch($type === 'multi-select'
        ? '/<span class="fi-badge fi-size-sm fi-color" style="[^"]+">\s*Enterprise\s*</'
        : '/<span class="fi-badge fi-size-sm">\s*Enterprise\s*</')
        ->toMatch('/<span class="fi-badge fi-size-sm">\s*SMB\s*</')
        ->not->toContain('Mid-market')
        ->not->toContain('fi-checkbox-input');
})->with(['multi-select', 'checkbox-list']);

it('registers the meetings relation manager on the opportunity view page', function (): void {
    $record = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $managers = livewire(ViewOpportunity::class, ['record' => $record->getKey()])
        ->instance()
        ->getRelationManagers();

    expect($managers)->toContain(MeetingsRelationManager::class);
});

// Column metadata is checked against a single mounted table rather than one
// dataset case per column: mounting the page dominates the cost, and Filament's
// assertion messages already name the offending column.
it('exposes the expected table columns', function (): void {
    $table = livewire(ListOpportunities::class)->loadTable();

    foreach (['name', 'creator.name', 'deleted_at', 'created_at', 'updated_at'] as $column) {
        $table->assertTableColumnExists($column);
    }

    foreach (['name', 'creator.name', 'deleted_at', 'created_at', 'updated_at'] as $column) {
        $table->assertTableColumnVisible($column);
    }

    foreach (['name', 'creator.name'] as $column) {
        $table->assertCanRenderTableColumn($column);
    }

    foreach (['deleted_at', 'created_at', 'updated_at'] as $column) {
        $table->assertCanNotRenderTableColumn($column);
    }
});

it('can sort `:dataset` column', function (string $column): void {
    $records = Opportunity::factory(3)->recycle([$this->user, $this->workspace])->create();

    $sortingKey = data_get($records->first(), $column) instanceof BackedEnum
        ? fn (Model $record) => data_get($record, $column)->value
        : $column;

    livewire(ListOpportunities::class)
        ->loadTable()
        ->toggleAllTableColumns()
        ->sortTable($column)
        ->assertCanSeeTableRecords($records->sortBy($sortingKey), inOrder: true)
        ->sortTable($column, 'desc')
        ->assertCanSeeTableRecords($records->sortByDesc($sortingKey), inOrder: true);
})->with(['creator.name', 'deleted_at', 'created_at', 'updated_at']);

it('sorts the stage column by option position, not by option id', function (): void {
    $stage = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::STAGE)->sole();
    $options = $stage->options()->reorder()->orderBy('id')->get();
    $options->values()->each(fn (CustomAttributeOption $option, int $index): bool => $option->update(['sort_order' => $options->count() - $index]));

    $first = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $first->saveCustomAttributeValue($stage, $options->last()->getKey());
    $last = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $last->saveCustomAttributeValue($stage, $options->first()->getKey());

    livewire(ListOpportunities::class)
        ->toggleAllTableColumns()
        ->sortTable('custom_attributes.stage')
        ->assertCanSeeTableRecords([$first, $last], inOrder: true)
        ->sortTable('custom_attributes.stage', 'desc')
        ->assertCanSeeTableRecords([$last, $first], inOrder: true);
});

it('puts an opportunity without an amount last in each direction', function (string $direction, array $expected): void {
    $amount = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::AMOUNT)->sole();
    $records = [
        'empty' => Opportunity::factory()->recycle([$this->user, $this->workspace])->create(),
        'low' => Opportunity::factory()->recycle([$this->user, $this->workspace])->create(),
        'high' => Opportunity::factory()->recycle([$this->user, $this->workspace])->create(),
    ];
    $records['low']->saveCustomAttributeValue($amount, 1000);
    $records['high']->saveCustomAttributeValue($amount, 100000);

    livewire(ListOpportunities::class)
        ->toggleAllTableColumns()
        ->sortTable('custom_attributes.amount', $direction)
        ->assertCanSeeTableRecords(array_map(fn (string $key): Opportunity => $records[$key], $expected), inOrder: true);
})->with([
    'ascending' => ['asc', ['low', 'high', 'empty']],
    'descending' => ['desc', ['high', 'low', 'empty']],
]);

it('narrows the list with a contains rule on its name', function (): void {
    $records = Opportunity::factory(3)->recycle([$this->user, $this->workspace])->create();
    $value = $records->first()->name;

    livewire(ListOpportunities::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'name', 'condition' => 'contains', 'value' => $value]])
        ->assertCanSeeTableRecords($records->filter(fn (Model $record): bool => $record->name === $value))
        ->assertCanNotSeeTableRecords($records->filter(fn (Model $record): bool => $record->name !== $value));
});

it('narrows the list by creator to the records one member holds', function (): void {
    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($colleague, ['role' => 'member']);
    $mine = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['creator_id' => $this->user->getKey()]);
    $theirs = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['creator_id' => $colleague->getKey()]);

    livewire(ListOpportunities::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'creator', 'condition' => 'is_any_of', 'value' => [$colleague->getKey()]]])
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$mine]);
});

it('cannot display trashed records by default', function (): void {
    $records = Opportunity::factory()->count(4)->recycle([$this->user, $this->workspace])->create();
    $trashedRecords = Opportunity::factory()->trashed()->count(6)->recycle([$this->user, $this->workspace])->create();

    livewire(ListOpportunities::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records)
        ->assertCanNotSeeTableRecords($trashedRecords)
        ->assertCountTableRecords(4);
});

it('can paginate records', function (): void {
    $records = Opportunity::factory(20)->recycle([$this->user, $this->workspace])->create();

    livewire(ListOpportunities::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records->take(10), inOrder: true)
        ->call('gotoPage', 2)
        ->assertCanSeeTableRecords($records->skip(10)->take(10), inOrder: true);
});

it('can bulk delete records', function (): void {
    $records = Opportunity::factory(5)->recycle([$this->user, $this->workspace])->create();

    livewire(ListOpportunities::class)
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

it('can create an opportunity', function (): void {
    livewire(ListOpportunities::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => 'Big Deal',
        ])
        ->assertHasNoActionErrors();

    $this->assertDatabaseHas(Opportunity::class, [
        'name' => 'Big Deal',
        'workspace_id' => $this->workspace->id,
    ]);
});

it('labels the contact select point of contact in the `:dataset` modal', function (string $action): void {
    $record = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $page = ($action === 'edit'
        ? livewire(ViewOpportunity::class, ['record' => $record->getKey()])->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'))
        : livewire(ListOpportunities::class)->loadTable()->mountAction($action))
        ->instance();

    expect($page->getSchema($page->getMountedActionSchemaName())->toHtml())->toContain('Point of Contact');
})->with(['create', 'edit']);

it('can edit an opportunity', function (): void {
    $record = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $record->getKey()])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Updated Opportunity',
        ])
        ->assertHasNoActionErrors();

    expect($record->refresh()->name)->toBe('Updated Opportunity');
});

it('saves an opportunity whose amount has more decimals than the amount field now allows', function (): void {
    $record = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $record->saveCustomAttributes(['amount' => 999.75]);

    $amount = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->sole();
    $amount->update(['settings' => [...$amount->settings->toArray(), 'additional' => [...$amount->settings->additional, 'decimal_places' => 0]]]);

    livewire(ViewOpportunity::class, ['record' => $record->getKey()])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Renamed Opportunity',
        ])
        ->assertHasNoActionErrors();

    $record->refresh()->load('customAttributeValues.customAttribute');

    expect($record->name)->toBe('Renamed Opportunity')
        ->and($record->getCustomAttributeValue($amount))->toBe(999.75);
});

it('offers delete for a opportunity in the bulk bar, not on its row', function (): void {
    $record = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ListOpportunities::class)
        ->loadTable()
        ->assertActionDoesNotExist(TestAction::make('delete')->table($record))
        ->assertActionExists(TestAction::make('delete')->table()->bulk());
});

it('validates name is required on create', function (): void {
    livewire(ListOpportunities::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => null,
        ])
        ->assertHasActionErrors(['name' => 'required']);
});

it('refuses a name longer than the column holds', function (): void {
    livewire(ListOpportunities::class)
        ->callAction('create', data: [
            'name' => str_repeat('a', 256),
        ])
        ->assertHasActionErrors(['name' => 'max']);
});

it('has `:dataset` filter', function (string $filter): void {
    livewire(ListOpportunities::class)
        ->loadTable()
        ->assertTableFilterExists($filter);
})->with(['conditions', 'trashed']);

it('sets creator_id and workspace_id via observer when creating an opportunity', function (): void {
    livewire(ListOpportunities::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => 'Observer Test Deal',
        ])
        ->assertHasNoActionErrors();

    $opportunity = Opportunity::query()->where('name', 'Observer Test Deal')->first();

    expect($opportunity->creator_id)->toBe($this->user->id)
        ->and($opportunity->workspace_id)->toBe($this->workspace->id);
});

it('authorizes workspace member to view and update own workspace opportunity', function (): void {
    $record = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    expect($this->user->can('view', $record))->toBeTrue()
        ->and($this->user->can('update', $record))->toBeTrue()
        ->and($this->user->can('delete', $record))->toBeTrue();
});

it('denies non-workspace-member from viewing another workspace opportunity', function (): void {
    $otherUser = User::factory()->withWorkspace()->create();
    $otherWorkspace = $otherUser->currentWorkspace;

    $this->actingAs($otherUser);
    $record = Opportunity::factory()->for($otherWorkspace)->create();
    $this->actingAs($this->user);

    expect($this->user->can('view', $record))->toBeFalse()
        ->and($this->user->can('update', $record))->toBeFalse()
        ->and($this->user->can('delete', $record))->toBeFalse();
});

/**
 * The date-time table column converts to the viewer's zone, but a date-only field must
 * not: a bare close date has no time of day, so shifting it moves the day itself for
 * anyone west of UTC. Los Angeles is UTC-7 in August, so a naive conversion of
 * 2026-08-19 00:00 renders as the 18th.
 */
it('does not shift a date-only custom attribute into the user timezone', function (): void {
    $this->user->forceFill(['timezone' => 'America/Los_Angeles'])->save();
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $closeDateField = DB::table('custom_attributes')
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'close_date')
        ->value('id');

    expect($closeDateField)->not->toBeNull();

    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $opportunity->saveCustomAttributes(['close_date' => '2026-08-19']);

    livewire(ListOpportunities::class)
        ->loadTable()
        ->assertOk()
        ->assertSee('Aug 19, 2026')
        ->assertDontSee('Aug 18, 2026');
});

it('keeps the attribute columns in their order after one was switched off and on again', function (): void {
    $amount = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::AMOUNT->value)->firstOrFail();
    $amount->update(['active' => false]);
    $amount->update(['active' => true]);

    $columns = array_keys(livewire(ListOpportunities::class)->loadTable()->instance()->getTable()->getColumns());

    expect(array_values(array_filter($columns, fn (string $name): bool => str_starts_with($name, 'custom_attributes.'))))
        ->toBe(['custom_attributes.amount', 'custom_attributes.close_date', 'custom_attributes.stage']);
});
