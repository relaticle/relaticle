<?php

declare(strict_types=1);

use App\Actions\People\UpdatePeople;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\CompanyResource\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\CreateEnrichedAttributes;
use Relaticle\Enrichment\Actions\RunAutofill;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Relaticle\Enrichment\Jobs\FillEnrichedAttributes;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\ProtectEnrichedEdits;

mutates(ProtectEnrichedEdits::class);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $workspace = $this->user->currentWorkspace;
    Filament::setTenant($workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);

    $this->person = People::factory()->recycle([$this->user, $workspace])->create();
    $this->linkedin = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    $this->edit = TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist');
    $this->saved = ['https://www.linkedin.com/in/nora-reyes'];
    $this->draft = ['https://www.linkedin.com/in/nora-r'];
});

it('keeps a newly saved LinkedIn URL when the open form only changes the name', function (): void {
    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm(['name' => 'Nora Reyes']);

    expect($form->instance()->getMountedAction()->hasDatabaseTransactions())->toBeTrue();
    expect($this->person->customAttributeValues()->where('custom_attribute_id', $this->linkedin->getKey())->exists())->toBeFalse();
    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['linkedin' => $this->saved]]);

    $form->callMountedAction()->assertHasNoFormErrors();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    expect($person->name)->toBe('Nora Reyes')
        ->and($person->getCustomAttributeValue($this->linkedin))->toBe($this->saved);
});

it('protects LinkedIn when editing a person from their company', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->user->currentWorkspace])->create();
    $this->person->update(['company_id' => $company->getKey(), 'custom_attributes' => ['job_title' => 'Director']]);
    $form = livewire(PeopleRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->mountAction(TestAction::make('edit')->table($this->person))
        ->fillForm(['custom_attributes' => ['job_title' => 'Founder']]);

    expect($form->instance()->getMountedAction()->hasDatabaseTransactions())->toBeTrue();
    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['linkedin' => $this->saved]]);

    $form->callMountedAction()->assertHasNoFormErrors();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    $title = $person->customAttributes()->where('code', 'job_title')->firstOrFail();
    expect($person->getCustomAttributeValue($this->linkedin))->toBe($this->saved)
        ->and($person->getCustomAttributeValue($title))->toBe('Founder');
});

it('holds the entire draft for review when the editor also changed LinkedIn', function (): void {
    $draft = ['name' => 'Nora Reyes', 'custom_attributes' => ['linkedin' => $this->draft]];
    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm($draft);

    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['linkedin' => $this->saved]]);

    $form->callMountedAction()
        ->assertHasFormErrors(['custom_attributes.linkedin' => __('enrichment::enrichment.edit_conflict')])
        ->assertActionMounted($this->edit)
        ->assertSchemaStateSet(['name' => 'Nora Reyes', 'custom_attributes.linkedin' => $this->draft]);

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    expect($person->name)->toBe($this->person->name)
        ->and($person->getCustomAttributeValue($this->linkedin))->toBe($this->saved);

    $form->fillForm(['custom_attributes' => ['linkedin' => []]])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    expect($person->name)->toBe('Nora Reyes')
        ->and($person->getCustomAttributeValue($this->linkedin))->toBe($this->saved);
});

it('leaves ordinary edits alone outside the pilot', function (array $settings): void {
    config($settings);
    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm(['custom_attributes' => ['linkedin' => $this->draft]]);

    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['linkedin' => $this->saved]]);

    $form->callMountedAction()->assertHasNoFormErrors();

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    expect($person->getCustomAttributeValue($this->linkedin))->toBe($this->draft);
})->with([
    'disabled' => [['enrichment.live' => false]],
    'no allowance' => [['enrichment.allowance' => 0]],
]);

it('lets a fresh manual edit add, correct and clear the LinkedIn URL', function (): void {
    foreach ([$this->saved, $this->draft, []] as $links) {
        livewire(ViewPeople::class, ['record' => $this->person->getKey()])
            ->callAction($this->edit, data: ['custom_attributes' => ['linkedin' => $links]])
            ->assertHasNoFormErrors();

        $person = $this->person->fresh('customAttributeValues.customAttribute');
        expect($person->getCustomAttributeValue($this->linkedin) ?? [])->toBe($links);
    }
});

it('keeps a field a lookup wrote while the open form changed another one', function (string $target, array $draft, array $write): void {
    Enrichment::factory()->forPerson($this->person)->status(EnrichmentStatus::Applied)->create(['written' => [[
        'target' => $target, 'before' => null, 'after' => 'Founder', 'rule' => 'full_name', 'at' => now()->toIso8601ZuluString(),
    ]]]);
    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm($draft);

    resolve(UpdatePeople::class)->execute($this->user, $this->person, $write);

    $form->callMountedAction()->assertHasNoFormErrors();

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
    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm(['custom_attributes' => ['job_title' => 'Advisor']]);

    resolve(UpdatePeople::class)->execute($this->user, $this->person, ['custom_attributes' => ['job_title' => 'Founder']]);

    $form->callMountedAction()
        ->assertHasFormErrors(['custom_attributes.job_title' => __('enrichment::enrichment.edit_conflict')])
        ->assertActionMounted($this->edit);

    $person = $this->person->fresh('customAttributeValues.customAttribute');
    $title = $person->customAttributes()->where('code', 'job_title')->firstOrFail();
    expect($person->getCustomAttributeValue($title))->toBe('Founder');
});

it('keeps a value a lookup wrote after the form opened', function (string $target, array $draft): void {
    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm($draft);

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

    $form->callMountedAction()->assertHasNoFormErrors();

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
    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm(['name' => 'Nora R. Reyes']);

    storedProfile($this->person, ['headline' => 'Head of Growth']);
    dispatch_sync(new FillEnrichedAttributes($workspace->id));
    expect(mappedValue($this->person, $description))->toBe('Head of Growth');

    $form->callMountedAction()->assertHasNoFormErrors();

    expect($this->person->fresh()->name)->toBe('Nora R. Reyes')
        ->and(mappedValue($this->person, $description))->toBe('Head of Growth');
});

it('keeps an enriched value filled while the form was open after the allowance ran out', function (): void {
    $workspace = $this->user->currentWorkspace;
    TenantContextService::setTenantId($workspace->getKey());
    resolve(CreateEnrichedAttributes::class)->execute($workspace);
    $description = enrichedAttribute($workspace, 'people', 'description');
    config(['enrichment.allowance' => 0]);
    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm(['name' => 'Ella Stone']);

    storedProfile($this->person, ['headline' => 'Head of Growth']);
    dispatch_sync(new FillEnrichedAttributes($workspace->id));
    expect(mappedValue($this->person, $description))->toBe('Head of Growth');

    $form->callMountedAction()->assertHasNoFormErrors();

    expect($this->person->fresh()->name)->toBe('Ella Stone')
        ->and(mappedValue($this->person, $description))->toBe('Head of Growth');
});

it('keeps an AI-autofilled value filled while an edit form was open', function (): void {
    $workspace = $this->user->currentWorkspace;
    TenantContextService::setTenantId($workspace->getKey());
    $summary = mappingAttribute($workspace, 'people', 'Summary', 'text');
    $summary->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => [
        'enabled' => true, 'type' => AutofillType::Summarize->value, 'prompt' => 'Summarize this person.',
    ]])]);

    $form = livewire(ViewPeople::class, ['record' => $this->person->getKey()])
        ->mountAction($this->edit)
        ->fillForm(['name' => 'Nora R. Reyes']);

    AutofillAgent::fake([['value' => 'Solar advisor', 'confidence' => 0.9, 'reasoning' => 'From bio', 'sources' => []]]);
    resolve(RunAutofill::class)->execute($this->user, $summary, [$this->person->getKey()]);
    expect(mappedValue($this->person, $summary))->toBe('Solar advisor');

    $form->callMountedAction()->assertHasNoFormErrors();

    expect($this->person->fresh()->name)->toBe('Nora R. Reyes')
        ->and(mappedValue($this->person, $summary))->toBe('Solar advisor');
});
