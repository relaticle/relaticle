<?php

declare(strict_types=1);

use App\Listeners\CustomAttributes\LogLinkChangeListener;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Support\ActivityLog\MergedActivityRenderer;
use Filament\Facades\Filament;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(LogLinkChangeListener::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $this->field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);

    $this->person = People::factory()->for($this->workspace)->create(['name' => 'Alice Doe']);
    $this->company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Robotics']);

    $this->entriesFor = function (object $record): array {
        return Activity::query()
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey())
            ->where('event', 'custom_attribute_changes')
            ->get()
            ->map(fn (Activity $activity): array => $activity->properties['custom_attribute_changes'][0])
            ->all();
    };
});

it('writes one timeline entry on each record when a link opens', function (): void {
    $this->person->update(['custom_attributes' => ['vendors' => [$this->company->getKey()]]]);

    $near = ($this->entriesFor)($this->person);
    $far = ($this->entriesFor)($this->company);

    expect($near)->toHaveCount(1)
        ->and($near[0]['label'])->toBe('Vendors')
        ->and($near[0]['new']['label'])->toBe('Acme Robotics')
        ->and($near[0]['old']['value'])->toBeNull()
        ->and($far)->toHaveCount(1)
        ->and($far[0]['label'])->toBe('Vendors (People)')
        ->and($far[0]['new']['label'])->toBe('Alice Doe');
});

it('writes one timeline entry on each record when a link closes', function (): void {
    $this->person->update(['custom_attributes' => ['vendors' => [$this->company->getKey()]]]);
    Activity::withoutGlobalScopes()->delete();

    $this->person->update(['custom_attributes' => ['vendors' => []]]);

    $near = ($this->entriesFor)($this->person);
    $far = ($this->entriesFor)($this->company);

    expect($near)->toHaveCount(1)
        ->and($near[0]['old']['label'])->toBe('Acme Robotics')
        ->and($near[0]['new']['value'])->toBeNull()
        ->and($far)->toHaveCount(1)
        ->and($far[0]['old']['label'])->toBe('Alice Doe');
});

it('credits the link to the user who wrote it', function (): void {
    $this->person->update(['custom_attributes' => ['vendors' => [$this->company->getKey()]]]);

    $activity = Activity::query()->where('event', 'custom_attribute_changes')->firstOrFail();

    expect($activity->causer_id)->toBe($this->user->getKey())
        ->and($activity->workspace_id)->toBe($this->workspace->getKey());
});

it('names each side with its own field when both ends render one', function (): void {
    [$near, $far] = RecordFieldFixture::paired($this->workspace, 'people', 'company', 'employer', 'staff', RelationshipCardinality::ManyToOne);

    $this->person->update(['custom_attributes' => [$near->code => [$this->company->getKey()]]]);

    $personEntries = ($this->entriesFor)($this->person);
    $companyEntries = ($this->entriesFor)($this->company);

    expect($personEntries)->toHaveCount(1)
        ->and($personEntries[0]['label'])->toBe('Employer')
        ->and($companyEntries)->toHaveCount(1)
        ->and($companyEntries[0]['label'])->toBe('Staff');
});

it('reads a moved link as one change from the old record to the new one', function (): void {
    [$employer] = RecordFieldFixture::paired($this->workspace, 'people', 'company', 'employer', 'staff', RelationshipCardinality::ManyToOne);
    $next = Company::factory()->for($this->workspace)->create(['name' => 'Bolt Freight']);
    $this->person->update(['custom_attributes' => [$employer->code => [$this->company->getKey()]]]);
    Activity::withoutGlobalScopes()->delete();

    $this->person->update(['custom_attributes' => [$employer->code => [$next->getKey()]]]);

    $entries = $this->person->timeline()->get();
    $html = (new MergedActivityRenderer)->render($entries->first())->render();

    expect($entries)->toHaveCount(1)
        ->and($html)->not->toContain(__('activity-log::messages.entry.attributes', ['count' => 2]))
        ->toMatch('/Acme Robotics\s*<\/span>.*Bolt Freight/s');
})->mutates(MergedActivityRenderer::class);

it('leaves no second entry from the value observer', function (): void {
    $this->person->update(['custom_attributes' => ['vendors' => [$this->company->getKey()]]]);

    expect(Activity::query()->where('event', 'custom_attribute_changes')->count())->toBe(2);
});
