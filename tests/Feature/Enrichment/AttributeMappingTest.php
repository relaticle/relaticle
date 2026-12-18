<?php

declare(strict_types=1);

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
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\AutofillFormSection;
use Relaticle\Enrichment\Jobs\FillMappedAttribute;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\ProtectEnrichedEdits;

mutates(
    AutofillFormSection::class,
    AutofillSetting::class,
    CustomAttributeSettingsSchema::class,
    FillMappedAttribute::class,
    FillMappedAttributes::class,
    LookUpEnrichment::class,
    ProtectEnrichedEdits::class,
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

    config(['enrichment.allowance' => 0]);

    mappingForm($headline)->assertFormFieldExists('settings.additional.autofill.mode', fn (Radio $mode): bool => ! array_key_exists('enrichment', $mode->getOptions()));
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

    enrichNow($person);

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

it('keeps the saved fields and a member\'s value when a mapped value clashes with a concurrent write', function (): void {
    $person = enrichablePerson($this->user, 'nora.reyes@example.test', 'nora.reyes@example.test');
    linkedInMatch($this->http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => 'Head of Growth']);
    expect(enrichNow($person)['error'])->toBeNull();
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $base = DB::transactionLevel();
    CustomAttributeValue::creating(static function (CustomAttributeValue $value) use ($headline, $base): void {
        if ($value->custom_attribute_id !== $headline->id || blank($value->getAttribute('text_value'))) {
            return;
        }

        $typed = [...$value->getAttributes(), 'id' => (string) Str::ulid(), 'text_value' => 'Typed by member'];
        $committed = static function () use (&$committed, $value, $typed, $base): void {
            if (DB::transactionLevel() > $base) {
                DB::afterRollBack($committed);

                return;
            }

            DB::table($value->getTable())->insert($typed);
        };
        DB::table($value->getTable())->insert($typed);
        DB::afterRollBack($committed);
    });

    mapAttribute($headline, 'headline');

    expect($person->fresh()->name)->toBe('Nora Reyes')
        ->and(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(mappedValue($person, $headline))->toBe('Typed by member')
        ->and(writtenTargets($person))->toBe(['linkedin', 'name'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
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

function mappingWrite(People $person, array $values): void
{
    resolve(CurrentWorkspace::class)->within($person->workspace_id, function () use ($person, $values): bool {
        $fresh = $person->fresh();

        return $fresh->update(CustomAttributeMerger::merge($fresh, ['custom_attributes' => $values]));
    });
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
