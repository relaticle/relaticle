<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributeMerger;
use App\Support\CustomAttributeSettingsSchema;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\CustomAttribute\UpdateCustomAttributeTool;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\AddEnrichedAttribute;
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\EmployeeRange;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\AutofillFormSection;
use Relaticle\Enrichment\Filament\Pages\EnrichmentPage;
use Relaticle\Enrichment\Jobs\FillMappedAttribute;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Models\Enrichment;

mutates(
    AddEnrichedAttribute::class,
    AutofillFormSection::class,
    AutofillSetting::class,
    CustomAttributeSettingsSchema::class,
    EnrichmentPage::class,
    FillMappedAttribute::class,
    FillMappedAttributes::class,
    LookUpEnrichment::class,
);

beforeEach(function (): void {
    Http::fake();
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    $this->http = linkedinGateway();
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('offers From enrichment only with an allowance', function (): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');

    mappingForm($headline)
        ->assertFormFieldVisible('settings.additional.autofill.mode')
        ->assertFormFieldExists('settings.additional.autofill.mode', fn (Radio $mode): bool => array_key_exists('enrichment', $mode->getOptions()));
    livewire(EnrichmentPage::class)->assertSee(__('enrichment::enrichment.page.fields'));

    config(['enrichment.allowance' => 0]);

    mappingForm($headline)->assertFormFieldHidden('settings.additional.autofill.mode');
    livewire(EnrichmentPage::class)->assertForbidden();
});

it('refuses a field the attribute type cannot hold', function (): void {
    $size = mappingAttribute($this->workspace, 'company', 'Size', 'text');

    mappingForm($size)
        ->fillForm(['settings.additional.autofill.mode' => 'enrichment', 'settings.additional.autofill.field' => 'employee_range'])
        ->callMountedAction()
        ->assertHasFormErrors(['settings.additional.autofill.field']);

    expect(AutofillSetting::fromAdditional($size->fresh()->settings->additional)->stored())->toBe(['mode' => 'off']);
});

it('sets the source through Rela and refuses it without an allowance', function (): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $conversation = mappingConversation($this->user);
    $propose = fn (): array => json_decode(mappingTool($conversation)->handle(new Request(['records' => [[
        'entity_type' => 'people', 'code' => $headline->code, 'settings' => ['autofill' => ['mode' => 'enrichment', 'field' => 'headline']],
    ]]])), true);

    expect($propose()['type'])->toBe('pending_action');
    resolve(PendingActionService::class)->approve(PendingAction::query()->where('conversation_id', $conversation)->sole(), $this->user);

    expect($headline->fresh()->settings->additional['autofill'])->toBe(['mode' => 'enrichment', 'field' => 'headline'])
        ->and(CustomAttributeSettingsSchema::current($headline->fresh())['autofill'])->toBe(['mode' => 'enrichment', 'field' => 'headline']);

    config(['enrichment.allowance' => 0]);

    expect($propose()['error'] ?? '')->toContain('autofill')
        ->and(CustomAttributeSettingsSchema::current($headline->fresh()))->not->toHaveKey('autofill');
});

it('fills a mapped attribute once and stamps it', function (): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $started = mappingAttribute($this->workspace, 'people', 'Started', 'date');
    mapAttribute($headline, 'headline');
    mapAttribute($started, 'job_start_date');
    linkedInMatch($this->http->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => 'Head of Growth',
        'currentPosition' => [['position' => 'Founder', 'startDate' => ['year' => 2021, 'month' => 3]]],
    ]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');

    enrichOnPage($person);

    expect(mappedValue($person, $headline))->toBe('Head of Growth')
        ->and(mappedSource($person, $headline))->toBe(WriteSource::Enrichment)
        ->and((string) mappedValue($person, $started))->toStartWith('2021-03-01')
        ->and(array_count_values(writtenTargets($person))[$headline->code])->toBe(1);
});

it('never overwrites a typed value and never refills a cleared one', function (): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $city = mappingAttribute($this->workspace, 'people', 'Home city', 'text');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    mappingWrite($person, [$headline->code => 'Typed headline']);
    storedProfile($person, ['headline' => 'Head of Growth', 'city' => 'Lisbon']);

    mapAttribute($headline, 'headline');
    mapAttribute($city, 'city');

    expect(mappedValue($person, $headline))->toBe('Typed headline')
        ->and(mappedSource($person, $headline))->toBe(WriteSource::User)
        ->and(mappedValue($person, $city))->toBe('Lisbon');

    mappingWrite($person, [$city->code => null]);
    dispatch_sync(new FillMappedAttribute($city->id, $this->workspace->id));

    expect(mappedValue($person, $city))->toBeNull()
        ->and(mappedValue($person, $headline))->toBe('Typed headline');
});

it('fills a mapping added later from the stored profile without a call', function (): void {
    $industry = mappingAttribute($this->workspace, 'company', 'Sector', 'text');
    $country = mappingAttribute($this->workspace, 'company', 'Head office', 'text');
    $company = resolve(CurrentWorkspace::class)->within($this->workspace, fn (): Company => Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch']));
    storedProfile($company, ['industry' => 'Software', 'country' => 'United States']);

    mapAttribute($industry, 'industry');
    mapAttribute($country, 'country');

    expect(mappedValue($company, $industry))->toBe('Software')
        ->and(mappedValue($company, $country))->toBe('United States')
        ->and(mappedSource($company, $industry))->toBe(WriteSource::Enrichment)
        ->and($this->http->recorded())->toBeEmpty();
});

it('adds a matching attribute in one click', function (): void {
    $company = resolve(CurrentWorkspace::class)->within($this->workspace, fn (): Company => Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch']));
    storedProfile($company, ['employee_range' => '11-50']);

    livewire(EnrichmentPage::class)
        ->set('kind', EnrichmentKind::CompaniesProfile->value)
        ->assertSee(__('enrichment::enrichment.page.fields'))
        ->callAction('addAttribute', arguments: ['field' => 'employee_range'])
        ->assertNotified(__('enrichment::enrichment.page.attribute_added', ['name' => __('enrichment::enrichment.fields.employee_range')]));

    $range = CustomAttribute::query()->where('entity_type', 'company')->where('name', __('enrichment::enrichment.fields.employee_range'))->sole();
    expect($range->type)->toBe('select')
        ->and($range->options->pluck('name')->all())->toBe(array_column(EmployeeRange::cases(), 'value'))
        ->and(AutofillSetting::fromAdditional($range->settings->additional)->stored())->toBe(['mode' => 'enrichment', 'field' => 'employee_range'])
        ->and(mappedValue($company, $range))->toBe($range->options->firstWhere('name', '11-50')->id);

    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    livewire(EnrichmentPage::class)
        ->set('kind', EnrichmentKind::CompaniesProfile->value)
        ->assertDontSee(__('enrichment::enrichment.page.fields'))
        ->assertActionHidden(TestAction::make('addAttribute')->arguments(['field' => 'industry']));
});

it('writes nothing after a mapping is switched off or its attribute deleted', function (Closure $retire): void {
    Queue::fake([LookUpEnrichment::class, FillMappedAttribute::class]);
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    mapAttribute($headline, 'headline');
    linkedInMatch($this->http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => 'Head of Growth']);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    enrichOnPage($person);
    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Queued);

    $retire($headline);

    foreach ([...Queue::pushed(FillMappedAttribute::class), ...Queue::pushed(LookUpEnrichment::class)] as $job) {
        resolve(CurrentWorkspace::class)->within($this->workspace, fn (): mixed => app()->call([$job, 'handle']));
    }

    expect(enrichmentRow($person)->profile['headline'] ?? null)->toBe('Head of Growth')
        ->and(DB::table('custom_attribute_values')->where('custom_attribute_id', $headline->id)->whereNotNull('string_value')->exists())->toBeFalse()
        ->and(writtenTargets($person))->not->toContain($headline->code);
    Exceptions::assertNothingReported();
})->with([
    'switched off' => [fn (CustomAttribute $attribute): Testable => mappingForm($attribute)
        ->fillForm(['settings.additional.autofill.mode' => 'off'])
        ->callMountedAction()
        ->assertHasNoFormErrors()],
    'deleted' => [fn (CustomAttribute $attribute): Testable => livewire('manage-fields-table', ['entityType' => $attribute->entity_type])
        ->callAction('deleteField', arguments: ['fieldId' => $attribute->id])],
]);

function mappingAttribute(Model $workspace, string $entity, string $name, string $type): CustomAttribute
{
    return CustomAttribute::factory()->create([
        'tenant_id' => $workspace->getKey(), 'entity_type' => $entity, 'name' => $name, 'code' => str($name)->snake()->toString(),
        'type' => $type, 'active' => true, 'system_defined' => false,
    ]);
}

function mappingForm(CustomAttribute $attribute): Testable
{
    return livewire('manage-fields-table', ['entityType' => $attribute->entity_type])
        ->mountAction('editField', ['fieldId' => $attribute->id]);
}

function mapAttribute(CustomAttribute $attribute, string $field): void
{
    mappingForm($attribute)
        ->fillForm(['settings.additional.autofill.mode' => 'enrichment', 'settings.additional.autofill.field' => $field])
        ->callMountedAction()
        ->assertHasNoFormErrors();
}

function storedProfile(People|Company $record, array $fields): Enrichment
{
    $kind = EnrichmentKind::lookingUp($record);

    return Enrichment::factory()->create([
        'workspace_id' => $record->workspace_id, 'record_type' => $record->getMorphClass(), 'record_id' => $record->getKey(),
        'kind' => $kind, 'status' => EnrichmentStatus::Applied, 'looked_up_at' => now(),
        'profile' => EnrichmentField::stored($kind, $fields),
    ]);
}

function mappingWrite(People $person, array $values): void
{
    resolve(CurrentWorkspace::class)->within($person->workspace_id, function () use ($person, $values): bool {
        $fresh = $person->fresh();

        return $fresh->update(CustomAttributeMerger::merge($fresh, ['custom_attributes' => $values]));
    });
}

function mappedValue(People|Company $record, CustomAttribute $attribute): mixed
{
    return $record->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($attribute->fresh());
}

function mappedSource(People|Company $record, CustomAttribute $attribute): ?WriteSource
{
    return $record->fresh()->customAttributeValues()->where('custom_attribute_id', $attribute->id)->first()?->source;
}

function mappingConversation(User $user): string
{
    $id = (string) str()->uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $id, 'participant_type' => 'user', 'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->current_workspace_id, 'title' => '', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

function mappingTool(string $conversation): UpdateCustomAttributeTool
{
    $tool = resolve(UpdateCustomAttributeTool::class);
    $tool->setConversationId($conversation);

    return $tool;
}
