<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Crm\SearchRecordsQuery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(SearchRecordsQuery::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    TenantContextService::setTenantId($this->workspace->getKey());

    $this->names = fn (string $search, ?User $user = null): array => resolve(SearchRecordsQuery::class)
        ->get($user ?? $this->user, $search, CrmEntity::cases(), 20)
        ->map(fn (Model $record): string => (string) $record->getAttribute(CrmEntity::tryFromModel($record)->titleColumn()))
        ->all();
});

function createFindableRecords(Workspace $workspace): Company
{
    $company = Company::factory()->for($workspace)->create(['name' => 'Halden Solar']);
    $company->update(['custom_attributes' => ['domains' => ['halden.test']]]);

    People::factory()->for($workspace)->create(['name' => 'Maya Patel'])->update(['custom_attributes' => [
        'emails' => ['maya@halden-mail.test'],
        'phone_number' => ['+12485949122'],
        'job_title' => 'Procurement Lead',
    ]]);
    Note::factory()->for($workspace)->create(['title' => 'Site visit'])->update(['custom_attributes' => ['body' => '<p>They want a new inverter.</p>']]);

    return $company;
}

it('finds a record by any detail', function (string $search, string $expected): void {
    createFindableRecords($this->workspace);

    expect(($this->names)($search))->toBe([$expected]);
})->with([
    'email' => ['maya@halden', 'Maya Patel'],
    'domain' => ['halden.test', 'Halden Solar'],
    'phone in another format' => ['(248) 594-9122', 'Maya Patel'],
    'job title' => ['Procurement', 'Maya Patel'],
    'note body' => ['inverter', 'Site visit'],
]);

it('finds a record by its id', function (): void {
    $company = createFindableRecords($this->workspace);

    expect(($this->names)((string) $company->getKey()))->toBe(['Halden Solar'])
        ->and(($this->names)(strtoupper((string) $company->getKey())))->toBe(['Halden Solar']);
});

it('orders exact, then prefix, then contained, then other matches', function (): void {
    foreach (['Orbit', 'Casa Nova', 'Nova Labs', 'Nova'] as $minute => $name) {
        Company::factory()->for($this->workspace)->create(['name' => $name, 'updated_at' => now()->subMinutes($minute)]);
    }
    $orbit = Company::query()->where('name', 'Orbit')->sole();
    $orbit->update(['custom_attributes' => ['domains' => ['nova.test']]]);

    expect(($this->names)('nova'))->toBe(['Nova', 'Nova Labs', 'Casa Nova', 'Orbit']);
});

it('puts the record changed last first among equals', function (string $search): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Nova Labs', 'updated_at' => now()->subDay()]);
    People::factory()->for($this->workspace)->create(['name' => 'Nova Reyes', 'updated_at' => now()->subHour()]);
    Company::factory()->for($this->workspace)->create(['name' => 'Nova Works', 'updated_at' => now()->subWeek()]);

    expect(($this->names)($search))->toBe(['Nova Reyes', 'Nova Labs', 'Nova Works']);
})->with(['a word' => 'nova', 'no text' => '  ']);

it('keeps the record changed last when the limit cuts the list', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Nova Labs', 'updated_at' => now()->subDay()]);
    Company::factory()->for($this->workspace)->create(['name' => 'Nova Works', 'updated_at' => now()]);

    expect(resolve(SearchRecordsQuery::class)->get($this->user, 'nova', [CrmEntity::Company], 1)->pluck('name')->all())->toBe(['Nova Works']);
});

it('keeps an older exact match when the limit cuts the list', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Nova', 'updated_at' => now()->subYear()]);
    Company::factory()->for($this->workspace)->create(['name' => 'Casa Nova', 'updated_at' => now()]);

    expect(resolve(SearchRecordsQuery::class)->get($this->user, 'nova', [CrmEntity::Company], 1)->pluck('name')->all())->toBe(['Nova']);
});

it('lists an untitled record by its change date when there is no text', function (): void {
    Note::factory()->for($this->workspace)->create(['title' => '', 'updated_at' => now()->subWeek()]);
    Note::factory()->for($this->workspace)->create(['title' => 'Site visit', 'updated_at' => now()]);

    expect(($this->names)(''))->toBe(['Site visit', '']);
});

it('treats wildcards as text and survives long input', function (string $search): void {
    createFindableRecords($this->workspace);

    expect(($this->names)($search))->toBe([]);
})->with(['percent' => '%', 'underscore' => '_', 'backslash' => '\\', 'null byte' => "Hal\0den", 'long' => str_repeat('a', 5000)]);

it('reads the first 255 characters of a search', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => str_repeat('a', 255)]);

    expect(($this->names)(str_repeat('a', 254).'b'))->toBe([])
        ->and(($this->names)(str_repeat('a', 300)))->toHaveCount(1);
});

it('leaves out other workspaces and deleted records', function (): void {
    Company::factory()->for(Workspace::factory()->create())->create(['name' => 'Halden Abroad']);
    Company::factory()->for($this->workspace)->create(['name' => 'Halden Gone'])->delete();
    Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar']);

    expect(($this->names)('Halden'))->toBe(['Halden Solar']);
});

it('ignores an attribute that is switched off', function (): void {
    createFindableRecords($this->workspace);
    WorkspaceCustomAttribute::byCode((string) $this->workspace->getKey(), 'people', 'job_title')->update(['active' => false]);

    expect(($this->names)('Procurement'))->toBe([]);
});

it('never matches the stored form of an encrypted attribute', function (): void {
    $attribute = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'company', 'code' => 'bank_account', 'name' => 'Bank account',
        'type' => CustomAttributeType::TEXT->value, 'sort_order' => 1, 'active' => true, 'settings' => ['encrypted' => true],
    ]);
    Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar'])->saveCustomAttributeValue($attribute, 'DE89370400440532013000');

    $stored = (string) DB::table('custom_attribute_values')->where('custom_attribute_id', $attribute->getKey())->value('text_value');

    expect($stored)->toStartWith('eyJpdiI6')
        ->and(($this->names)('eyJpdiI6'))->toBe([]);
});

it('never matches the stored id of a linked record', function (): void {
    $vendor = Company::factory()->for($this->workspace)->create(['name' => 'Kovra Systems']);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Maya Patel']);
    $field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendor');
    CustomAttributeValue::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'entity_id' => $person->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'json_value' => [$vendor->getKey()],
    ]);

    expect(($this->names)((string) $vendor->getKey()))->toBe(['Kovra Systems']);
});

it('returns nothing to a user the policy denies', function (): void {
    createFindableRecords($this->workspace);
    $this->user->forceFill(['email_verified_at' => null])->save();

    expect(($this->names)('Halden', $this->user->fresh()))->toBe([]);
});
