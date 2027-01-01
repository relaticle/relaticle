<?php

declare(strict_types=1);

use App\Actions\People\UpdatePeople;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Controllers\RecordFormController;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\CreateEnrichedAttributes;
use Relaticle\Enrichment\Actions\RunAutofill;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\EnrichedEdit;
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Relaticle\Enrichment\Jobs\FillEnrichedAttributes;
use Relaticle\Enrichment\Models\Enrichment;

mutates(EnrichedEdit::class, RecordFormController::class);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $workspace = $this->user->currentWorkspace;
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);

    $this->person = People::factory()->recycle([$this->user, $workspace])->create();
    $this->linkedin = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    $this->saved = ['https://www.linkedin.com/in/nora-reyes'];
    $this->draft = ['https://www.linkedin.com/in/nora-r'];
});

it('keeps a newly saved LinkedIn URL when the open form only changes the name', function (): void {
    $form = conflictForm($this->person);

    expect($this->person->customAttributeValues()->where('custom_attribute_id', $this->linkedin->getKey())->exists())->toBeFalse();
    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['linkedin' => $this->saved]]);

    conflictSave($this->person, $form, ['name' => 'Nora Reyes'])->assertOk();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    expect($person->name)->toBe('Nora Reyes')
        ->and($person->getCustomAttributeValue($this->linkedin))->toBe($this->saved);
});

it('protects LinkedIn when editing a person from their company', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->user->currentWorkspace])->create();
    $this->person->update(['company_id' => $company->getKey(), 'custom_attributes' => ['job_title' => 'Director']]);
    $form = conflictForm($this->person, 'companies');
    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['linkedin' => $this->saved]]);

    conflictSave($this->person, $form, ['custom_attributes' => ['job_title' => 'Founder']], 'companies')->assertOk();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    $title = $person->customAttributes()->where('code', 'job_title')->firstOrFail();
    expect($person->getCustomAttributeValue($this->linkedin))->toBe($this->saved)
        ->and($person->getCustomAttributeValue($title))->toBe('Founder');
});

it('holds the entire draft for review when the editor also changed LinkedIn', function (): void {
    $draft = ['name' => 'Nora Reyes', 'custom_attributes' => ['linkedin' => $this->draft]];
    $form = conflictForm($this->person);

    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['linkedin' => $this->saved]]);

    conflictSave($this->person, $form, $draft)->assertJsonValidationErrors(['custom_attributes.linkedin' => __('enrichment::enrichment.edit_conflict')]);

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    expect($person->name)->toBe($this->person->name)
        ->and($person->getCustomAttributeValue($this->linkedin))->toBe($this->saved);

    conflictSave($this->person, $form, ['name' => 'Nora Reyes', 'custom_attributes' => ['linkedin' => []]])->assertOk();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    expect($person->name)->toBe('Nora Reyes')
        ->and($person->getCustomAttributeValue($this->linkedin))->toBe($this->saved);
});

it('leaves ordinary edits alone outside the pilot', function (array $settings): void {
    config($settings);
    $form = conflictForm($this->person);

    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['linkedin' => $this->saved]]);

    conflictSave($this->person, $form, ['custom_attributes' => ['linkedin' => $this->draft]])->assertOk();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    expect($person->getCustomAttributeValue($this->linkedin))->toBe($this->draft);
})->with([
    'disabled' => [['enrichment.live' => false]],
    'no allowance' => [['enrichment.allowance' => 0]],
]);

it('lets a fresh manual edit add, correct and clear the LinkedIn URL', function (): void {
    foreach ([$this->saved, $this->draft, []] as $links) {
        conflictSave($this->person, conflictForm($this->person), ['custom_attributes' => ['linkedin' => $links]])->assertOk();

        $person = $this->person->fresh('customAttributeValues.customAttribute');
        expect($person->getCustomAttributeValue($this->linkedin) ?? [])->toBe($links);
    }
});

it('keeps a field a lookup wrote while the open form changed another one', function (string $target, array $draft, array $write): void {
    Enrichment::factory()->forPerson($this->person)->status(EnrichmentStatus::Applied)->create(['written' => [[
        'target' => $target, 'before' => null, 'after' => 'Founder', 'rule' => 'full_name', 'at' => now()->toIso8601ZuluString(),
    ]]]);
    $form = conflictForm($this->person);

    resolve(UpdatePeople::class)->execute($this->user, $this->person, $write);

    conflictSave($this->person, $form, $draft)->assertOk();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    $title = $person->customAttributes()->where('code', 'job_title')->firstOrFail();
    expect($target === 'name' ? $person->name : $person->getCustomAttributeValue($title))->toBe('Nora Reyes');
})->with([
    'job title' => ['job_title', ['name' => 'Ella Stone'], ['custom_attributes' => ['job_title' => 'Nora Reyes']]],
    'name' => ['name', ['custom_attributes' => ['job_title' => 'Advisor']], ['name' => 'Nora Reyes']],
]);

it('holds the draft when the editor also changed a field the lookup wrote', function (): void {
    Enrichment::factory()->forPerson($this->person)->status(EnrichmentStatus::Applied)->create(['written' => [[
        'target' => 'job_title', 'before' => null, 'after' => 'Founder', 'rule' => 'full_name', 'at' => now()->toIso8601ZuluString(),
    ]]]);
    $form = conflictForm($this->person);

    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['job_title' => 'Founder']]);

    conflictSave($this->person, $form, ['custom_attributes' => ['job_title' => 'Advisor']])->assertJsonValidationErrors(['custom_attributes.job_title' => __('enrichment::enrichment.edit_conflict')]);

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    $title = $person->customAttributes()->where('code', 'job_title')->firstOrFail();
    expect($person->getCustomAttributeValue($title))->toBe('Founder');
});

it('keeps a value a lookup wrote after the form opened', function (string $target, array $draft): void {
    $form = conflictForm($this->person);

    $company = Company::factory()->recycle([$this->user, $this->user->currentWorkspace])->create();
    $value = match ($target) {
        'job_title' => 'Founder',
        'name' => 'Nora Reyes',
        'company' => $company->getKey(),
    };
    resolve(UpdatePeople::class)->execute($this->user, $this->person, match ($target) {
        'job_title' => ['custom_attributes' => ['job_title' => $value]],
        'name' => ['name' => $value],
        'company' => ['company_id' => $value],
    });
    Enrichment::factory()->forPerson($this->person)->status(EnrichmentStatus::Applied)->create(['written' => [[
        'target' => $target, 'before' => null, 'after' => $value, 'rule' => 'full_name', 'at' => now()->toIso8601ZuluString(),
    ]]]);

    conflictSave($this->person, $form, $draft)->assertOk();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    $title = $person->customAttributes()->where('code', 'job_title')->firstOrFail();
    expect(match ($target) {
        'job_title' => $person->getCustomAttributeValue($title),
        'name' => $person->name,
        'company' => $person->company_id,
    })->toBe($value);
})->with([
    'job title' => ['job_title', ['name' => 'Ella Stone']],
    'name' => ['name', ['custom_attributes' => ['job_title' => 'Advisor']]],
    'company' => ['company', ['name' => 'Ella Stone']],
]);

it('keeps an enriched value filled while an edit form was open', function (): void {
    $workspace = $this->user->currentWorkspace;
    TenantContextService::setTenantId($workspace->getKey());
    resolve(CreateEnrichedAttributes::class)->execute($workspace);
    $description = enrichedAttribute($workspace, 'people', 'description');
    $form = conflictForm($this->person);

    storedProfile($this->person, ['headline' => 'Head of Growth']);
    dispatch_sync(new FillEnrichedAttributes($workspace->id));
    expect(mappedValue($this->person, $description))->toBe('Head of Growth');

    conflictSave($this->person, $form, ['name' => 'Nora R. Reyes'])->assertOk();

    expect($this->person->fresh()->name)->toBe('Nora R. Reyes')
        ->and(mappedValue($this->person, $description))->toBe('Head of Growth');
});

it('keeps an enriched value filled while the form was open after the allowance ran out', function (): void {
    $workspace = $this->user->currentWorkspace;
    TenantContextService::setTenantId($workspace->getKey());
    resolve(CreateEnrichedAttributes::class)->execute($workspace);
    $description = enrichedAttribute($workspace, 'people', 'description');
    config(['enrichment.allowance' => 0]);
    $form = conflictForm($this->person);

    storedProfile($this->person, ['headline' => 'Head of Growth']);
    dispatch_sync(new FillEnrichedAttributes($workspace->id));
    expect(mappedValue($this->person, $description))->toBe('Head of Growth');

    conflictSave($this->person, $form, ['name' => 'Ella Stone'])->assertOk();

    expect($this->person->fresh()->name)->toBe('Ella Stone')
        ->and(mappedValue($this->person, $description))->toBe('Head of Growth');
});

it('keeps an autofilled value filled while an edit form was open', function (): void {
    $workspace = $this->user->currentWorkspace;
    TenantContextService::setTenantId($workspace->getKey());
    $summary = mappingAttribute($workspace, 'people', 'Summary', 'text');
    $summary->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => [
        'enabled' => true, 'type' => AutofillType::Summarize->value, 'prompt' => 'Summarize this person.',
    ]])]);

    $form = conflictForm($this->person);

    AutofillAgent::fake([['value' => 'Solar advisor', 'confidence' => 0.9, 'reasoning' => 'From bio', 'sources' => []]]);
    resolve(RunAutofill::class)->execute($this->user, $summary, [$this->person->getKey()]);
    expect(mappedValue($this->person, $summary))->toBe('Solar advisor');

    conflictSave($this->person, $form, ['name' => 'Nora R. Reyes'])->assertOk();

    expect($this->person->fresh()->name)->toBe('Nora R. Reyes')
        ->and(mappedValue($this->person, $summary))->toBe('Solar advisor');
});

/**
 * @return array<string, mixed>
 */
function conflictForm(People $person, string $records = 'people'): array
{
    return test()->getJson(route('app.records.forms.edit', ['workspace' => $person->workspace, 'records' => $records, 'entity' => 'people', 'record' => $person]))->assertOk()->json();
}

/**
 * @param  array<string, mixed>  $form
 * @param  array<string, mixed>  $draft
 */
function conflictSave(People $person, array $form, array $draft, string $records = 'people'): TestResponse
{
    return test()->putJson(route('app.records.forms.update', ['workspace' => $person->workspace, 'records' => $records, 'entity' => 'people', 'record' => $person]), [
        ...$form['values'],
        ...$draft,
        'custom_attributes' => [...$form['values']['custom_attributes'], ...$draft['custom_attributes'] ?? []],
        'originals' => $form['originals'],
    ]);
}
