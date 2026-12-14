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
use Relaticle\Cloud\Enrichment\ProtectLinkedInEdits;

mutates(ProtectLinkedInEdits::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $workspace = $this->user->currentWorkspace;
    Filament::setTenant($workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    config([
        'hq.workspace_id' => $workspace->getKey(),
        'hq.linkedin_live' => true,
        'hq.linkedin_key' => str_repeat('k', 32),
        'hq.treg_token' => 'offline-only',
        'hq.treg_org' => 42,
        'hq.treg_daily_micro' => 100000,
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
        ->assertHasFormErrors(['custom_attributes.linkedin' => __('cloud::enrichment.edit_conflict')])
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
    'disabled' => [['hq.linkedin_live' => false]],
    'another workspace' => [['hq.workspace_id' => 'another-workspace']],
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
