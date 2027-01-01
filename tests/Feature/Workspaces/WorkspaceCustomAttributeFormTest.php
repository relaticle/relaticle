<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Data\StageOptionSettings;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\OptionColor;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\Locales;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Attributes\Controllers\AttributeHolderController;
use App\Web\Attributes\Support\AttributeWriter;
use App\Web\Attributes\ViewModels\AttributeFormViewModel;
use App\Web\Attributes\ViewModels\AttributesViewModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Support\Entities;

mutates(AttributeController::class, AttributeFormViewModel::class, AttributeHolderController::class, AttributesViewModel::class, AttributeWriter::class, SetCustomAttributeOptions::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->page = "/app/{$this->workspace->slug}/workspace/custom-attributes";
    $this->url = "/app/{$this->workspace->slug}/frame/workspace/attributes";
    $this->create = fn (array $values, string $entity = 'company'): TestResponse => $this->post("{$this->url}/{$entity}", $values);
    $this->update = fn (CustomAttribute $field, array $values): TestResponse => $this->put("{$this->url}/{$field->id}", $values);
    $this->named = fn (string $name, string $entity = 'company'): ?CustomAttribute => CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('entity_type', $entity)->where('name', $name)->first();
    $this->field = fn (string $name, string $type = 'text', array $settings = [], string $entity = 'company'): CustomAttribute => CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => $entity,
        'type' => $type,
        'code' => Str::snake($name),
        'name' => $name,
        'settings' => new CustomAttributeSettingsData(...$settings),
    ]);
    $this->withOptions = fn (CustomAttribute $field, array $names): array => collect($names)->map(fn (string $name, int $index): CustomAttributeOption => CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'name' => $name,
        'sort_order' => $index + 1,
    ]))->all();
    $this->hold = fn (CustomAttribute $field, array $value): CustomAttributeValue => CustomAttributeValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'company',
        'entity_id' => Company::factory()->recycle([$this->user, $this->workspace])->create()->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'tenant_id' => $this->workspace->getKey(),
        ...$value,
    ]);
    $this->stage = fn (): CustomAttribute => CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::STAGE)->sole();
    $this->asSent = fn (CustomAttribute $field, ?Closure $change = null): array => $field->fresh()->options->sortBy('sort_order')->values()
        ->map(fn (CustomAttributeOption $option): array => ($change ?? fn (array $item): array => $item)(['id' => (string) $option->getKey(), 'was' => $option->name, 'name' => $option->name, 'settings' => ['color' => $option->settings->color, 'category' => $option->settings->category?->value]], $option))
        ->all();
});

it('refuses the domain type and still creates a text attribute', function (): void {
    ($this->create)(['name' => 'Second domains', 'type' => 'domain'])->assertSessionHasErrors('type');
    ($this->create)(['name' => 'Plain probe', 'type' => 'text'])->assertSessionHasNoErrors();

    expect(($this->named)('Second domains'))->toBeNull()
        ->and(($this->named)('Plain probe')->type)->toBe('text');
});

it('does not look each attribute up again to list them', function (): void {
    DB::enableQueryLog();
    $this->get("{$this->page}?currentEntityType=company")->assertOk();

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, '"custom_attributes"."id" = ?')))->toBeEmpty();
});

it('refuses a retired setting and keeps the stored one when the others change', function (string $setting): void {
    $field = ($this->field)('Edit probe', settings: [$setting => true]);

    ($this->update)($field, ['settings' => ['unique_per_entity_type' => true, $setting => false]])->assertSessionHasErrors();
    expect($field->fresh()->settings)->unique_per_entity_type->toBeFalse()->{$setting}->toBeTrue();

    ($this->update)($field, ['settings' => ['unique_per_entity_type' => true]])->assertSessionHasNoErrors();
    expect($field->fresh()->settings)->unique_per_entity_type->toBeTrue()->{$setting}->toBeTrue();
})->with(['searchable', 'visible_in_list', 'visible_in_view', 'list_toggleable_hidden', 'encrypted']);

it('never encrypts a new attribute', function (): void {
    ($this->create)(['name' => 'Tax number', 'type' => 'text', 'settings' => ['encrypted' => true]])->assertSessionHasErrors();

    expect(($this->named)('Tax number'))->toBeNull();
});

it('keeps an encrypted attribute encrypted when it is renamed', function (): void {
    $field = ($this->field)('VAT probe', settings: ['encrypted' => true]);

    ($this->update)($field, ['name' => 'VAT number'])->assertSessionHasNoErrors();

    expect($field->fresh())->name->toBe('VAT number')->settings->encrypted->toBeTrue();
});

it('links a record attribute to many records, then to one', function (): void {
    ($this->create)(['name' => 'Advisors', 'type' => 'record', 'relationship' => ['target_entity_type' => 'company', 'allow_multiple' => true]], 'people')->assertSessionHasNoErrors();
    $field = ($this->named)('Advisors', 'people');

    expect($field->targetEntityType())->toBe('company')->and($field->allowsMultipleRecords())->toBeTrue();

    ($this->update)($field, ['relationship' => ['allow_multiple' => false, 'keep_first' => true]])->assertSessionHasNoErrors();

    expect($field->fresh()->allowsMultipleRecords())->toBeFalse();
});

it('pairs a relationship attribute with one on the linked record', function (): void {
    ($this->create)([
        'name' => 'Referred by',
        'type' => 'relationship',
        'relationship' => ['target_entity_type' => 'company', 'cardinality' => RelationshipCardinality::ManyToOne->value, 'paired_field_name' => 'Referrals'],
    ], 'people')->assertSessionHasNoErrors();

    $near = ($this->named)('Referred by', 'people');
    $far = ($this->named)('Referrals');

    expect($near->targetEntityType())->toBe('company')
        ->and($near->allowsMultipleRecords())->toBeFalse()
        ->and($far->targetEntityType())->toBe('people')
        ->and($far->allowsMultipleRecords())->toBeTrue();
});

it('keeps a stage celebration while it saves colors and names', function (bool $colorsOn): void {
    $field = ($this->stage)();
    $field->update(['settings' => [...$field->settings->toArray(), 'enable_option_colors' => $colorsOn]]);
    $option = $field->options->first();
    $option->update(['settings' => new StageOptionSettings(color: '#ef4444', celebrate: true)]);
    $stored = fn (): StageOptionSettings => $option->fresh()->settings;

    ($this->update)($field, ['options' => ($this->asSent)($field)])->assertSessionHasNoErrors();

    expect($stored()->celebrate)->toBeTrue()
        ->and($stored()->color)->toBe('#ef4444')
        ->and($field->options->firstWhere('name', 'Closed Won')->fresh()->settings->category)->toBe(OptionCategory::Completed);

    if ($colorsOn) {
        ($this->update)($field, ['options' => ($this->asSent)($field, fn (array $item, CustomAttributeOption $each): array => $each->is($option) ? [...$item, 'settings' => [...$item['settings'], 'color' => OptionColor::Green->value]] : $item)])->assertSessionHasNoErrors();

        expect($stored()->color)->toBe(OptionColor::Green->value)->and($stored()->celebrate)->toBeTrue();
    }
})->with(['option colors off' => [false], 'option colors on' => [true]]);

it('saves a stage attribute that has no completed option yet', function (): void {
    $field = ($this->stage)();
    $field->options->each(fn (CustomAttributeOption $option): bool => $option->update(['settings' => new StageOptionSettings(color: $option->settings->color)]));
    $renamed = $field->options->first();

    ($this->update)($field, ['options' => ($this->asSent)($field, fn (array $item, CustomAttributeOption $each): array => $each->is($renamed) ? [...$item, 'name' => 'First touch'] : $item)])->assertSessionHasNoErrors();

    expect($renamed->fresh()->name)->toBe('First touch')
        ->and($field->fresh()->optionsInCategory(OptionCategory::Completed))->toBeEmpty();
});

it('refuses to drop the last completed stage', function (): void {
    $field = ($this->stage)();
    $completed = $field->optionsInCategory(OptionCategory::Completed)->pluck('id')->map(strval(...))->all();

    ($this->update)($field, ['options' => ($this->asSent)($field, fn (array $item): array => $item['settings']['category'] === OptionCategory::Completed->value ? [...$item, 'settings' => [...$item['settings'], 'category' => OptionCategory::Started->value]] : $item)])
        ->assertSessionHasErrors();

    expect($field->fresh()->optionsInCategory(OptionCategory::Completed)->pluck('id')->map(strval(...))->all())->toBe($completed);
});

it('gives a stage the category of the section it is moved to', function (): void {
    $field = ($this->stage)();
    $negotiation = $field->options->firstWhere('name', 'Negotiation/Review');
    $moved = fn (array $item, CustomAttributeOption $each): array => $each->is($negotiation) ? [...$item, 'settings' => [...$item['settings'], 'category' => OptionCategory::Cancelled->value]] : $item;
    $items = collect(($this->asSent)($field, $moved));
    $items = $items->reject(fn (array $item): bool => $item['id'] === (string) $negotiation->getKey())->push($items->firstWhere('id', (string) $negotiation->getKey()))->values()->all();

    ($this->update)($field, ['options' => $items])->assertSessionHasNoErrors();

    expect($negotiation->fresh()->settings->category)->toBe(OptionCategory::Cancelled)
        ->and($negotiation->fresh()->name)->toBe('Negotiation/Review')
        ->and($field->fresh()->options->sortBy('sort_order')->last()->is($negotiation))->toBeTrue()
        ->and($field->fresh()->optionsInCategory(OptionCategory::Started))->toHaveCount(6);
});

it('starts a new status with one option in each open and completed section', function (): void {
    $sections = collect($this->getJson("{$this->url}/task/new")->assertOk()->json('sections'))->pluck('first', 'value');

    expect($sections->filter()->keys()->all())->toBe([OptionCategory::Unstarted->value, OptionCategory::Started->value, OptionCategory::Completed->value]);

    ($this->create)(['name' => 'Review state', 'type' => 'status', 'options' => $sections->filter()->map(fn (string $name, string $category): array => ['name' => $name, 'settings' => ['category' => $category]])->values()->all()], 'task')->assertSessionHasNoErrors();

    expect(($this->named)('Review state', 'task')->options->sortBy('sort_order')->map(fn (CustomAttributeOption $option): ?OptionCategory => $option->settings->category)->values()->all())
        ->toBe([OptionCategory::Unstarted, OptionCategory::Started, OptionCategory::Completed]);
});

it('counts only the records that hold a value before an attribute goes', function (): void {
    $field = ($this->field)('Retired probe');

    $this->getJson("{$this->url}/{$field->id}/holders")->assertJsonPath('warning', trans_choice('custom-attributes::custom-attributes.field.actions.delete_modal_description', 0));

    ($this->hold)($field, ['text_value' => 'kept']);
    ($this->hold)($field, ['text_value' => 'also kept']);
    ($this->hold)($field, ['text_value' => null]);
    ($this->hold)($field, ['text_value' => '']);
    $field->deactivate();

    $this->getJson("{$this->url}/{$field->id}/holders")->assertJsonPath('warning', trans_choice('custom-attributes::custom-attributes.field.actions.delete_modal_description', 2, ['count' => 2]));
    $this->delete("{$this->url}/{$field->id}")->assertSessionHasNoErrors();

    expect(CustomAttribute::query()->withDeactivated()->whereKey($field->getKey())->exists())->toBeFalse();
});

it('keeps an attribute on its record type', function (): void {
    $field = ($this->field)('Stays put');

    ($this->update)($field, ['entity_type' => 'people', 'name' => 'Renamed'])->assertSessionHasNoErrors();

    expect($field->fresh())->name->toBe('Renamed')->entity_type->toBe('company');
});

it('opens the form of an attribute of a retired type', function (): void {
    $field = ($this->field)('Old upload', 'file-upload');

    $this->getJson("{$this->url}/{$field->id}/edit")->assertOk()->assertJsonPath('saved.name', 'Old upload')->assertJsonPath('types.0.value', 'file-upload');
});

it('offers option colors for every type with colored options', function (string $type): void {
    expect(collect($this->getJson("{$this->url}/company/new")->json('types'))->firstWhere('value', $type)['hasColors'])->toBeTrue();
})->with(['select', 'multi-select', 'tags-input']);

it('saves an option color from the palette and refuses one outside it', function (): void {
    ($this->create)(['name' => 'Segments', 'type' => 'multi-select', 'settings' => ['enable_option_colors' => true], 'options' => [['name' => 'Enterprise', 'settings' => ['color' => OptionColor::Green->value]]]])->assertSessionHasNoErrors();

    expect(($this->named)('Segments')->settings->enable_option_colors)->toBeTrue()
        ->and(($this->named)('Segments')->options->sole()->settings->color)->toBe(OptionColor::Green->value);

    ($this->create)(['name' => 'Brand tier', 'type' => 'select', 'settings' => ['enable_option_colors' => true], 'options' => [['name' => 'Gold', 'settings' => ['color' => '#123456']]]])->assertSessionHasErrors();

    expect(($this->named)('Brand tier'))->toBeNull();
});

it('keeps record values on a renamed option and clears them from a removed one', function (): void {
    $field = ($this->field)('Tier', 'select');
    [$gold, $silver] = ($this->withOptions)($field, ['Gold', 'Silver']);
    $goldValue = ($this->hold)($field, ['string_value' => (string) $gold->getKey()]);
    $silverValue = ($this->hold)($field, ['string_value' => (string) $silver->getKey()]);

    ($this->update)($field, ['options' => [['id' => (string) $gold->getKey(), 'was' => 'Gold', 'name' => 'Platinum']]])->assertSessionHasNoErrors();

    expect($field->fresh()->options->pluck('name')->all())->toBe(['Platinum'])
        ->and($goldValue->fresh()->string_value)->toBe((string) $gold->getKey())
        ->and($silverValue->fresh()->string_value)->toBeNull();
});

it('saves no rename when its option change is refused', function (): void {
    $field = ($this->field)('Secret tier', 'select', ['encrypted' => true]);
    [$gold] = ($this->withOptions)($field, ['Gold', 'Silver']);

    ($this->update)($field, ['name' => 'Vault tier', 'options' => [['id' => (string) $gold->getKey(), 'was' => 'Gold', 'name' => 'Gold']]])->assertSessionHasErrors('options');

    expect($field->fresh()->name)->toBe('Secret tier')
        ->and($field->fresh()->options)->toHaveCount(2);
});

it('stops at the attribute limit for a record type', function (): void {
    config(['chat.max_custom_attributes_per_entity' => CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'company')->count()]);

    ($this->create)(['name' => 'One too many', 'type' => 'text'])->assertSessionHasErrors('name');

    expect(($this->named)('One too many'))->toBeNull();
});

it('refuses a record type it does not manage', function (): void {
    $this->postJson("{$this->url}/not_an_entity", ['name' => 'Lost', 'type' => 'text'])->assertNotFound();
    $this->getJson("{$this->url}/not_an_entity/new")->assertNotFound();

    expect(CustomAttribute::query()->where('name', 'Lost')->exists())->toBeFalse();
});

it('refuses a duplicate name on its own record type whatever record type the client sends', function (): void {
    ($this->field)('Region');
    $other = ($this->field)('Territory');
    ($this->field)('Alias', entity: 'people');
    $person = ($this->field)('Nickname', entity: 'people');

    ($this->create)(['name' => 'Region', 'type' => 'text', 'entity_type' => 'people'])->assertSessionHasErrors('name');
    ($this->update)($other, ['entity_type' => 'people', 'name' => 'Region'])->assertSessionHasErrors('name');
    ($this->update)($person, ['name' => 'Alias'])->assertSessionHasErrors('name');

    expect(CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('name', 'Region')->count())->toBe(1)
        ->and($other->fresh()->name)->toBe('Territory')
        ->and($person->fresh()->name)->toBe('Nickname');
});

it('refuses an option name longer than the column holds', function (): void {
    ($this->create)(['name' => 'Tier', 'type' => 'select', 'options' => [['name' => str_repeat('a', 300)]]])->assertSessionHasErrors('options.0.name');

    expect(($this->named)('Tier'))->toBeNull();
});

it('saves no attribute when one of its options fails to save', function (): void {
    CustomAttributeOption::creating(fn (): never => throw new RuntimeException('option write failed'));

    $this->withoutExceptionHandling();

    expect(fn (): TestResponse => ($this->create)(['name' => 'Tier', 'type' => 'select', 'options' => [['name' => 'Gold']]]))
        ->toThrow(RuntimeException::class, 'option write failed')
        ->and(($this->named)('Tier'))->toBeNull();
});

it('names each type in the language of the member', function (): void {
    $this->user->forceFill(['locale' => 'de'])->save();

    expect(array_column($this->getJson("{$this->url}/company/new")->json('types'), 'label', 'value')['date'])->toBe('Datum');
});

it('names each record type the way the sidebar does, in the language of the member', function (?string $locale, array $names): void {
    if ($locale !== null) {
        $this->user->forceFill(['locale' => $locale])->save();
    }

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('recordTypes', fn (Collection $types): bool => $types->pluck('label', 'value')->all() === $names));
})->with([
    'english' => [null, ['opportunity' => 'Opportunities', 'people' => 'People', 'company' => 'Companies', 'note' => 'Notes', 'task' => 'Tasks']],
    'german' => ['de', ['opportunity' => 'Verkaufschancen', 'people' => 'Personen', 'company' => 'Unternehmen', 'note' => 'Notizen', 'task' => 'Aufgaben']],
]);

it('names record types in the locale that is current after another resolved them', function (): void {
    expect(Entities::find('people')->heading())->toBe('People');

    Locales::apply('de');

    expect(Entities::find('people')->heading())->toBe('Personen')
        ->and(Entities::find('company')->singular())->toBe('Unternehmen');
});

it('keeps the name of an encrypted select readable when an option is recolored', function (): void {
    $field = ($this->field)('Secret tier', 'select', ['encrypted' => true]);
    [$option] = ($this->withOptions)($field, ['Gold']);

    resolve(SetCustomAttributeOptions::class)->execute($this->user, $field, [
        'options' => [['id' => (string) $option->getKey(), 'name' => 'Gold', 'was' => 'Gold', 'color' => OptionColor::Green->value]],
        'removed' => [],
    ]);

    expect($option->fresh())->name->toBe('Gold')->settings->color->toBe(OptionColor::Green->value);
});
