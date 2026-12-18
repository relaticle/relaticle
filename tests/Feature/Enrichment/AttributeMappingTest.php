<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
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
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\CustomAttribute\UpdateCustomAttributeTool;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\AddEnrichedAttribute;
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Actions\RemoveEnrichedData;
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
use Relaticle\Enrichment\ProtectEnrichedEdits;

mutates(
    AddEnrichedAttribute::class,
    AutofillFormSection::class,
    AutofillSetting::class,
    CustomAttributeSettingsSchema::class,
    EnrichmentPage::class,
    FillMappedAttribute::class,
    FillMappedAttributes::class,
    LookUpEnrichment::class,
    ProtectEnrichedEdits::class,
    RemoveEnrichedData::class,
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

    $conversation = mappingConversation($this->user);
    $refusal = json_decode(mappingTool($conversation)->handle(new Request(['records' => [[
        'entity_type' => 'company', 'code' => $size->code, 'settings' => ['autofill' => ['mode' => 'enrichment', 'field' => 'employee_range']],
    ]]])), true);

    expect($refusal['error'] ?? '')->toContain('industry')
        ->and(PendingAction::query()->where('conversation_id', $conversation)->exists())->toBeFalse()
        ->and(AutofillSetting::fromAdditional($size->fresh()->settings->additional)->stored())->toBe(['mode' => 'off']);
});

it('sets the source through Rela and refuses it without an allowance', function (): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $conversation = mappingConversation($this->user);
    $propose = fn (array $autofill): array => json_decode(mappingTool($conversation)->handle(new Request(['records' => [[
        'entity_type' => 'people', 'code' => $headline->code, 'settings' => ['autofill' => $autofill],
    ]]])), true);
    $approve = fn (): mixed => resolve(PendingActionService::class)->approve(
        PendingAction::query()->where('conversation_id', $conversation)->where('status', PendingActionStatus::Pending)->sole(),
        $this->user,
    );

    expect($propose(['mode' => 'enrichment', 'field' => 'headline'])['type'])->toBe('pending_action');
    $approve();

    expect($headline->fresh()->settings->additional['autofill'])->toBe(['mode' => 'enrichment', 'field' => 'headline'])
        ->and(CustomAttributeSettingsSchema::current($headline->fresh())['autofill'])->toBe(['mode' => 'enrichment', 'field' => 'headline']);

    config(['enrichment.allowance' => 0]);

    expect($propose(['mode' => 'enrichment', 'field' => 'about'])['error'] ?? '')->toContain('autofill')
        ->and(CustomAttributeSettingsSchema::current($headline->fresh())['autofill'])->toBe(['mode' => 'enrichment', 'field' => 'headline'])
        ->and($propose(['mode' => 'off'])['type'] ?? null)->toBe('pending_action');
    $approve();

    expect($headline->fresh()->settings->additional['autofill'])->toBe(['mode' => 'off'])
        ->and($propose(['mode' => 'off', 'field' => 'headline'])['type'] ?? null)->toBe('pending_action');
    $approve();

    expect($headline->fresh()->settings->additional['autofill'])->toBe(['mode' => 'off']);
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

it('fills a full start date from the stored profile', function (): void {
    $started = mappingAttribute($this->workspace, 'people', 'Started', 'date');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($person, ['job_start_date' => '2021-03-17']);

    mapAttribute($started, 'job_start_date');

    expect(mappedValue($person, $started)?->toDateString())->toBe('2021-03-17')
        ->and(mappedSource($person, $started))->toBe(WriteSource::Enrichment);
});

it('undoes a mapped start date when enriched data is removed', function (): void {
    $started = mappingAttribute($this->workspace, 'people', 'Started', 'date');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($person, ['job_start_date' => '2021-03']);
    mapAttribute($started, 'job_start_date');
    expect(mappedValue($person, $started)?->toDateString())->toBe('2021-03-01');

    removeEnrichedOnPage($person)->assertNotified(__('enrichment::enrichment.remove.removed'));

    expect(mappedValue($person, $started))->toBeNull();
});

it('keeps an approved review when a mapped value clashes with a concurrent write', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'nora@example.test');
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    mapAttribute($headline, 'headline');
    linkedInMatch($this->http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => 'Head of Growth']);
    CustomAttributeValue::creating(static function (CustomAttributeValue $value) use ($headline): void {
        if ($value->custom_attribute_id === $headline->id && filled($value->getAttribute('text_value'))) {
            DB::table($value->getTable())->insert([...$value->getAttributes(), 'id' => (string) Str::ulid()]);
        }
    });
    enrichmentOverApi($this->user);
    $id = $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$person->id]])->json('data.0.id');
    $candidate = $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertJsonPath('data.0.status', 'review')->json('data.0.candidates.0.id');

    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id, 'candidate_id' => $candidate, 'fields' => ['name']]]])
        ->assertOk()
        ->assertJsonPath('data.0.error', null);

    expect($person->fresh()->name)->toBe('Nora Reyes')
        ->and(mappedValue($person, $headline))->toBeNull()
        ->and(writtenTargets($person))->toBe(['name']);
});

it('fills again only when the mapping itself changes', function (): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    mapAttribute($headline, 'headline');
    Queue::fake([FillMappedAttribute::class]);

    mappingForm($headline)
        ->fillForm(['settings.unique_per_entity_type' => true])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($headline->fresh()->settings->unique_per_entity_type)->toBeTrue();
    Queue::assertNotPushed(FillMappedAttribute::class);

    mapAttribute($headline, 'about');
    Queue::assertPushed(FillMappedAttribute::class, 1);

    $conversation = mappingConversation($this->user);
    foreach ([false, true] as $active) {
        mappingTool($conversation)->handle(new Request(['records' => [['entity_type' => 'people', 'code' => $headline->code, 'active' => $active]]]));
        resolve(PendingActionService::class)->approve(
            PendingAction::query()->where('conversation_id', $conversation)->where('status', PendingActionStatus::Pending)->sole(),
            $this->user,
        );
        expect($headline->fresh()->active)->toBe($active);
    }

    Queue::assertPushed(FillMappedAttribute::class, 2);
});

it('keeps a mapped value filled while an edit form was open', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $form = livewire(ViewPeople::class, ['record' => $person->getKey()])
        ->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'))
        ->fillForm(['name' => 'Nora R. Reyes']);

    storedProfile($person, ['headline' => 'Head of Growth']);
    mapAttribute($headline, 'headline');
    expect(mappedValue($person, $headline))->toBe('Head of Growth');

    $form->callMountedAction()->assertHasNoFormErrors();

    expect($person->fresh()->name)->toBe('Nora R. Reyes')
        ->and(mappedValue($person, $headline))->toBe('Head of Growth');
});

it('saves a member edit to a mapped date', function (?string $date): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $started = mappingAttribute($this->workspace, 'people', 'Started', 'date');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($person, ['job_start_date' => '2021-03']);
    mapAttribute($started, 'job_start_date');
    expect(mappedValue($person, $started)?->toDateString())->toBe('2021-03-01');

    livewire(ViewPeople::class, ['record' => $person->getKey()])
        ->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'))
        ->fillForm(['custom_attributes.started' => $date])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(mappedValue($person, $started)?->toDateString())->toBe($date);
})->with([
    'changed' => ['2022-05-01'],
    'cleared' => [null],
]);

it('saves a member edit to a mapped text value', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($person, ['headline' => 'Head of Growth']);
    mapAttribute($headline, 'headline');
    expect(mappedValue($person, $headline))->toBe('Head of Growth');

    livewire(ViewPeople::class, ['record' => $person->getKey()])
        ->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'))
        ->fillForm(['custom_attributes.headline' => 'Growth lead, EMEA'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(mappedValue($person, $headline))->toBe('Growth lead, EMEA');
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

it('refuses to add an attribute once the allowance is spent', function (): void {
    $page = livewire(EnrichmentPage::class)->set('kind', EnrichmentKind::CompaniesProfile->value);
    config(['enrichment.allowance' => 0]);

    $page->call('mountAction', 'addAttribute', ['field' => 'industry'])->assertForbidden();

    expect(CustomAttribute::query()->where('entity_type', 'company')->where('name', __('enrichment::enrichment.fields.industry'))->exists())->toBeFalse();
});

it('writes nothing after a mapping is switched off or its attribute deleted', function (Closure $retire): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $city = mappingAttribute($this->workspace, 'people', 'Home city', 'text');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($person, ['headline' => 'Head of Growth', 'city' => 'Lisbon']);
    Queue::fake([FillMappedAttribute::class]);
    mapAttribute($city, 'city');
    mapAttribute($headline, 'headline');
    $waiting = Queue::pushed(FillMappedAttribute::class)->last();

    $retire($headline);

    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): mixed => app()->call([$waiting, 'handle']));

    expect(DB::table('custom_attribute_values')->where('entity_id', $person->id)->whereIn('text_value', ['Head of Growth', 'Lisbon'])->exists())->toBeFalse()
        ->and(writtenTargets($person))->toBe([]);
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
