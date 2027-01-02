<?php

declare(strict_types=1);

use App\Actions\Company\UpdateCompany;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Data\SeenValue;
use App\Enums\WorkspaceRole;
use App\Exceptions\StaleRecordException;
use App\Filament\Components\Infolists\EditableField;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Carbon\CarbonInterface;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Filament\Integration\Builders\FormContainer;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(UpdateCompany::class, UpdatePeople::class, UpdateOpportunity::class, ViewCompany::class, ViewPeople::class, ViewOpportunity::class, EditableField::class, SeenValue::class, FormContainer::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
});

function editAllAction(): TestAction
{
    return TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist');
}

it('saves an edit all change through the update action when nothing changed meanwhile', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->callAction(editAllAction(), data: ['name' => 'Acme Two'])
        ->assertHasNoActionErrors();

    expect($company->fresh()->name)->toBe('Acme Two');
});

function editField(string $field): TestAction
{
    return TestAction::make('editField')->arguments(['field' => $field]);
}

/**
 * @return array<string, string>
 */
function inlinePartials(Testable $page, string ...$rows): array
{
    $partials = $page->effects['partials'] ?? [];

    expect($page->effects)->not->toHaveKey('html')
        ->and(array_keys($partials))->toBe(array_map(fn (string $row): string => "schema-component::{$row}", $rows));

    return array_combine($rows, array_values($partials));
}

function dealCode(object $test, string $code = 'deal_code', string $type = 'text', array $settings = []): CustomAttribute
{
    return CustomAttribute::factory()->create(['tenant_id' => $test->workspace->getKey(), 'entity_type' => 'opportunity', 'type' => $type, 'code' => $code, 'name' => ucfirst($code), 'settings' => $settings]);
}

function seen(Opportunity|People|Company $record, string|CustomAttribute $field): string
{
    return SeenValue::of($record->fresh('customAttributeValues.customAttribute'), $field)->fingerprint;
}

function customValue(Opportunity $opportunity, CustomAttribute $attribute): mixed
{
    return $opportunity->fresh()->load('customAttributeValues.customAttribute')->getCustomAttributeValue($attribute);
}

it('saves one custom attribute from its own modal', function (): void {
    dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->callAction(editField('custom_attributes.deal_code'), data: ['custom_attributes' => ['deal_code' => 'NEW-002']])
        ->assertHasNoActionErrors()
        ->assertSee('NEW-002');
});

it('keeps the other custom attributes when one is saved', function (): void {
    $code = dealCode($this);
    $region = dealCode($this, 'region');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001', 'region' => 'EMEA']]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->callAction(editField('custom_attributes.deal_code'), data: ['custom_attributes' => ['deal_code' => 'NEW-002']])
        ->assertHasNoActionErrors();

    expect(customValue($opportunity, $code))->toBe('NEW-002')
        ->and(customValue($opportunity, $region))->toBe('EMEA');
});

it('clears a custom attribute saved as empty', function (): void {
    $code = dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->callAction(editField('custom_attributes.deal_code'), data: ['custom_attributes' => ['deal_code' => null]])
        ->assertHasNoActionErrors();

    expect(customValue($opportunity, $code))->toBeNull();
});

it('saves a native field from its own modal', function (): void {
    $owner = User::factory()->create();
    $this->workspace->users()->attach($owner, ['role' => WorkspaceRole::Member->value]);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->callAction(editField('accountOwner.name'), data: ['account_owner_id' => $owner->getKey()])
        ->assertHasNoActionErrors();

    expect($company->fresh()->account_owner_id)->toBe($owner->getKey());
});

it('refuses a company from another workspace on a person', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();
    $original = $person->company_id;
    $foreign = Company::factory()->create();

    livewire(ViewPeople::class, ['record' => $person->getKey()])
        ->callAction(editField('company.name'), data: ['company_id' => $foreign->getKey()])
        ->assertHasActionErrors(['company_id']);

    expect($person->fresh()->company_id)->toBe($original);
});

it('keeps the input when the value fails validation', function (): void {
    dealCode($this, 'contact_email', 'email');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->callAction(editField('custom_attributes.contact_email'), data: ['custom_attributes' => ['contact_email' => 'not-an-email']])
        ->assertHasActionErrors()
        ->assertActionMounted('editField');
});

it('refuses a field key outside the allowlist', function (string $key): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->mountAction(editField($key))
        ->assertActionNotMounted('editField')
        ->assertOk();
})->with(['workspace_id', 'workspace.name']);

it('refuses a read-only custom attribute', function (): void {
    dealCode($this, 'synced_code', 'text', ['read_only' => true]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.synced_code'))
        ->assertActionNotMounted('editField')
        ->assertOk();
});

it('locks a read-only custom attribute and says why', function (): void {
    dealCode($this, 'synced_code', 'text', ['read_only' => true]);
    dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertDontSeeHtml('data-editable-field="custom_attributes.synced_code"')
        ->assertSeeHtml('data-editable-field="custom_attributes.deal_code"')
        ->assertSeeHtml('class="fi-editable-locked"')
        ->assertSeeHtml('aria-label="'.e(__('filament/record-page.inline_edit.read_only')).'"');
});

it('does not let a viewer open the field modal', function (): void {
    dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.deal_code'))
        ->assertActionNotMounted('editField')
        ->assertOk();
});

it('refuses the save when the member became a viewer after the modal opened', function (): void {
    $code = dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.deal_code'))
        ->fillForm(['custom_attributes' => ['deal_code' => 'MINE']]);

    $this->workspace->users()->updateExistingPivot($member->getKey(), ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($member->fresh());

    $page->callMountedAction()->assertActionNotMounted('editField');

    expect(customValue($opportunity, $code))->toBe('OLD-001');
});

it('refuses a stale save from the field modal and keeps the value', function (): void {
    $code = dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.deal_code'))
        ->fillForm(['custom_attributes' => ['deal_code' => 'MINE']]);

    $opportunity->fresh()->saveCustomAttributeValue($code, 'THEIRS');

    $page->callMountedAction()->assertNotified(__('filament/record-page.inline_edit.stale'))->assertSee('THEIRS');

    expect(customValue($opportunity, $code))->toBe('THEIRS');
});

it('saves from a modal opened after another tab changed the record', function (): void {
    $code = dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()]);

    $opportunity->fresh()->saveCustomAttributeValue($code, 'THEIRS');

    $page->mountAction(editField('custom_attributes.deal_code'))
        ->fillForm(['custom_attributes' => ['deal_code' => 'MINE']])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(customValue($opportunity, $code))->toBe('MINE');
});

it('fills and saves a select custom attribute by option', function (): void {
    $stage = dealCode($this, 'stage_pick', 'select');
    $first = $stage->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Alpha', 'sort_order' => 1]);
    $second = $stage->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Beta', 'sort_order' => 2]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['stage_pick' => $first->getKey()]]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.stage_pick'))
        ->assertSchemaStateSet(['custom_attributes' => ['stage_pick' => $first->getKey()]])
        ->fillForm(['custom_attributes' => ['stage_pick' => $second->getKey()]])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(customValue($opportunity, $stage))->toBe($second->getKey());
});

it('fills and saves a date custom attribute', function (): void {
    $closes = dealCode($this, 'closes_on', 'date');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['closes_on' => '2026-03-04']]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.closes_on'))
        ->assertSchemaStateSet(['custom_attributes' => ['closes_on' => '2026-03-04 00:00:00']])
        ->fillForm(['custom_attributes' => ['closes_on' => '2026-05-06']])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(customValue($opportunity, $closes)->toDateString())->toBe('2026-05-06');
});

it('marks every editable detail for a member who can update', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertSeeHtml('data-editable-field="company.name"')
        ->assertSeeHtml('data-editable-field="contact.name"');
});

it('marks the stage bar as editable', function (): void {
    expect(CustomAttribute::query()->forEntity(Opportunity::class)->where('code', 'stage')->exists())->toBeTrue();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertSeeHtml('fi-record-stage-button')
        ->assertSeeHtml('saveFieldValue')
        ->assertSeeHtml('custom_attributes.stage');
});

it('marks nothing for a viewer and tells them why with a lock', function (string $page, string $model): void {
    $record = $model::factory()->recycle([$this->user, $this->workspace])->create();
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire($page, ['record' => $record->getKey()])
        ->assertDontSeeHtml('data-editable-field')
        ->assertDontSeeHtml('fi-editable-pencil')
        ->assertSeeHtml('fi-record-locked')
        ->assertSee(__('workspaces.capabilities.records.update.denied'));
})->with([
    'company' => [ViewCompany::class, Company::class],
    'person' => [ViewPeople::class, People::class],
    'opportunity' => [ViewOpportunity::class, Opportunity::class],
]);

it('marks nothing on a deleted record and says why with a lock', function (string $page, string $model): void {
    $record = $model::factory()->recycle([$this->user, $this->workspace])->create();
    $record->delete();

    livewire($page, ['record' => $record->getKey()])
        ->assertDontSeeHtml('data-editable-field')
        ->assertDontSeeHtml('fi-record-stage-button')
        ->assertSeeHtml('fi-record-locked')
        ->assertSee(__('filament/record-page.inline_edit.deleted'))
        ->assertActionDoesNotExist(editAllAction());
})->with([
    'company' => [ViewCompany::class, Company::class],
    'person' => [ViewPeople::class, People::class],
    'opportunity' => [ViewOpportunity::class, Opportunity::class],
]);

it('shows no lock to a member who may edit', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->assertSeeHtml('data-editable-field')
        ->assertDontSeeHtml('fi-record-locked')
        ->assertDontSee(__('workspaces.capabilities.records.update.denied'));
});

it('marks nothing in the preview slide-over and shows no lock there', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey(), 'isEmbedded' => true])
        ->assertDontSeeHtml('data-editable-field')
        ->assertDontSeeHtml('fi-record-locked');
});

it('keeps the linked chip navigating beside its pencil', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $company->getKey()]);

    livewire(ViewPeople::class, ['record' => $person->getKey()])
        ->assertSeeHtml('href="'.CompanyResource::getUrl('view', [$company]).'"')
        ->assertSeeHtml('data-editable-field="company.name"')
        ->assertSeeHtml('fi-editable-pencil');
});

it('makes the whole linked row open the editor, empty value included', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['contact_id' => null]);

    $html = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->html();

    expect($html)
        ->toMatch('/data-editable-field="contact\\.name"[^>]*role="button"[^>]*tabindex="0"/')
        ->toMatch('/data-editable-field="company\\.name"[^>]*role="button"/');
});

it('decorates a custom attribute in the details rail', function (): void {
    dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertSeeHtml('data-editable-field="custom_attributes.deal_code"');
});

it('keeps the highlight cards read-only and edits their value in the details rail', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $html = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertSeeHtml('fi-record-highlight')
        ->assertSeeHtml('fi-record-stage-button')
        ->html();

    expect(substr_count($html, 'data-editable-field="custom_attributes.amount"'))->toBe(1);
});

it('does not decorate a read-only custom attribute', function (): void {
    dealCode($this, 'synced_code', 'text', ['read_only' => true]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertDontSeeHtml('data-editable-field="custom_attributes.synced_code"');
});

it('decorates a detail past the eighth', function (): void {
    foreach (range(1, 8) as $position) {
        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->getKey(),
            'entity_type' => 'company',
            'type' => 'text',
            'code' => "extra_{$position}",
            'name' => "Extra detail {$position}",
            'sort_order' => 100 + $position,
        ]);
    }
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->assertSeeHtml('data-editable-field="custom_attributes.extra_8"');
});

it('saves a text custom attribute in place', function (): void {
    $code = dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->assertSet('editingField', 'custom_attributes.deal_code')
        ->set('inlineEditData.custom_attributes.deal_code', 'NEW-002')
        ->call('saveInlineEdit')
        ->assertSet('editingField', null)
        ->assertDispatched('inline-edit-saved', row: 'infolist.custom_attributes.deal_code')
        ->assertSee('NEW-002');

    expect(customValue($opportunity, $code))->toBe('NEW-002');
});

it('draws the editor only in the row that opened it', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.amount', 'infolist.custom_attributes.amount')
        ->assertSet('editingRow', 'infolist.custom_attributes.amount');

    $html = inlinePartials($page, 'infolist.custom_attributes.amount')['infolist.custom_attributes.amount'];

    expect(substr_count($html, 'id="inlineEditForm.custom_attributes.amount"'))->toBe(1)
        ->and(substr_count($html, 'fi-inline-editing'))->toBe(1);
});

it('re-renders only the row that closes and the row that opens when the editor moves', function (): void {
    dealCode($this, 'deal_code');
    dealCode($this, 'notes', 'textarea');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->call('startInlineEdit', 'custom_attributes.notes', 'infolist.custom_attributes.notes')
        ->assertSet('editingRow', 'infolist.custom_attributes.notes');

    $partials = inlinePartials($page, 'infolist.custom_attributes.deal_code', 'infolist.custom_attributes.notes');

    expect($partials['infolist.custom_attributes.deal_code'])->not->toContain('id="inlineEditForm.custom_attributes.deal_code"')
        ->and($partials['infolist.custom_attributes.notes'])->toContain('id="inlineEditForm.custom_attributes.notes"');

    $page->call('cancelInlineEdit')->assertSet('editingRow', null);

    expect(inlinePartials($page, 'infolist.custom_attributes.notes')['infolist.custom_attributes.notes'])->not->toContain('id="inlineEditForm.custom_attributes.notes"');
});

dataset('in-place field types', [
    'text' => ['text', fn (): string => 'Acme deal', fn (mixed $stored): mixed => $stored],
    'number' => ['number', fn (): string => '42', fn (mixed $stored): mixed => (string) $stored],
    'currency' => ['currency', fn (): string => '1250.5', fn (mixed $stored): mixed => (string) $stored],
    'email' => ['email', fn (): array => ['ceo@example.com'], fn (mixed $stored): mixed => $stored],
    'phone' => ['phone', fn (): array => ['+14155550100'], fn (mixed $stored): mixed => $stored],
    'link' => ['link', fn (): array => ['https://example.com'], fn (mixed $stored): mixed => $stored],
    'text area' => ['textarea', fn (): string => "First\nSecond", fn (mixed $stored): mixed => $stored],
    'checkbox' => ['checkbox', fn (): bool => true, fn (mixed $stored): mixed => $stored],
    'toggle' => ['toggle', fn (): bool => true, fn (mixed $stored): mixed => $stored],
    'date' => ['date', fn (): string => '2026-03-15', fn (mixed $stored): mixed => $stored instanceof CarbonInterface ? $stored->toDateString() : $stored],
    'date-time' => ['date-time', fn (): string => '2026-03-15 10:30:00', fn (mixed $stored): mixed => $stored instanceof CarbonInterface ? $stored->toDateTimeString() : $stored],
    'color' => ['color-picker', fn (): string => '#266df0', fn (mixed $stored): mixed => $stored],
    'tags' => ['tags-input', fn (): array => ['renewal'], fn (mixed $stored): mixed => $stored],
    'select' => ['select', fn (array $options): string => $options[1], fn (mixed $stored): mixed => $stored],
    'status' => ['status', fn (array $options): string => $options[1], fn (mixed $stored): mixed => $stored],
    'radio' => ['radio', fn (array $options): string => $options[1], fn (mixed $stored): mixed => $stored],
    'toggle buttons' => ['toggle-buttons', fn (array $options): string => $options[1], fn (mixed $stored): mixed => $stored],
    'multi-select' => ['multi-select', fn (array $options): array => [$options[0], $options[1]], fn (mixed $stored): mixed => $stored],
    'checkbox list' => ['checkbox-list', fn (array $options): array => [$options[1]], fn (mixed $stored): mixed => $stored],
]);

it('sets and clears every custom attribute type in place', function (string $type, Closure $value, Closure $read): void {
    $attribute = dealCode($this, 'qa_field', $type);
    $options = collect(['Alpha', 'Beta'])->map(fn (string $name, int $index): string => (string) $attribute->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => $name, 'sort_order' => $index])->getKey())->all();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    $state = $value($options);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.qa_field', 'infolist.custom_attributes.qa_field')
        ->set('inlineEditData.custom_attributes.qa_field', $state);

    if ($page->get('editingField') !== null) {
        $page->call('saveInlineEdit');
    }

    expect($read(customValue($opportunity, $attribute)))->toBe($read($state));

    $page->call('startInlineEdit', 'custom_attributes.qa_field', 'infolist.custom_attributes.qa_field')
        ->set('inlineEditData.custom_attributes.qa_field', is_array($state) ? [] : (is_bool($state) ? false : ''));

    if ($page->get('editingField') !== null) {
        $page->call('saveInlineEdit');
    }

    expect(customValue($opportunity, $attribute))->toBeIn([null, [], false]);
})->with('in-place field types');

it('draws toggle buttons at the small size in place', function (): void {
    $attribute = dealCode($this, 'tier', 'toggle-buttons');
    $attribute->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Gold', 'sort_order' => 0]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.tier', 'infolist.custom_attributes.tier');

    expect(inlinePartials($page, 'infolist.custom_attributes.tier')['infolist.custom_attributes.tier'])
        ->toMatch('/class="fi-btn fi-size-sm[^"]*"\s*>\s*Gold/');
});

it('saves nothing when a number closes with the value it already holds', function (): void {
    dealCode($this, 'seat_count', 'number');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['seat_count' => 42]]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.seat_count', 'infolist.custom_attributes.seat_count')
        ->set('inlineEditData.custom_attributes.seat_count', '42')
        ->call('saveInlineEdit')
        ->assertSet('editingField', null)
        ->assertNotDispatched('inline-edit-saved');
});

it('adds a phone number to an empty phone list in place', function (): void {
    $phones = dealCode($this, 'contact_phones', 'phone', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.contact_phones', 'infolist.custom_attributes.contact_phones')
        ->assertSet('inlineEditData.custom_attributes.contact_phones', [['country' => 'US', 'number' => '']])
        ->set('inlineEditData.custom_attributes.contact_phones', [['country' => 'US', 'number' => ''], ['country' => 'US', 'number' => '305-555-0132']])
        ->call('saveInlineEdit')
        ->assertDispatched('inline-edit-saved');

    expect(customValue($opportunity, $phones))->toBe(['+13055550132']);
});

it('stores null when a select is cleared in place', function (): void {
    $stage = dealCode($this, 'stage_pick', 'select');
    $first = $stage->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Alpha', 'sort_order' => 1]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['stage_pick' => $first->getKey()]]);

    expect(customValue($opportunity, $stage))->not->toBeNull();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.stage_pick', 'infolist.custom_attributes.stage_pick')
        ->assertSet('editingField', 'custom_attributes.stage_pick')
        ->set('inlineEditData.custom_attributes.stage_pick', '')
        ->call('saveInlineEdit')
        ->assertSet('editingField', null);

    expect(customValue($opportunity, $stage))->toBeNull();
});

it('stores null when a date is cleared in place', function (): void {
    $closes = dealCode($this, 'closes_on', 'date');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['closes_on' => '2026-03-04']]);

    expect(customValue($opportunity, $closes))->not->toBeNull();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.closes_on', 'infolist.custom_attributes.closes_on')
        ->assertSet('editingField', 'custom_attributes.closes_on')
        ->assertSet('inlineEditData.custom_attributes.closes_on', '2026-03-04 00:00:00')
        ->set('inlineEditData.custom_attributes.closes_on', '')
        ->call('saveInlineEdit');

    expect(customValue($opportunity, $closes))->toBeNull();
});

it('edits a field that does not fit the row in a popover', function (): void {
    $notes = dealCode($this, 'notes', 'textarea');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.notes', 'infolist.custom_attributes.notes')
        ->assertSet('editingField', 'custom_attributes.notes')
        ->assertActionNotMounted(editField('custom_attributes.notes'));

    expect(inlinePartials($page, 'infolist.custom_attributes.notes')['infolist.custom_attributes.notes'])->toContain('fi-inline-popover');

    $page->set('inlineEditData.custom_attributes.notes', "First line\nSecond line")
        ->call('saveInlineEdit')
        ->assertSet('editingField', null)
        ->assertDispatched('inline-edit-saved');

    expect(customValue($opportunity, $notes))->toBe("First line\nSecond line");
});

it('shows a yes or no attribute as its value and edits it with a toggle', function (): void {
    $hot = dealCode($this, 'is_hot', 'toggle');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['is_hot' => true]]);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertDontSeeHtml('role="switch"')
        ->call('startInlineEdit', 'custom_attributes.is_hot', 'infolist.custom_attributes.is_hot');

    expect(inlinePartials($page, 'infolist.custom_attributes.is_hot')['infolist.custom_attributes.is_hot'])->toContain('fi-toggle');

    $page->set('inlineEditData.custom_attributes.is_hot', false)
        ->assertSet('editingField', null);

    expect(customValue($opportunity, $hot))->toBeFalse();
});

it('saves a related record picked in place', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['contact_id' => null]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'contact.name', 'infolist.contact.name')
        ->assertSet('editingField', 'contact.name')
        ->set('inlineEditData.contact_id', $person->getKey())
        ->assertSet('editingField', null)
        ->assertDispatched('inline-edit-saved');

    expect($opportunity->fresh()->contact_id)->toBe($person->getKey());
});

it('saves nothing when a popover closes unchanged', function (): void {
    dealCode($this, 'notes', 'textarea');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['notes' => 'Keep me']]);
    $this->travel(1)->minute();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.notes', 'infolist.custom_attributes.notes')
        ->call('saveInlineEdit')
        ->assertSet('editingField', null)
        ->assertNotDispatched('inline-edit-saved');

    expect($opportunity->fresh()->updated_at->toIso8601String())->toBe($opportunity->updated_at->toIso8601String());
});

it('saves nothing when the related record already loaded is picked again', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['contact_id' => $person->getKey()]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'contact.name', 'infolist.contact.name')
        ->set('inlineEditData.contact_id', $person->getKey())
        ->assertSet('editingField', null)
        ->assertNotDispatched('inline-edit-saved');
});

it('stores null when a related record is cleared in place', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['contact_id' => $person->getKey()]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'contact.name', 'infolist.contact.name')
        ->set('inlineEditData.contact_id', '')
        ->assertDispatched('inline-edit-saved');

    expect($opportunity->fresh()->contact_id)->toBeNull();
});

it('opens the modal for the rich editor', function (): void {
    dealCode($this, 'brief', 'rich-editor');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.brief', 'infolist.custom_attributes.brief')
        ->assertSet('editingField', null)
        ->assertActionMounted(editField('custom_attributes.brief'));
});

it('keeps the editor open with the input on a validation error', function (): void {
    $size = dealCode($this, 'seat_count', 'number');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.seat_count', 'infolist.custom_attributes.seat_count')
        ->assertSet('editingField', 'custom_attributes.seat_count')
        ->set('inlineEditData.custom_attributes.seat_count', 'many')
        ->call('saveInlineEdit')
        ->assertHasErrors()
        ->assertDispatched('inline-edit-invalid')
        ->assertSet('editingField', 'custom_attributes.seat_count')
        ->assertSet('inlineEditData.custom_attributes.seat_count', 'many');

    expect(customValue($opportunity, $size))->toBeNull();
});

it('refuses a stale in-place save', function (): void {
    $code = dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->set('inlineEditData.custom_attributes.deal_code', 'MINE');

    $opportunity->fresh()->saveCustomAttributeValue($code, 'THEIRS');

    $page->call('saveInlineEdit')
        ->assertNotified(__('filament/record-page.inline_edit.stale'))
        ->assertDispatched('inline-edit-refused', row: 'infolist.custom_attributes.deal_code')
        ->assertSet('editingField', null);

    expect(customValue($opportunity, $code))->toBe('THEIRS');
});

it('cancels without saving', function (): void {
    $code = dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->set('inlineEditData.custom_attributes.deal_code', 'MINE')
        ->call('cancelInlineEdit')
        ->assertSet('editingField', null);

    expect(customValue($opportunity, $code))->toBe('OLD-001');
});

it('saves a stage picked on the stage bar', function (): void {
    $stage = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', 'stage')->firstOrFail();
    [$first, $second] = $stage->options()->orderBy('sort_order')->get()->all();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['stage' => $first->getKey()]]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('saveFieldValue', 'custom_attributes.stage', $second->getKey(), seen($opportunity, $stage));

    expect(customValue($opportunity, $stage))->toBe($second->getKey());
});

it('refuses an unknown key in place', function (string $key): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->call('startInlineEdit', $key, 'infolist.'.$key)
        ->assertSet('editingField', null)
        ->assertSet('inlineEditData', [])
        ->assertActionNotMounted('editField');
})->with(['workspace_id', 'workspace.name']);

function stageOptions(object $test): array
{
    $stage = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', 'stage')->firstOrFail();
    $options = $stage->options()->orderBy('sort_order')->get()->all();
    $opportunity = Opportunity::factory()->recycle([$test->user, $test->workspace])->create(['custom_attributes' => ['stage' => $options[0]->getKey()]]);

    return [$stage, $options, $opportunity];
}

it('prompts to add an empty editable value and shows a dash to a viewer', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['account_owner_id' => null]);
    $prompt = __('filament/record-page.inline_edit.add', ['field' => __('filament/resources/company.pages.view.infolist.fields.account_owner.label')]);

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->assertSee($prompt);

    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->assertDontSee($prompt)
        ->assertSee(__('filament/record-page.empty'));
});

it('refuses every in-place entry point for a viewer', function (): void {
    dealCode($this);
    [$stage, $options, $opportunity] = stageOptions($this);
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertDontSeeHtml('fi-record-stage-button')
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->assertSet('editingField', null)
        ->call('saveFieldValue', 'custom_attributes.stage', $options[1]->getKey(), seen($opportunity, $stage))
        ->assertForbidden();

    expect(customValue($opportunity, $stage))->toBe($options[0]->getKey());
});

it('refuses every in-place entry point on a deleted record until it is restored', function (string $restoreFrom): void {
    dealCode($this);
    [$stage, $options, $opportunity] = stageOptions($this);
    $opportunity->delete();

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->assertSet('editingField', null)
        ->mountAction(editField('custom_attributes.deal_code'))
        ->assertActionNotMounted('editField')
        ->call('saveFieldValue', 'custom_attributes.stage', $options[1]->getKey(), seen($opportunity, $stage))
        ->assertNotified(__('filament/record-page.inline_edit.deleted'));

    expect(customValue($opportunity, $stage))->toBe($options[0]->getKey());

    $page->callAction(TestAction::make('restore')->schemaComponent($restoreFrom, schema: 'infolist'))
        ->assertSeeHtml('data-editable-field')
        ->assertDontSeeHtml('fi-record-locked')
        ->assertActionVisible(editAllAction());
})->with(['the phone notice' => 'deletedActions', 'the actions menu' => 'recordActions']);

it('offers restore in the actions menu only on a deleted record and only to a member who may delete', function (): void {
    [, , $opportunity] = stageOptions($this);
    $restore = TestAction::make('restore')->schemaComponent('recordActions', schema: 'infolist');

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->assertActionHidden($restore);

    $opportunity->delete();
    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->assertActionVisible($restore);

    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);
    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->assertActionHidden($restore);
});

it('closes an open editor and says why when a colleague deletes the record', function (): void {
    $code = dealCode($this);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->set('inlineEditData.custom_attributes.deal_code', 'MINE');

    $opportunity->fresh()->delete();

    $page->call('saveInlineEdit')
        ->assertOk()
        ->assertNotified(__('filament/record-page.inline_edit.deleted'))
        ->assertNotDispatched('inline-edit-saved')
        ->assertSet('editingField', null)
        ->assertSeeHtml('fi-record-locked');

    expect(customValue($opportunity, $code))->toBe('OLD-001');
});

it('refuses a save when no field is open', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('saveInlineEdit')
        ->assertForbidden();
});

it('never opens a read-only or inactive custom attribute in place', function (): void {
    dealCode($this, 'synced_code', 'text', ['read_only' => true]);
    dealCode($this, 'old_code')->update(['active' => false]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.synced_code', 'infolist.custom_attributes.synced_code')
        ->assertSet('editingField', null)
        ->call('startInlineEdit', 'custom_attributes.old_code', 'infolist.custom_attributes.old_code')
        ->assertSet('editingField', null)
        ->assertActionNotMounted(editField('custom_attributes.old_code'))
        ->call('saveFieldValue', 'custom_attributes.synced_code', 'x', 'unused')
        ->assertForbidden();
});

it('refuses a company from another workspace saved in place or from the stage bar path', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();
    $original = $person->company_id;
    $foreign = Company::factory()->create();

    $page = livewire(ViewPeople::class, ['record' => $person->getKey()])
        ->call('startInlineEdit', 'company.name', 'infolist.company.name')
        ->set('inlineEditData.company_id', $foreign->getKey())
        ->assertSet('editingField', 'company.name')
        ->assertHasErrors(['inlineEditData.company_id']);

    expect($person->fresh()->company_id)->toBe($original);

    $page->call('saveFieldValue', 'company.name', $foreign->getKey(), seen($person, 'company_id'))
        ->assertNotified();

    expect($person->fresh()->company_id)->toBe($original);
});

it('writes nothing when the stage bar names an unknown key', function (): void {
    [$stage, $options, $opportunity] = stageOptions($this);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('saveFieldValue', 'workspace_id', 'x', 'unused')
        ->assertForbidden();

    expect(customValue($opportunity, $stage))->toBe($options[0]->getKey());
});

it('refuses the stage bar save on the embedded page', function (): void {
    [$stage, $options, $opportunity] = stageOptions($this);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey(), 'isEmbedded' => true])
        ->call('saveFieldValue', 'custom_attributes.stage', $options[1]->getKey(), seen($opportunity, $stage))
        ->assertForbidden();

    expect(customValue($opportunity, $stage))->toBe($options[0]->getKey());
});

it('refuses a stage bar save from a page that shows an older stage and draws the new one', function (): void {
    $this->freezeSecond();
    [$stage, $options, $opportunity] = stageOptions($this);
    $seen = seen($opportunity, $stage);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->assertSeeHtml($seen);
    resolve(UpdateOpportunity::class)->execute($this->user, $opportunity->fresh(), ['custom_attributes' => ['stage' => $options[2]->getKey()]]);

    $page->call('saveFieldValue', 'custom_attributes.stage', $options[1]->getKey(), $seen)
        ->assertNotified(__('filament/record-page.inline_edit.stale'))
        ->assertSeeHtml(seen($opportunity, $stage))
        ->assertDontSeeHtml($seen);

    expect(customValue($opportunity, $stage))->toBe($options[2]->getKey());
});

it('saves a stage from a page loaded before another field changed', function (): void {
    [$stage, $options, $opportunity] = stageOptions($this);
    $date = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', 'close_date')->firstOrFail();
    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()]);
    $seen = seen($opportunity, $stage);

    $this->travel(1)->minute();
    resolve(UpdateOpportunity::class)->execute($this->user, $opportunity->fresh(), ['custom_attributes' => ['close_date' => '2027-02-01']]);

    $page->call('saveFieldValue', 'custom_attributes.stage', $options[1]->getKey(), $seen)
        ->assertDispatched('inline-edit-saved');

    expect(customValue($opportunity, $stage))->toBe($options[1]->getKey())
        ->and(customValue($opportunity, $date)->toDateString())->toBe('2027-02-01');
});

it('refuses a stage bar save that names no seen value', function (): void {
    [$stage, $options, $opportunity] = stageOptions($this);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('saveFieldValue', 'custom_attributes.stage', $options[1]->getKey(), 'forged')
        ->assertOk()
        ->assertNotified(__('filament/record-page.inline_edit.stale'));

    expect(customValue($opportunity, $stage))->toBe($options[0]->getKey());
});

it('rejects a stage that is not one of the options', function (): void {
    [$stage, $options, $opportunity] = stageOptions($this);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('saveFieldValue', 'custom_attributes.stage', 'not-an-option', seen($opportunity, $stage))
        ->assertOk()
        ->assertNotified()
        ->assertSet('editingField', null);

    expect(customValue($opportunity, $stage))->toBe($options[0]->getKey());
});

it('leaves an open inline edit alone when the stage bar save fails', function (): void {
    $code = dealCode($this);
    [$stage, $options, $opportunity] = stageOptions($this);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->call('saveFieldValue', 'custom_attributes.stage', 'not-an-option', seen($opportunity, $stage))
        ->assertSet('editingField', 'custom_attributes.deal_code');

    expect(customValue($opportunity, $stage))->toBe($options[0]->getKey());
});

it('closes an open inline edit after its own stage bar save', function (): void {
    dealCode($this);
    [$stage, $options, $opportunity] = stageOptions($this);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code', 'infolist.custom_attributes.deal_code')
        ->call('saveFieldValue', 'custom_attributes.stage', $options[1]->getKey(), seen($opportunity, $stage))
        ->assertSet('editingField', null)
        ->assertSet('editingRow', null);

    expect(customValue($opportunity, $stage))->toBe($options[1]->getKey());
});

it('writes nothing when the current stage is clicked again', function (): void {
    [$stage, $options, $opportunity] = stageOptions($this);
    $this->travel(5)->minutes();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('saveFieldValue', 'custom_attributes.stage', $options[0]->getKey(), seen($opportunity, $stage))
        ->assertNotDispatched('inline-edit-saved');

    expect($opportunity->fresh()->updated_at->toIso8601String())->toBe($opportunity->updated_at->toIso8601String());
});

it('edits a date-time in a popover and a date in place', function (): void {
    dealCode($this, 'meets_at', 'date-time');
    dealCode($this, 'closes_on', 'date');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.meets_at', 'infolist.custom_attributes.meets_at')
        ->assertSet('editingField', 'custom_attributes.meets_at');

    expect(inlinePartials($page, 'infolist.custom_attributes.meets_at')['infolist.custom_attributes.meets_at'])->toContain('fi-inline-popover');

    $page->call('startInlineEdit', 'custom_attributes.closes_on', 'infolist.custom_attributes.closes_on')
        ->assertSet('editingField', 'custom_attributes.closes_on');

    expect(inlinePartials($page, 'infolist.custom_attributes.meets_at', 'infolist.custom_attributes.closes_on')['infolist.custom_attributes.closes_on'])->not->toContain('fi-inline-popover"');
});

it('opens the rich editor modal wide', function (): void {
    dealCode($this, 'brief', 'rich-editor');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.brief'))
        ->assertActionMounted(editField('custom_attributes.brief'));

    expect($page->instance()->getMountedAction()->getModalWidth())->toBe(Width::FiveExtraLarge);
});

dataset('update actions', [
    'company' => [Company::class, 'company', UpdateCompany::class],
    'person' => [People::class, 'people', UpdatePeople::class],
    'opportunity' => [Opportunity::class, 'opportunity', UpdateOpportunity::class],
]);

it('keeps another field saved after the record was loaded', function (string $model, string $entity, string $action): void {
    [$code, $region] = array_map(fn (string $name): CustomAttribute => CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => $entity, 'type' => 'text', 'code' => $name, 'settings' => []]), ['deal_code', 'region']);
    $record = $model::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001', 'region' => 'EMEA']]);
    $loaded = $record->fresh('customAttributeValues.customAttribute');

    resolve($action)->execute($this->user, $record->fresh(), ['custom_attributes' => ['region' => 'APAC']]);
    resolve($action)->execute($this->user, $loaded, ['custom_attributes' => ['deal_code' => 'NEW-002']]);

    $saved = $record->fresh('customAttributeValues.customAttribute');
    expect($saved->getCustomAttributeValue($code))->toBe('NEW-002')
        ->and($saved->getCustomAttributeValue($region))->toBe('APAC');
})->with('update actions');

it('refuses a built-in field changed after it was seen, and only that field', function (string $model, string $column, string $action): void {
    $related = $column === 'company_id' ? Company::factory()->count(2)->recycle([$this->user, $this->workspace])->create() : User::factory()->count(2)->create()
        ->each(fn (User $member) => $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]));
    $record = $model::factory()->recycle([$this->user, $this->workspace])->create([$column => null]);
    $loaded = $record->fresh();
    $seen = SeenValue::of($loaded, $column);

    $this->travel(1)->minute();
    resolve($action)->execute($this->user, $record->fresh(), ['name' => 'Theirs']);
    resolve($action)->execute($this->user, $record->fresh(), [$column => $related[0]->getKey()], $seen);

    expect(fn () => resolve($action)->execute($this->user, $loaded, [$column => $related[1]->getKey()], $seen))->toThrow(StaleRecordException::class)
        ->and($record->fresh())->name->toBe('Theirs')->{$column}->toBe($related[0]->getKey());
})->with([
    'company' => [Company::class, 'account_owner_id', UpdateCompany::class],
    'person' => [People::class, 'company_id', UpdatePeople::class],
    'opportunity' => [Opportunity::class, 'company_id', UpdateOpportunity::class],
]);

function saveInPlace(Testable $page, string $code, mixed $state): Testable
{
    $page->set("inlineEditData.custom_attributes.{$code}", $state);

    return $page->get('editingField') === null ? $page : $page->call('saveInlineEdit');
}

it('saves any type in place after an edit all changed another field, and refuses it once its own value changed', function (string $type, Closure $value, Closure $read): void {
    $attribute = dealCode($this, 'qa_field', $type);
    $options = collect(['Alpha', 'Beta'])->map(fn (string $name, int $index): string => (string) $attribute->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => $name, 'sort_order' => $index])->getKey())->all();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Before']);
    $state = $value($options);
    $open = fn (): Testable => livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->call('startInlineEdit', 'custom_attributes.qa_field', 'infolist.custom_attributes.qa_field');

    [$page, $late] = [$open(), $open()];
    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->callAction(editAllAction(), data: ['name' => 'After'])
        ->assertHasNoActionErrors();

    saveInPlace($page, 'qa_field', $state)->assertDispatched('inline-edit-saved');

    expect($opportunity->fresh()->name)->toBe('After')
        ->and($read(customValue($opportunity, $attribute)))->toBe($read($state));

    $other = match (true) {
        is_bool($state) => null,
        $type === 'email' => ['other@example.com'],
        $type === 'phone' => ['+14155550199'],
        $type === 'link' => ['https://other.example'],
        $type === 'tags-input' => ['other'],
        in_array($type, ['multi-select', 'checkbox-list'], true) => [$options[0]],
        $options !== [] && $state === $options[1] => $options[0],
        in_array($type, ['number', 'currency'], true) => '7',
        in_array($type, ['date', 'date-time'], true) => '2027-01-02 08:00:00',
        $type === 'color-picker' => '#000000',
        default => 'Other',
    };

    if ($other !== null) {
        saveInPlace($late, 'qa_field', $other)->assertNotified(__('filament/record-page.inline_edit.stale'));
    }

    expect($read(customValue($opportunity, $attribute)))->toBe($read($state));
})->with('in-place field types');

it('refuses a record link only when its own links changed', function (): void {
    $field = RecordFieldFixture::record($this->workspace, 'opportunity', 'people', 'stakeholders', RelationshipCardinality::ManyToMany);
    dealCode($this);
    [$ann, $ben, $cal] = People::factory()->count(3)->recycle([$this->user, $this->workspace])->create()->map(fn (People $person): string => $person->getKey())->all();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['stakeholders' => [$ann]]]);
    $change = fn (array $values) => resolve(UpdateOpportunity::class)->execute($this->user, $opportunity->fresh(), ['custom_attributes' => $values]);
    $open = fn (): Testable => livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->call('startInlineEdit', 'custom_attributes.stakeholders', 'infolist.custom_attributes.stakeholders');

    [$page, $late] = [$open(), $open()];
    $change(['deal_code' => 'THEIRS']);
    saveInPlace($page, 'stakeholders', [$ann, $ben])->assertDispatched('inline-edit-saved');
    saveInPlace($late, 'stakeholders', [$ann, $cal])->assertNotified(__('filament/record-page.inline_edit.stale'));

    expect($opportunity->fresh()->getCustomAttributeValue($field))->toBe([$ann, $ben]);
});

it('saves a rich text modal after another field changed and refuses it once the text changed', function (): void {
    $brief = dealCode($this, 'brief', 'rich-editor');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Before']);
    $open = fn (string $text): Testable => livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.brief'))
        ->fillForm(['custom_attributes' => ['brief' => "<p>{$text}</p>"]]);

    [$page, $late] = [$open('First'), $open('Second')];
    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])->callAction(editAllAction(), data: ['name' => 'After']);

    $page->callMountedAction()->assertNotified(__('filament/record-page.inline_edit.saved'));
    $late->callMountedAction()->assertNotified(__('filament/record-page.inline_edit.stale'));

    expect(customValue($opportunity, $brief))->toBe('<p>First</p>')
        ->and($opportunity->fresh()->name)->toBe('After');
});

it('does not refuse a value that only its formatting changed', function (string $type, mixed $stored, mixed $rewritten): void {
    $attribute = dealCode($this, 'qa_field', $type);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['qa_field' => $stored]]);
    $row = $opportunity->customAttributeValues()->where('custom_attribute_id', $attribute->getKey())->sole();
    $write = fn (mixed $value) => DB::table('custom_attribute_values')->where('id', $row->getKey())->update([$attribute->getValueColumn() => is_array($value) ? json_encode($value) : $value]);

    $write($stored);
    $before = seen($opportunity, $attribute);
    $write($rewritten);

    expect(seen($opportunity, $attribute))->toBe($before);
})->with([
    'phone' => ['phone', ['+1 (415) 555-0100'], ['+14155550100']],
    'link' => ['link', ['HTTPS://Example.com/'], ['https://example.com']],
    'rich text' => ['rich-editor', '<p>Hi <b>there</b></p>', '<p>Hi <strong>there</strong></p>'],
    'currency' => ['currency', '1250.50', '1250.5'],
]);

it('tells a reordered list and a restyled text apart', function (string $type, mixed $first, mixed $second): void {
    $attribute = dealCode($this, 'qa_field', $type);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['qa_field' => $first]]);
    $before = seen($opportunity, $attribute);

    $opportunity->fresh()->saveCustomAttributeValue($attribute, $second);

    expect(seen($opportunity, $attribute))->not->toBe($before);
})->with([
    'the first email is the main one' => ['email', ['a@example.com', 'b@example.com'], ['b@example.com', 'a@example.com']],
    'bold text' => ['rich-editor', '<p>Hi there</p>', '<p>Hi <strong>there</strong></p>'],
]);

it('keeps an encrypted value readable and unrefused when another field is saved', function (): void {
    $secret = dealCode($this, 'secret', 'text', ['encrypted' => true]);
    dealCode($this, 'region');
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['secret' => 'hush', 'region' => 'EMEA']]);
    $before = seen($opportunity, $secret);

    resolve(UpdateOpportunity::class)->execute($this->user, $opportunity->fresh(), ['custom_attributes' => ['region' => 'APAC']]);

    expect(customValue($opportunity, $secret))->toBe('hush')
        ->and(seen($opportunity, $secret))->toBe($before);
});
