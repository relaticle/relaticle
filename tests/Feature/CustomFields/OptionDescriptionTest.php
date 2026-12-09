<?php

declare(strict_types=1);

use App\Actions\CustomFields\SetCustomFieldOptions;
use App\Enums\CrmEntity;
use App\Enums\OptionColor;
use App\Mcp\Schema\CustomFieldSchema;
use App\Models\CustomField;
use App\Models\CustomFieldOption;
use App\Models\User;
use App\Support\CustomFieldOptionPlan;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Data\CustomFieldOptionSettingsData;
use Relaticle\CustomAttributes\Data\CustomFieldSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(SetCustomFieldOptions::class, CustomFieldOptionPlan::class, CustomFieldSchema::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;

    Auth::guard('web')->setUser($this->owner);
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $this->stage = optionDescriptionField($this->workspace->getKey(), 'stage', ['Prospecting', 'Qualification']);
});

afterEach(function (): void {
    TenantContextService::setTenantId(null);
});

/**
 * @param  list<string>  $names
 */
function optionDescriptionField(string $workspaceId, string $code, array $names, bool $encrypted = false): CustomField
{
    $field = CustomField::factory()->create([
        'tenant_id' => $workspaceId,
        'entity_type' => 'company',
        'code' => $code,
        'name' => ucfirst($code),
        'type' => 'select',
        'settings' => new CustomFieldSettingsData(encrypted: $encrypted),
    ]);

    foreach ($names as $index => $name) {
        CustomFieldOption::query()->create([
            'tenant_id' => $workspaceId,
            'custom_field_id' => $field->getKey(),
            'name' => $name,
            'sort_order' => $index + 1,
        ]);
    }

    return $field;
}

/**
 * The field's current options as a change that keeps them all, ready to edit.
 *
 * @return list<array<string, mixed>>
 */
function optionDescriptionCurrent(CustomField $field): array
{
    return CustomFieldOption::query()->withoutGlobalScopes()
        ->where('custom_field_id', $field->getKey())
        ->orderBy('sort_order')
        ->get()
        ->map(fn (CustomFieldOption $option): array => ['id' => (string) $option->getKey(), 'name' => (string) $option->name, 'was' => (string) $option->name])
        ->all();
}

/**
 * @param  list<array<string, mixed>>  $options
 */
function optionDescriptionSave(User $user, CustomField $field, array $options): void
{
    resolve(SetCustomFieldOptions::class)->execute($user, $field, ['options' => $options, 'removed' => []]);
}

function optionDescriptionStored(CustomField $field, string $name): CustomFieldOption
{
    return CustomFieldOption::query()->withoutGlobalScopes()
        ->where('custom_field_id', $field->getKey())
        ->where('name', $name)
        ->sole();
}

/**
 * @return array<string, mixed>
 */
function optionDescriptionSchemaEntry(User $user, string $code, string $label): array
{
    $options = resolve(CustomFieldSchema::class)->fields($user, CrmEntity::Company)->{$code}['options'];

    return collect($options)->firstWhere('label', $label);
}

it('sets a description on an option and returns it in the schema', function (): void {
    $options = optionDescriptionCurrent($this->stage);
    $options[0]['description'] = 'Ricerca di un nuovo cliente.';

    optionDescriptionSave($this->owner, $this->stage, $options);

    expect(optionDescriptionStored($this->stage, 'Prospecting')->settings->description)->toBe('Ricerca di un nuovo cliente.')
        ->and(optionDescriptionSchemaEntry($this->owner, 'stage', 'Prospecting')['description'])->toBe('Ricerca di un nuovo cliente.')
        ->and(optionDescriptionSchemaEntry($this->owner, 'stage', 'Qualification'))->not->toHaveKey('description');
});

it('keeps the description when a change leaves it out', function (): void {
    $options = optionDescriptionCurrent($this->stage);
    $options[0]['description'] = 'Ricerca di un nuovo cliente.';
    optionDescriptionSave($this->owner, $this->stage, $options);

    optionDescriptionSave($this->owner, $this->stage, array_reverse(optionDescriptionCurrent($this->stage)));

    expect(optionDescriptionStored($this->stage, 'Prospecting')->settings->description)->toBe('Ricerca di un nuovo cliente.');
});

it('clears the description with an empty string', function (): void {
    $options = optionDescriptionCurrent($this->stage);
    $options[0]['description'] = 'Ricerca di un nuovo cliente.';
    optionDescriptionSave($this->owner, $this->stage, $options);

    $options = optionDescriptionCurrent($this->stage);
    $options[0]['description'] = '';
    optionDescriptionSave($this->owner, $this->stage, $options);

    expect(optionDescriptionStored($this->stage, 'Prospecting')->settings->description)->toBeNull()
        ->and(optionDescriptionSchemaEntry($this->owner, 'stage', 'Prospecting'))->not->toHaveKey('description');
});

it('renames an option and sets its description in one change', function (): void {
    $id = optionDescriptionStored($this->stage, 'Prospecting')->getKey();
    $options = optionDescriptionCurrent($this->stage);
    $options[0]['name'] = 'Prospezione';
    $options[0]['description'] = 'Ricerca di un nuovo cliente.';

    optionDescriptionSave($this->owner, $this->stage, $options);

    $renamed = optionDescriptionStored($this->stage, 'Prospezione');
    expect($renamed->getKey())->toBe($id)
        ->and($renamed->settings->description)->toBe('Ricerca di un nuovo cliente.');
});

it('keeps celebrate and color when only the description changes', function (): void {
    $options = optionDescriptionCurrent($this->stage);
    $options[1]['color'] = OptionColor::Orange->value;
    $options[1]['celebrate'] = true;
    optionDescriptionSave($this->owner, $this->stage, $options);

    $options = optionDescriptionCurrent($this->stage);
    $options[1]['description'] = 'Il cliente ha un bisogno reale.';
    optionDescriptionSave($this->owner, $this->stage, $options);

    $stored = optionDescriptionStored($this->stage, 'Qualification');
    expect($stored->settings->description)->toBe('Il cliente ha un bisogno reale.')
        ->and($stored->settings->color)->toBe(OptionColor::Orange->value)
        ->and($stored->celebrates())->toBeTrue();
});

it('keeps the description when the package saves its own settings class', function (): void {
    $options = optionDescriptionCurrent($this->stage);
    $options[0]['description'] = 'Ricerca di un nuovo cliente.';
    optionDescriptionSave($this->owner, $this->stage, $options);

    optionDescriptionStored($this->stage, 'Prospecting')->update(['settings' => new CustomFieldOptionSettingsData(color: OptionColor::Orange->value)]);

    $stored = optionDescriptionStored($this->stage, 'Prospecting');
    expect($stored->settings->description)->toBe('Ricerca di un nuovo cliente.')
        ->and($stored->settings->color)->toBe(OptionColor::Orange->value);
});

it('refuses a description longer than 500 characters', function (): void {
    $options = optionDescriptionCurrent($this->stage);
    $options[0]['description'] = str_repeat('a', 501);

    expect(fn () => optionDescriptionSave($this->owner, $this->stage, $options))->toThrow(ValidationException::class);
    expect(optionDescriptionStored($this->stage, 'Prospecting')->settings->description)->toBeNull();
});

it('refuses a description on an encrypted field', function (): void {
    $tier = optionDescriptionField($this->workspace->getKey(), 'tier', ['Gold', 'Silver'], encrypted: true);
    $options = optionDescriptionCurrent($tier);
    $options[0]['description'] = 'Top customers.';

    expect(fn () => optionDescriptionSave($this->owner, $tier, $options))->toThrow(ValidationException::class);
});

it('refuses a description of "0" on an encrypted field', function (): void {
    $tier = optionDescriptionField($this->workspace->getKey(), 'tier', ['Gold', 'Silver'], encrypted: true);
    $options = optionDescriptionCurrent($tier);
    $options[0]['description'] = '0';

    expect(fn () => optionDescriptionSave($this->owner, $tier, $options))->toThrow(ValidationException::class);
});

it('lets an encrypted field send an empty description', function (): void {
    $tier = optionDescriptionField($this->workspace->getKey(), 'tier', ['Gold', 'Silver'], encrypted: true);
    $options = optionDescriptionCurrent($tier);
    $options[0]['name'] = 'Platinum';
    $options[0]['description'] = '';

    optionDescriptionSave($this->owner, $tier, $options);

    // An encrypted field stores its option names as ciphertext: found by id, not by name.
    expect(CustomFieldOption::query()->withoutGlobalScopes()->findOrFail($options[0]['id'])->settings->description)->toBeNull();
});

it('shows a description change in the confirmation', function (): void {
    $options = optionDescriptionCurrent($this->stage);
    $options[0]['description'] = 'Ricerca di un nuovo cliente.';
    $options[] = ['name' => 'Proposal', 'description' => 'Offerta inviata.'];

    $fields = CustomFieldOptionPlan::validated($this->stage, ['options' => $options, 'removed' => []])->display()['fields'];

    expect($fields)->toContain(['label' => 'Description', 'value' => 'Prospecting: Ricerca di un nuovo cliente.'])
        ->and($fields)->toContain(['label' => 'Description', 'value' => 'Proposal: Offerta inviata.']);
});

it('shows a cleared description in the confirmation', function (): void {
    $options = optionDescriptionCurrent($this->stage);
    $options[0]['description'] = 'Ricerca di un nuovo cliente.';
    optionDescriptionSave($this->owner, $this->stage, $options);
    $options[0]['description'] = '';

    $fields = CustomFieldOptionPlan::validated($this->stage, ['options' => $options, 'removed' => []])->display()['fields'];

    expect($fields)->toContain(['label' => 'Description', 'value' => 'Prospecting: —']);
});
