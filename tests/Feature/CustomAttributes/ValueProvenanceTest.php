<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\User;
use Filament\Facades\Filament;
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
