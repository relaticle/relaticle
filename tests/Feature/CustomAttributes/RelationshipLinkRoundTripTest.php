<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeLink;
use App\Models\CustomAttributeRelationship;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Data\FieldSlotData;
use Relaticle\CustomAttributes\Data\RelationshipDefinitionData;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\Relationships\CreateRelationshipDefinition;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(CustomAttributeRelationship::class, CustomAttributeLink::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $this->field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'code' => 'vendors',
        'name' => 'Vendors',
        'type' => 'record',
        'sort_order' => 1,
        'active' => true,
    ]);

    $this->definition = resolve(CreateRelationshipDefinition::class)->execute(new RelationshipDefinitionData(
        code: 'people_vendors',
        fromEntityType: 'people',
        toEntityType: 'company',
        cardinality: RelationshipCardinality::ManyToMany,
        fromField: new FieldSlotData(name: 'Vendors', fieldId: $this->field->getKey()),
    ));
});

it('keys the relationship definition and its links by ulid', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $company = Company::factory()->for($this->workspace)->create();

    $person->update(['custom_attributes' => ['vendors' => [$company->getKey()]]]);

    $link = CustomAttributeLink::query()->sole();

    expect($this->definition)->toBeInstanceOf(CustomAttributeRelationship::class)
        ->and($this->definition->getKey())->toHaveLength(26)
        ->and($this->definition->tenant_id)->toBe($this->workspace->getKey())
        ->and($this->definition->from_field_id)->toBe($this->field->getKey())
        ->and($link->getKey())->toHaveLength(26)
        ->and($link->relationship_id)->toBe($this->definition->getKey())
        ->and($link->tenant_id)->toBe($this->workspace->getKey())
        ->and($link->from_entity_type)->toBe('people')
        ->and($link->from_entity_id)->toBe($person->getKey())
        ->and($link->to_entity_type)->toBe('company')
        ->and($link->to_entity_id)->toBe($company->getKey())
        ->and($link->created_by_id)->toBe($this->user->getKey());
});

it('writes record targets to links instead of values and reads them back in order', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $first = Company::factory()->for($this->workspace)->create();
    $second = Company::factory()->for($this->workspace)->create();

    $person->update(['custom_attributes' => ['vendors' => [$second->getKey(), $first->getKey()]]]);

    expect(CustomAttributeValue::query()->where('custom_attribute_id', $this->field->getKey())->count())->toBe(0)
        ->and(CustomAttributeLink::query()->whereNull('active_until')->count())->toBe(2)
        ->and(People::query()->whereKey($person->getKey())->sole()->getCustomAttributeValue($this->field))
        ->toBe([$second->getKey(), $first->getKey()]);
});

it('closes the edge a later payload drops and keeps it out of the read', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $kept = Company::factory()->for($this->workspace)->create();
    $dropped = Company::factory()->for($this->workspace)->create();

    $person->update(['custom_attributes' => ['vendors' => [$kept->getKey(), $dropped->getKey()]]]);
    $person->update(['custom_attributes' => ['vendors' => [$kept->getKey()]]]);

    $closed = CustomAttributeLink::query()->whereNotNull('active_until')->sole();

    expect($closed->to_entity_id)->toBe($dropped->getKey())
        ->and(CustomAttributeLink::query()->whereNull('active_until')->count())->toBe(1)
        ->and(People::query()->whereKey($person->getKey())->sole()->getCustomAttributeValue($this->field))
        ->toBe([$kept->getKey()]);
});

it('holds a share lock on a many-to-many definition while it writes, so a narrowing waits for the write', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $company = Company::factory()->for($this->workspace)->create();

    DB::enableQueryLog();

    $person->update(['custom_attributes' => ['vendors' => [$company->getKey()]]]);

    $definitionReads = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_contains($sql, 'from "custom_attribute_relationships"') && str_contains($sql, 'for '));

    expect($definitionReads->contains(fn (string $sql): bool => str_ends_with($sql, 'for share')))->toBeTrue();
});

it('reads a record field whose definition is missing as an empty list', function (): void {
    $orphan = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'code' => 'orphaned_vendors',
        'name' => 'Orphaned vendors',
        'type' => 'record',
        'sort_order' => 2,
        'active' => true,
    ]);
    $person = People::factory()->for($this->workspace)->create();

    expect($person->getCustomAttributeValue($orphan))->toBe([]);
});

it('names a trashed holder by its name when a one-to-one target is already taken', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'employer', RelationshipCardinality::OneToOne);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Globex Freight']);
    $holder = People::factory()->for($this->workspace)->create(['name' => 'Nora Hale']);
    $holder->update(['custom_attributes' => ['employer' => [$company->getKey()]]]);
    $holder->delete();

    $newcomer = People::factory()->for($this->workspace)->create();

    expect(fn () => $newcomer->update(['custom_attributes' => ['employer' => [$company->getKey()]]]))
        ->toThrow(ValidationException::class, 'Globex Freight is already linked to Nora Hale.');
});

it('refuses two targets for an end that holds a single record', function (): void {
    $field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'employer', RelationshipCardinality::ManyToOne);
    $person = People::factory()->for($this->workspace)->create();
    $first = Company::factory()->for($this->workspace)->create();
    $second = Company::factory()->for($this->workspace)->create();

    expect(fn () => $person->update(['custom_attributes' => ['employer' => [$first->getKey(), $second->getKey()]]]))
        ->toThrow(ValidationException::class, 'This relationship holds a single record.')
        ->and($person->fresh()->getCustomAttributeValue($field))->toBe([]);
});

it('lets a record keep the single-side target it already holds while it adds another', function (): void {
    $field = RecordFieldFixture::record($this->workspace, 'company', 'people', 'staff', RelationshipCardinality::OneToMany);
    $company = Company::factory()->for($this->workspace)->create();
    $kept = People::factory()->for($this->workspace)->create();
    $added = People::factory()->for($this->workspace)->create();

    $company->update(['custom_attributes' => ['staff' => [$kept->getKey()]]]);
    $company->update(['custom_attributes' => ['staff' => [$kept->getKey(), $added->getKey()]]]);

    expect($company->fresh()->getCustomAttributeValue($field))->toBe([$kept->getKey(), $added->getKey()]);
});

it('closes the old partner edge when a confirmed write takes a symmetric one-to-one record', function (): void {
    $partner = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'code' => 'partner',
        'name' => 'Partner',
        'type' => 'record',
        'sort_order' => 2,
        'active' => true,
    ]);
    resolve(CreateRelationshipDefinition::class)->execute(new RelationshipDefinitionData(
        code: 'people_partner',
        fromEntityType: 'people',
        toEntityType: 'people',
        cardinality: RelationshipCardinality::OneToOne,
        fromField: new FieldSlotData(name: 'Partner', fieldId: $partner->getKey()),
        isSymmetric: true,
    ));
    [$alice, $bob, $carol] = People::factory()->for($this->workspace)->count(3)->create()->all();

    $alice->update(['custom_attributes' => ['partner' => [$bob->getKey()]]]);
    $carol->update(['custom_attributes' => ['partner' => ['ids' => [$bob->getKey()], 'replace' => true]]]);

    expect(CustomAttributeLink::query()->whereNull('active_until')->count())->toBe(1)
        ->and($alice->fresh()->getCustomAttributeValue($partner))->toBe([])
        ->and($bob->fresh()->getCustomAttributeValue($partner))->toBe([$carol->getKey()])
        ->and($carol->fresh()->getCustomAttributeValue($partner))->toBe([$bob->getKey()]);
});

it('clears every edge when the payload is empty', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $company = Company::factory()->for($this->workspace)->create();

    $person->update(['custom_attributes' => ['vendors' => [$company->getKey()]]]);
    $person->update(['custom_attributes' => ['vendors' => []]]);

    expect(CustomAttributeLink::query()->whereNull('active_until')->count())->toBe(0)
        ->and(CustomAttributeLink::query()->whereNotNull('active_until')->count())->toBe(1)
        ->and(People::query()->whereKey($person->getKey())->sole()->getCustomAttributeValue($this->field))
        ->toBe([]);
});
