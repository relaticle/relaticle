<?php

declare(strict_types=1);

use App\Contracts\Entitlements;
use App\Domain\Attributes\Actions\ReorderAttributes;
use App\Domain\Attributes\Actions\UpdateAttribute;
use App\Domain\Attributes\Queries\AttributeHoldersQuery;
use App\Domain\Attributes\Queries\AttributesQuery;
use App\Enums\OptionColor;
use App\Enums\WorkspaceRole;
use App\Filament\CustomAttributes\ActionsFieldWriter;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Attributes\Controllers\AttributeActivationController;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Attributes\Controllers\AttributeHolderController;
use App\Web\Attributes\Controllers\AttributeOrderController;
use App\Web\Attributes\Presenters\AutofillChoices;
use App\Web\Attributes\Requests\AttributeRequest;
use App\Web\Attributes\ViewModels\AttributeFormViewModel;
use App\Web\Attributes\ViewModels\AttributesViewModel;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use Relaticle\CustomAttributes\CustomAttributes as Attributes;
use Relaticle\Enrichment\Data\AutofillSetting;

mutates(
    ActionsFieldWriter::class,
    AttributeActivationController::class,
    AttributeController::class,
    AttributeFormViewModel::class,
    AttributeHolderController::class,
    AttributeHoldersQuery::class,
    AttributeOrderController::class,
    AttributeRequest::class,
    AttributesQuery::class,
    AttributesViewModel::class,
    AutofillChoices::class,
    ReorderAttributes::class,
    UpdateAttribute::class,
);

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->foreign = User::factory()->withWorkspace()->create();

    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->owner);
    $this->page = "/app/{$this->workspace->slug}/workspace/custom-attributes";
    $this->url = "/app/{$this->workspace->slug}/frame/workspace/attributes";

    $this->find = fn (string $name, string $entity = 'company', ?Workspace $workspace = null): ?CustomAttribute => CustomAttribute::query()
        ->withoutGlobalScopes()->with('options')->where('tenant_id', ($workspace ?? $this->workspace)->getKey())->where('entity_type', $entity)->firstWhere('name', $name);
    $this->create = fn (array $values, string $entity = 'company'): TestResponse => $this->post("{$this->url}/{$entity}", $values);
    $this->make = function (string $name, array $values = [], string $entity = 'company'): CustomAttribute {
        ($this->create)(['name' => $name, 'type' => 'text', ...$values], $entity)->assertSessionHasNoErrors();

        return ($this->find)($name, $entity);
    };
    $this->names = fn (string $entity = 'company'): array => array_column($this->get("{$this->page}?currentEntityType={$entity}")->assertOk()->inertiaProps('attributes'), 'name');
    $this->optionsOf = fn (string $name): array => ($this->find)($name)->options->pluck('name')->all();
    $this->join = function (WorkspaceRole $role): User {
        $member = User::factory()->create();
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);

        return $member;
    };
});

it('lists the attributes of one record type, also those that are off', function (): void {
    $region = ($this->make)('Region');
    $this->delete("{$this->url}/{$region->id}/activation")->assertRedirect();

    $this->get("{$this->page}?currentEntityType=company")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Workspace/Attributes')
        ->where('current', 'company')
        ->where('recordTypes', fn (Collection $types): bool => $types->pluck('value')->sort()->values()->all() === ['company', 'note', 'opportunity', 'people', 'task'] && $types->pluck('count', 'value')['company'] === 4)
        ->where('attributes', fn (Collection $rows): bool => $rows->pluck('isActive', 'name')->all() === ['Region' => false, 'ICP' => true, 'Domains' => true, 'LinkedIn' => true])
        ->where('opened', null));

    expect(($this->names)('people'))->not->toContain('Region');
    $this->get("{$this->page}?currentEntityType=nonsense")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('current', 'opportunity'));
});

it('opens the attribute the menu of a column names', function (): void {
    $this->get("{$this->page}?action=editField&actionArguments[fieldId]=abc")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('opened', 'abc'));
});

it('creates an attribute of each kind', function (): void {
    ($this->make)('Region', ['settings' => ['description' => 'Where they sell', 'unique_per_entity_type' => true]]);
    ($this->make)('Budget', ['type' => 'currency', 'settings' => ['additional' => ['currency_code' => 'EUR', 'display_type' => 'code', 'decimal_places' => 0]]]);
    ($this->make)('Tier', ['type' => 'select', 'settings' => ['enable_option_colors' => true], 'options' => [['name' => 'Gold', 'settings' => ['color' => OptionColor::Amber->value]], ['name' => 'Silver']]]);
    ($this->make)('Phase', ['type' => 'status', 'options' => [['name' => 'New', 'settings' => ['category' => 'unstarted']], ['name' => 'Signed', 'settings' => ['category' => 'completed']]]]);
    ($this->make)('Advisors', ['type' => 'relationship', 'relationship' => ['target_entity_type' => 'people', 'cardinality' => 'many_to_many', 'is_symmetric' => false, 'paired_field_name' => 'Advises']]);

    expect(($this->find)('Region')->settings->description)->toBe('Where they sell')
        ->and(($this->find)('Region')->settings->unique_per_entity_type)->toBeTrue()
        ->and(($this->find)('Budget')->getCurrencySettings()->currencyCode)->toBe('EUR')
        ->and(($this->find)('Budget')->getCurrencySettings()->decimalPlaces)->toBe(0)
        ->and(($this->find)('Tier')->options->map(fn ($option): array => [$option->name, $option->settings->color])->all())->toBe([['Gold', OptionColor::Amber->value], ['Silver', null]])
        ->and(($this->find)('Phase')->options->map(fn ($option): array => [$option->name, $option->settings->category?->value])->all())->toBe([['New', 'unstarted'], ['Signed', 'completed']])
        ->and(($this->find)('Advisors')->targetEntityType())->toBe('people')
        ->and(($this->find)('Advises', 'people'))->not->toBeNull();
});

it('says on which field it refuses, and in words for a member', function (array $values, string $field, ?string $message = null): void {
    ($this->make)('Region');
    $before = CustomAttribute::query()->withoutGlobalScopes()->count();

    ($this->create)($values)->assertSessionHasErrors($message === null ? $field : [$field => $message]);

    expect(CustomAttribute::query()->withoutGlobalScopes()->count())->toBe($before);
})->with([
    'no name' => [['type' => 'text', 'name' => ''], 'name'],
    'a name in use, in other letters' => [['type' => 'text', 'name' => 'REGION'], 'name', 'An attribute named REGION already exists.'],
    'a name that is too long' => [['type' => 'text', 'name' => str_repeat('a', 51)], 'name'],
    'a type that is not there' => [['type' => 'file-upload', 'name' => 'Files'], 'type'],
    'a list without options' => [['type' => 'select', 'name' => 'Tier', 'options' => []], 'options'],
    'an option without a name' => [['type' => 'select', 'name' => 'Tier', 'options' => [['name' => 'Gold'], ['name' => '']]], 'options.1.name'],
    'an option twice' => [['type' => 'select', 'name' => 'Tier', 'options' => [['name' => 'Gold'], ['name' => 'gold']]], 'options.1.name', 'This option is already listed.'],
    'a status that is never done' => [['type' => 'status', 'name' => 'Phase', 'options' => [['name' => 'New', 'settings' => ['category' => 'unstarted']]]], 'options'],
    'a link to nothing' => [['type' => 'record', 'name' => 'Advisors', 'relationship' => ['target_entity_type' => 'nonsense']], 'relationship.target_entity_type'],
]);

it('hands the form what it needs, new and saved', function (): void {
    $new = $this->getJson("{$this->url}/company/new")->assertOk()->assertJsonPath('saved', null)->assertJsonPath('source', 'company');
    $tier = ($this->make)('Tier', ['type' => 'select', 'options' => [['name' => 'Gold'], ['name' => 'Silver']]]);
    $saved = $this->getJson("{$this->url}/{$tier->id}/edit")->assertOk();

    expect($new->json('types.*.value'))->toContain('text', 'select', 'status', 'record')->not->toContain('file-upload')
        ->and($saved->json('types.*.value'))->toBe(['select'])
        ->and($saved->json('saved.options.*.name'))->toBe(['Gold', 'Silver'])
        ->and($saved->json('saved.isSystem'))->toBeFalse();
});

it('renames an attribute and its options, adds one, takes one away and keeps the order', function (): void {
    $tier = ($this->make)('Tier', ['type' => 'select', 'options' => [['name' => 'Gold'], ['name' => 'Silver'], ['name' => 'Bronze']]]);
    [$gold, $silver] = $tier->options->all();
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => [$tier->code => $gold->id]]);

    $this->put("{$this->url}/{$tier->id}", ['name' => 'Level', 'options' => [
        ['id' => $silver->id, 'was' => 'Silver', 'name' => 'Silver'],
        ['name' => 'Platinum'],
        ['id' => $gold->id, 'was' => 'Gold', 'name' => 'Golden'],
    ]])->assertSessionHasNoErrors();

    expect(($this->optionsOf)('Level'))->toBe(['Silver', 'Platinum', 'Golden'])
        ->and(($this->find)('Level')->options->firstWhere('name', 'Golden')->id)->toBe($gold->id)
        ->and($company->fresh()->load('customAttributeValues.customAttribute')->getCustomAttributeValue(($this->find)('Level')))->toBe($gold->id);
});

it('changes the options of a tags attribute', function (): void {
    $labels = ($this->make)('Labels', ['type' => 'tags-input', 'options' => [['name' => 'Hot'], ['name' => 'Cold']]]);
    [$hot] = $labels->options->all();

    $this->put("{$this->url}/{$labels->id}", ['name' => 'Labels', 'options' => [
        ['id' => $hot->id, 'was' => 'Hot', 'name' => 'Warm'],
        ['name' => 'New'],
    ]])->assertSessionHasNoErrors();

    expect(($this->optionsOf)('Labels'))->toBe(['Warm', 'New']);
});

it('never changes the type of an attribute, nor the name of one of ours', function (): void {
    $region = ($this->make)('Region');
    $domains = ($this->find)('Domains');

    $this->put("{$this->url}/{$region->id}", ['name' => 'Region', 'type' => 'number'])->assertSessionHasNoErrors();
    $this->put("{$this->url}/{$domains->id}", ['name' => 'Sites'])->assertSessionHasErrors('name');
    $this->put("{$this->url}/{$domains->id}", ['settings' => ['description' => 'Where they live']])->assertSessionHasNoErrors();

    expect($region->fresh()->type)->toBe('text')
        ->and(($this->find)('Domains')->settings->description)->toBe('Where they live');
});

it('keeps a locked attribute as it is', function (): void {
    $region = ($this->make)('Region');
    Attributes::lockWhen(fn (CustomAttribute $attribute): bool => $attribute->is($region));

    $this->get("{$this->page}?currentEntityType=company")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('attributes', fn (Collection $rows): bool => $rows->firstWhere('name', 'Region')['isLocked']));
    $this->getJson("{$this->url}/{$region->id}/edit")->assertForbidden();
    $this->putJson("{$this->url}/{$region->id}", ['name' => 'Taken over'])->assertForbidden();

    expect($region->fresh()->name)->toBe('Region');
});

it('switches an attribute off and on, but never one of ours off', function (): void {
    $region = ($this->make)('Region');
    $domains = ($this->find)('Domains');

    $this->delete("{$this->url}/{$region->id}/activation")->assertSessionHasNoErrors();
    expect(($this->find)('Region')->active)->toBeFalse();

    $this->post("{$this->url}/{$region->id}/activation")->assertSessionHasNoErrors();
    expect(($this->find)('Region')->active)->toBeTrue();

    $this->delete("{$this->url}/{$domains->id}/activation")->assertSessionHasErrors();
    expect(($this->find)('Domains')->active)->toBeTrue();
});

it('counts the records that lose a value before an attribute goes', function (): void {
    $region = ($this->make)('Region');
    $friends = ($this->make)('Advisors', ['type' => 'record', 'relationship' => ['target_entity_type' => 'people', 'allow_multiple' => true]]);
    $people = People::factory()->for($this->workspace)->count(2)->create();
    Company::factory()->for($this->workspace)->count(2)->create(['custom_attributes' => [$region->code => 'North']]);
    Company::factory()->for($this->workspace)->create(['custom_attributes' => [$friends->code => $people->modelKeys()]]);

    $this->getJson("{$this->url}/{$region->id}/holders")->assertOk()->assertJsonPath('warning', trans_choice('custom-attributes::custom-attributes.field.actions.delete_modal_description', 2, ['count' => 2]));
    $this->getJson("{$this->url}/{$friends->id}/holders")->assertOk()->assertJsonPath('warning', trans_choice('custom-attributes::custom-attributes.field.actions.delete_modal_description', 1, ['count' => 1]));
});

it('deletes an attribute that is empty or off, and no other', function (): void {
    $region = ($this->make)('Region');
    Company::factory()->for($this->workspace)->create(['custom_attributes' => [$region->code => 'North']]);

    $this->delete("{$this->url}/{$region->id}")->assertSessionHasErrors();
    $this->delete("{$this->url}/".($this->find)('Domains')->id)->assertSessionHasErrors();
    expect(($this->names)())->toContain('Region', 'Domains');

    $this->delete("{$this->url}/{$region->id}/activation");
    $this->delete("{$this->url}/{$region->id}")->assertSessionHasNoErrors();
    expect(($this->names)())->not->toContain('Region');
});

it('moves only the attributes it is told of', function (): void {
    $before = ($this->names)();
    [$first, $second, $third] = array_map(fn (string $name): CustomAttribute => ($this->make)($name), ['One', 'Two', 'Three']);
    $theirs = ($this->find)('Domains', 'company', $this->foreign->currentWorkspace);
    $place = $theirs->sort_order;

    $this->put("{$this->url}/company/order", ['ids' => [$theirs->id, $third->id, $first->id]])->assertSessionHasNoErrors();

    expect(($this->names)())->toBe(['Three', 'Two', 'One', ...$before])
        ->and($theirs->fresh()->sort_order)->toBe($place);
});

it('sets up AI autofill only where the workspace has it', function (): void {
    $setting = ['settings' => ['additional' => ['autofill' => ['enabled' => true, 'type' => 'summarize', 'prompt' => 'Write a pitch.']]]];

    ($this->make)('Pitch', $setting);
    expect(AutofillSetting::of(($this->find)('Pitch'))->stored())->toMatchArray(['type' => 'summarize', 'prompt' => 'Write a pitch.']);

    $this->mock(Entitlements::class, fn (MockInterface $mock): MockInterface => $mock->shouldReceive(['allowsAccess' => true, 'allowsAutofill' => false])->getMock()->shouldIgnoreMissing());
    expect($this->getJson("{$this->url}/company/new")->json('types.*.autofill'))->each->toBe([]);
    ($this->create)(['name' => 'Slogan', 'type' => 'text', ...$setting])->assertSessionHasErrors();
    expect(($this->find)('Slogan'))->toBeNull();
});

it('opens for an admin and keeps every way in from a member and a viewer', function (WorkspaceRole $role, bool $isOpen): void {
    $region = ($this->make)('Region');
    $this->actingAs(($this->join)($role));

    $answers = [
        $this->getJson($this->page),
        $this->getJson("{$this->url}/company/new"),
        $this->getJson("{$this->url}/{$region->id}/edit"),
        $this->getJson("{$this->url}/{$region->id}/holders"),
        $this->postJson("{$this->url}/company", ['name' => 'Made', 'type' => 'text']),
        $this->putJson("{$this->url}/company/order", ['ids' => [$region->id]]),
        $this->putJson("{$this->url}/{$region->id}", ['name' => 'Renamed']),
        $this->deleteJson("{$this->url}/{$region->id}/activation"),
        $this->postJson("{$this->url}/{$region->id}/activation"),
        $this->deleteJson("{$this->url}/{$region->id}"),
    ];

    foreach ($answers as $answer) {
        $isOpen ? expect([200, 302])->toContain($answer->status()) : $answer->assertForbidden();
    }

    expect(($this->find)('Made') !== null)->toBe($isOpen)
        ->and(($this->find)('Region') !== null)->toBe(! $isOpen);
})->with([
    [WorkspaceRole::Admin, true],
    [WorkspaceRole::Member, false],
    [WorkspaceRole::Viewer, false],
]);

it('reaches no attribute of another workspace', function (): void {
    $theirs = ($this->find)('Domains', 'company', $this->foreign->currentWorkspace);

    $this->getJson("{$this->url}/{$theirs->id}/edit")->assertNotFound();
    $this->getJson("{$this->url}/{$theirs->id}/holders")->assertNotFound();
    $this->putJson("{$this->url}/{$theirs->id}", ['settings' => ['description' => 'Mine now']])->assertNotFound();
    $this->deleteJson("{$this->url}/{$theirs->id}/activation")->assertNotFound();
    $this->deleteJson("{$this->url}/{$theirs->id}")->assertNotFound();

    expect($theirs->fresh()->settings->description)->not->toBe('Mine now');
});

it('keeps the page and its changes from a stranger, a guest and a workspace that is not on React', function (): void {
    $create = fn (): TestResponse => $this->postJson("{$this->url}/company", ['name' => 'Made', 'type' => 'text']);

    config()->set('relaticle.features.react_pages', []);
    $this->get($this->page)->assertOk()->assertSeeLivewire(CustomAttributes::class);
    $create()->assertGone();

    config()->set('relaticle.features.react_pages', [$this->workspace->getKey(), $this->foreign->current_workspace_id]);
    $this->actingAs($this->foreign)->get($this->page)->assertNotFound();
    $create()->assertNotFound();

    auth()->logout();
    $this->get($this->page)->assertRedirect(Filament::getPanel('app')->getLoginUrl());
    $create()->assertUnauthorized();

    expect(($this->find)('Made'))->toBeNull();
});
