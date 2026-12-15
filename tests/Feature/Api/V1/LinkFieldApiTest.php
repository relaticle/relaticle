<?php

declare(strict_types=1);

use App\Mcp\Filters\CustomAttributeFilter;
use App\Mcp\Filters\CustomAttributeSort;
use App\Mcp\Schema\CustomAttributeFilterSchema;
use App\Models\Company;
use App\Models\CustomAttributeLink;
use App\Models\People;
use App\Models\User;
use App\Rules\OwnedLinkTargets;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(CustomAttributeFilter::class, CustomAttributeSort::class, CustomAttributeFilterSchema::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();

    TenantContextService::setTenantId($this->workspace->getKey());
    resolve(CurrentWorkspace::class)->set($this->workspace);
    Cache::flush();

    $this->field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendor', RelationshipCardinality::ManyToOne);

    $this->acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme Robotics']);
    $this->globex = Company::factory()->for($this->workspace)->create(['name' => 'Globex']);

    $this->alice = People::factory()->for($this->workspace)->create(['name' => 'Alice']);
    $this->bob = People::factory()->for($this->workspace)->create(['name' => 'Bob']);
    $this->carol = People::factory()->for($this->workspace)->create(['name' => 'Carol']);

    $this->alice->update(['custom_attributes' => ['vendor' => [$this->acme->getKey()]]]);
    $this->bob->update(['custom_attributes' => ['vendor' => [$this->globex->getKey()]]]);

    Sanctum::actingAs($this->user);
});

it('reads a link field back through the api', function (): void {
    $response = $this->getJson('/api/v1/people/'.$this->alice->getKey())->assertOk();

    expect($response->json('data.attributes.custom_attributes.vendor'))
        ->toBe([['id' => (string) $this->acme->getKey(), 'name' => $this->acme->name]]);
});

it('filters people by the id of the record their link field points at', function (): void {
    $response = $this->getJson('/api/v1/people?filter[custom_attributes][vendor][$has_any][]='.$this->acme->getKey())->assertOk();

    expect($response->json('data.*.attributes.name'))->toBe(['Alice']);
});

it('matches no one on a link that points into another workspace', function (): void {
    $foreign = Company::factory()->for(User::factory()->withPersonalWorkspace()->create()->personalWorkspace())->create();
    CustomAttributeLink::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'relationship_id' => $this->field->relationshipDefinition()->getKey(),
        'from_entity_type' => 'people',
        'from_entity_id' => $this->carol->getKey(),
        'to_entity_type' => 'company',
        'to_entity_id' => $foreign->getKey(),
        'sort_order' => 0,
        'active_from' => now(),
        'source' => WriteSource::Migration,
    ]);

    $response = $this->getJson('/api/v1/people?filter[custom_attributes][vendor][$has_any][]='.$foreign->getKey())->assertOk();

    expect($response->json('data'))->toBe([]);
});

it('filters people by the name of the record their link field points at', function (): void {
    $response = $this->getJson('/api/v1/people?filter[custom_attributes][vendor][$contains]=Globe')->assertOk();

    expect($response->json('data.*.attributes.name'))->toBe(['Bob']);
});

it('sorts people by the name of the record their link field points at', function (): void {
    $ascending = $this->getJson('/api/v1/people?sort=vendor')->assertOk();
    $descending = $this->getJson('/api/v1/people?sort=-vendor')->assertOk();

    expect(array_slice($ascending->json('data.*.attributes.name'), 0, 2))->toBe(['Alice', 'Bob'])
        ->and(array_slice($descending->json('data.*.attributes.name'), 0, 2))->toBe(['Bob', 'Alice']);
});

it('writes a link field through the api and clears it back', function (): void {
    $this->patchJson('/api/v1/people/'.$this->carol->getKey(), [
        'custom_attributes' => ['vendor' => [(string) $this->acme->getKey()]],
    ])->assertOk();

    expect($this->carol->fresh()->getCustomAttributeValue($this->field))->toBe([(string) $this->acme->getKey()]);

    $this->patchJson('/api/v1/people/'.$this->carol->getKey(), [
        'custom_attributes' => ['vendor' => []],
    ])->assertOk();

    expect($this->carol->fresh()->getCustomAttributeValue($this->field))->toBe([]);
});

it('reads many link targets back in the order a later write swaps them to', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'suppliers');

    $this->patchJson('/api/v1/people/'.$this->carol->getKey(), [
        'custom_attributes' => ['suppliers' => [(string) $this->acme->getKey(), (string) $this->globex->getKey()]],
    ])->assertOk();
    $this->patchJson('/api/v1/people/'.$this->carol->getKey(), [
        'custom_attributes' => ['suppliers' => [(string) $this->globex->getKey(), (string) $this->acme->getKey()]],
    ])->assertOk();

    $response = $this->getJson('/api/v1/people/'.$this->carol->getKey())->assertOk();

    expect($response->json('data.attributes.custom_attributes.suppliers.*.name'))->toBe(['Globex', 'Acme Robotics']);
});

it('refuses to link a record from another workspace', function (): void {
    $foreign = Company::factory()->for(User::factory()->withPersonalWorkspace()->create()->personalWorkspace())->create();

    $this->patchJson('/api/v1/people/'.$this->carol->getKey(), [
        'custom_attributes' => ['vendor' => [(string) $foreign->getKey()]],
    ])->assertInvalid(['custom_attributes.vendor']);
});

it('refuses more link ids than one value holds before it queries them', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'suppliers');
    $ids = array_map(fn (): string => (string) Str::ulid(), range(1, OwnedLinkTargets::MAX_IDS + 1));
    $largestBindingCount = 0;
    DB::listen(function (QueryExecuted $query) use (&$largestBindingCount): void {
        $largestBindingCount = max($largestBindingCount, count($query->bindings));
    });

    $response = $this->patchJson('/api/v1/people/'.$this->carol->getKey(), [
        'custom_attributes' => ['suppliers' => $ids],
    ])->assertInvalid(['custom_attributes.suppliers']);

    expect($largestBindingCount)->toBeLessThan(OwnedLinkTargets::MAX_IDS)
        ->and(strlen((string) $response->getContent()))->toBeLessThan(1_000);
});

it('names at most five records that are not in this workspace', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'suppliers');
    $ids = array_map(fn (): string => (string) Str::ulid(), range(1, 8));

    $response = $this->patchJson('/api/v1/people/'.$this->carol->getKey(), [
        'custom_attributes' => ['suppliers' => $ids],
    ])->assertInvalid(['custom_attributes.suppliers']);

    expect($response->json('errors')['custom_attributes.suppliers'][0])
        ->toContain($ids[4])
        ->not->toContain($ids[5])
        ->toContain('and 3 more');
});

it('says which record type a link takes when an id names another type', function (): void {
    $response = $this->patchJson('/api/v1/people/'.$this->carol->getKey(), [
        'custom_attributes' => ['vendor' => [(string) $this->alice->getKey()]],
    ])->assertInvalid(['custom_attributes.vendor']);

    expect($response->json('errors')['custom_attributes.vendor'][0])
        ->toBe('Vendor: '.$this->alice->getKey().' must be Company records.');
});

it('clears a link field written as null', function (): void {
    $this->patchJson('/api/v1/people/'.$this->alice->getKey(), [
        'custom_attributes' => ['vendor' => null],
    ])->assertOk();

    expect($this->alice->fresh()->getCustomAttributeValue($this->field))->toBe([]);
});
