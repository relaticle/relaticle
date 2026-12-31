<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Models\Concerns\UsesCustomAttributes;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(UsesCustomAttributes::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    foreach (['lead_source' => 'Lead source', 'segment' => 'Segment'] as $code => $name) {
        CustomAttribute::query()->create([
            'tenant_id' => $this->workspace->getKey(),
            'entity_type' => 'company',
            'code' => $code,
            'name' => $name,
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
        ]);
    }

    $this->company = Company::factory()->for($this->workspace)->create();
});

function storedValue(Company $company, string $code): CustomAttributeValue
{
    return CustomAttributeValue::query()
        ->where('entity_id', $company->getKey())
        ->whereRelation('customAttribute', 'code', $code)
        ->sole();
}

it('keeps the provenance of a value the save left unchanged', function (): void {
    $this->travelTo('2026-11-13 10:00:00');

    CustomAttributes::writing(WriteSource::Ai, fn () => $this->company->saveCustomAttributes(['lead_source' => 'referral', 'segment' => 'smb']));

    $this->travelTo('2026-11-13 11:00:00');

    $this->company->saveCustomAttributes(['lead_source' => 'referral', 'segment' => 'enterprise']);

    $untouched = storedValue($this->company, 'lead_source');
    $edited = storedValue($this->company, 'segment');

    expect($untouched->source)->toBe(WriteSource::Ai)
        ->and($untouched->updated_at->toDateTimeString())->toBe('2026-11-13 10:00:00')
        ->and($edited->source)->toBe(WriteSource::User)
        ->and($edited->updated_at->toDateTimeString())->toBe('2026-11-13 11:00:00');
});

it('writes no value row when a save repeats the stored values', function (): void {
    $this->travelTo('2026-11-13 10:00:00');

    $this->company->saveCustomAttributes(['lead_source' => 'referral', 'segment' => 'smb']);

    $this->travelTo('2026-11-13 11:00:00');

    DB::enableQueryLog();

    $this->company->saveCustomAttributes(['lead_source' => 'referral', 'segment' => 'smb']);

    $valueWrites = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_starts_with($sql, 'update "custom_attribute_values"') || str_contains($sql, 'for update'));

    expect($valueWrites)->toBeEmpty();
});

/**
 * @return Collection<int, string>
 */
function companyRowQueriesDuring(Closure $save): Collection
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $save();

    return collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_starts_with($sql, 'select * from "companies"'))->values();
}

it('does not query a new record again for each value it saves', function (): void {
    $queries = companyRowQueriesDuring(fn (): Company => Company::query()->create([
        'name' => 'Acme',
        'custom_attributes' => ['lead_source' => 'referral', 'segment' => 'smb'],
    ]));

    expect($queries->count())->toBeLessThanOrEqual(1)
        ->and($queries->filter(fn (string $sql): bool => str_contains($sql, 'for update')))->toBeEmpty();
});

it('locks the record for the next value after a save that failed, and drops the values of that save', function (): void {
    $segment = $this->company->customAttributes()->where('code', 'segment')->sole();
    Company::updated(fn () => throw new RuntimeException('listener failed'));

    expect(fn () => $this->company->update(['name' => 'Renamed', 'custom_attributes' => ['lead_source' => 'referral']]))
        ->toThrow(RuntimeException::class);

    $queries = companyRowQueriesDuring(fn () => $this->company->saveCustomAttributeValue($segment, 'smb'));

    expect($queries)->toHaveCount(1)
        ->and($queries->first())->toContain('for update');

    $this->company->refresh()->save();

    expect(CustomAttributeValue::query()->where('entity_id', $this->company->getKey())->whereRelation('customAttribute', 'code', 'lead_source')->exists())->toBeFalse();
});

it('locks the record once in each save that changes only its values', function (): void {
    foreach (['smb', 'enterprise'] as $segment) {
        $queries = companyRowQueriesDuring(fn (): bool => $this->company->update([
            'custom_attributes' => ['lead_source' => "from {$segment}", 'segment' => $segment],
        ]));

        expect($queries)->toHaveCount(1)
            ->and($queries->first())->toContain('for update');
    }
});
