<?php

declare(strict_types=1);

use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\ListCustomAttributesTool;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributeMerger;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\CustomAttribute\DeleteCustomAttributeTool;
use Relaticle\Chat\Tools\CustomAttribute\UpdateCustomAttributeTool;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\CreateEnrichedAttributes;
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Console\Commands\CreateEnrichedAttributesCommand;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\EnrichmentServiceProvider;
use Relaticle\Enrichment\Enums\EmployeeRange;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\AutofillFormSection;
use Relaticle\Enrichment\Jobs\FillEnrichedAttributes;

mutates(
    AutofillFormSection::class,
    AutofillSetting::class,
    CreateEnrichedAttributes::class,
    CreateEnrichedAttributesCommand::class,
    CustomAttributes::class,
    EnrichedAttribute::class,
    EnrichmentServiceProvider::class,
    FillEnrichedAttributes::class,
    FillMappedAttributes::class,
);

beforeEach(function (): void {
    Http::fake();
    Storage::fake('public');
    Storage::fake('local');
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
    $this->http->fake(['https://media.licdn.com/*' => Http::response(profilePhoto('birch.png'), 200, ['Content-Type' => 'image/png'])]);
    resolveHostsTo(['93.184.216.34']);
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('creates the enriched set only in a workspace with an allowance', function (): void {
    expect(enrichedSet(User::factory()->withWorkspace()->create()->currentWorkspace))->toHaveCount(8);

    config(['enrichment.treg.token' => null]);

    expect(enrichedSet(User::factory()->withWorkspace()->create()->currentWorkspace))->toBe([]);

    config(['enrichment.treg.token' => 'offline-only']);
    withHostedBilling();
    config(['hq.workspace_id' => $this->workspace->getKey()]);
    $other = Workspace::factory()->create();

    $this->artisan('enrichment:attributes')->assertSuccessful();
    expect(enrichedSet($this->workspace))->toBe([]);

    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();

    expect(enrichedSet($this->workspace))->toBe([
        'company.description' => ['textarea', true, true],
        'company.employee_range' => ['select', true, true],
        'company.founded_year' => ['number', true, true],
        'company.industry' => ['text', true, true],
        'company.location' => ['text', true, true],
        'company.revenue_range' => ['select', true, true],
        'people.description' => ['text', true, true],
        'people.location' => ['text', true, true],
    ])
        ->and(enrichedAttribute($this->workspace, 'company', 'employee_range')->options()->orderBy('sort_order')->pluck('name')->all())
        ->toBe(array_column(EmployeeRange::cases(), 'value'))
        ->and(enrichedAttribute($this->workspace, 'company', 'industry')->name)->toBe(__('enrichment::enrichment.attributes.industry'))
        ->and(enrichedSet($other))->toBe([]);
});

it('converts the attributes added before the set instead of adding them again', function (): void {
    $industry = mappingAttribute($this->workspace, 'company', 'Sector', 'text');
    $location = mappingAttribute($this->workspace, 'people', 'Home base', 'text');
    $clashing = mappingAttribute($this->workspace, 'company', 'Founded year', 'date');
    foreach ([[$industry, 'industry'], [$location, 'location']] as [$attribute, $field]) {
        $attribute->update(['settings' => CustomAttributeSettingsData::from([...$attribute->settings->toArray(), 'additional' => ['autofill' => ['mode' => 'enrichment', 'field' => $field]]])]);
    }

    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();

    expect(enrichedAttribute($this->workspace, 'company', 'industry')->id)->toBe($industry->id)
        ->and($industry->fresh()->only(['name', 'system_defined']))->toBe(['name' => 'Sector', 'system_defined' => true])
        ->and($industry->fresh()->settings->additional)->not->toHaveKey('autofill')
        ->and(enrichedAttribute($this->workspace, 'people', 'location')->id)->toBe($location->id)
        ->and($clashing->fresh()->only(['code', 'system_defined']))->toBe(['code' => 'founded_year', 'system_defined' => false])
        ->and(array_keys(enrichedSet($this->workspace)))->not->toContain('company.founded_year')
        ->and(CustomAttribute::query()->where('entity_type', 'company')->whereIn('code', ['industry', 'sector'])->count())->toBe(1);
});

it('refuses to delete, rename or switch off an enriched attribute', function (): void {
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $industry = enrichedAttribute($this->workspace, 'company', 'industry');
    $name = $industry->name;

    livewire('manage-fields-table', ['entityType' => 'company'])
        ->callAction('deleteField', arguments: ['fieldId' => $industry->id])
        ->assertNotified()
        ->callAction('deactivateField', arguments: ['fieldId' => $industry->id])
        ->assertNotified();
    mappingForm($industry)->assertFormFieldDisabled('name');

    $conversation = enrichedSetConversation($this->user);
    $rename = json_decode(enrichedSetTool(UpdateCustomAttributeTool::class, $conversation)->handle(new Request(['records' => [['entity_type' => 'company', 'code' => 'industry', 'name' => 'Sector']]])), true);
    $switchOff = json_decode(enrichedSetTool(UpdateCustomAttributeTool::class, $conversation)->handle(new Request(['records' => [['entity_type' => 'company', 'code' => 'industry', 'active' => false]]])), true);
    $delete = json_decode(enrichedSetTool(DeleteCustomAttributeTool::class, $conversation)->handle(new Request(['records' => [['entity_type' => 'company', 'code' => 'industry']]])), true);

    expect($rename['error'] ?? '')->toContain('System-defined')
        ->and($switchOff['error'] ?? '')->toContain('System-defined')
        ->and($delete['error'] ?? '')->toContain('system-defined')
        ->and(PendingAction::query()->where('conversation_id', $conversation)->exists())->toBeFalse()
        ->and($industry->fresh()->only(['name', 'active', 'system_defined']))->toBe(['name' => $name, 'active' => true, 'system_defined' => true]);

    RelaticleServer::actingAs($this->user)
        ->tool(ListCustomAttributesTool::class, ['entity_type' => 'company'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('items', fn (mixed $items): bool => collect($items)->firstWhere('code', 'industry')['system_defined'] === true)
            ->etc());
});

it('shows the Enriched badge beside System', function (): void {
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    mappingAttribute($this->workspace, 'company', 'Tier', 'text');
    $badges = fn (): int => substr_count(livewire('manage-fields-table', ['entityType' => 'company'])->html(), 'data-attribute-badge');

    livewire('manage-fields-table', ['entityType' => 'company'])
        ->assertSeeInOrder([__('enrichment::enrichment.attributes.industry'), __('custom-attributes::custom-attributes.common.system'), __('enrichment::enrichment.badge')]);
    expect($badges())->toBe(16);

    config(['enrichment.allowance' => 0]);

    expect($badges())->toBe(0);
});

it('fills the set from a profile stored before it existed without a call', function (): void {
    $company = enrichableCompany($this->user, 'Birch');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($company, [
        'description' => 'Birch Works makes software.', 'industry' => 'Software', 'employee_range' => '11-50',
        'founded_year' => 1999, 'city' => 'Lisbon', 'region' => '', 'country' => 'Portugal', 'revenue_range' => '$10M-$50M',
    ]);
    storedProfile($person, ['headline' => 'Head of Growth', 'city' => 'Porto', 'country' => 'Portugal']);

    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();

    $value = fn (People|Company $record, string $code): mixed => mappedValue($record, enrichedAttribute($this->workspace, $record->getMorphClass(), $code));
    $option = fn (string $code, string $name): ?string => enrichedAttribute($this->workspace, 'company', $code)->options()->where('name', $name)->value('id');
    expect($value($company, 'description'))->toBe('Birch Works makes software.')
        ->and($value($company, 'industry'))->toBe('Software')
        ->and($value($company, 'location'))->toBe('Lisbon, Portugal')
        ->and($value($company, 'employee_range'))->toBe($option('employee_range', '11-50'))
        ->and((int) $value($company, 'founded_year'))->toBe(1999)
        ->and($value($company, 'revenue_range'))->toBe($option('revenue_range', '$10M-$50M'))
        ->and($value($person, 'description'))->toBe('Head of Growth')
        ->and($value($person, 'location'))->toBe('Porto, Portugal')
        ->and($this->http->recorded())->toBeEmpty();
});

it('fills only empty values and stamps them enrichment', function (): void {
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $company = enrichableCompany($this->user, 'Birch');
    enrichedSetWrite($company, ['industry' => 'Typed by a member']);
    companyFound($this->http->fakeSequence('https://treg.to/call/*'));

    enrichNow($company);

    $industry = enrichedAttribute($this->workspace, 'company', 'industry');
    $description = enrichedAttribute($this->workspace, 'company', 'description');
    expect(mappedValue($company, $industry))->toBe('Typed by a member')
        ->and(enrichedSetSource($company, $industry))->toBe(WriteSource::User)
        ->and(mappedValue($company, $description))->toBe('Birch Works builds payment software.')
        ->and(enrichedSetSource($company, $description))->toBe(WriteSource::Enrichment);

    enrichedSetWrite($company, ['description' => null]);
    dispatch_sync(new FillEnrichedAttributes($this->workspace->id));

    expect(mappedValue($company, $description))->toBeNull()
        ->and(mappedValue($company, $industry))->toBe('Typed by a member');
});

it('keeps a member\'s value written at the same moment as the fill', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $row = storedProfile($person, ['headline' => 'Head of Growth']);
    $base = DB::transactionLevel();
    CustomAttributeValue::creating(static function (CustomAttributeValue $value) use ($base): void {
        if ($value->customAttribute?->code !== 'description' || blank($value->getAttribute('text_value'))) {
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

    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();

    expect(mappedValue($person, enrichedAttribute($this->workspace, 'people', 'description')))->toBe('Typed by member')
        ->and($row->fresh()->written)->toBeEmpty()
        ->and($row->fresh()->status)->toBe(EnrichmentStatus::Applied);
    Exceptions::assertNothingReported();
});

it('saves a member edit to an enriched value', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($person, ['headline' => 'Head of Growth']);
    dispatch_sync(new FillEnrichedAttributes($this->workspace->id));
    $description = enrichedAttribute($this->workspace, 'people', 'description');
    expect(mappedValue($person, $description))->toBe('Head of Growth');

    livewire(ViewPeople::class, ['record' => $person->getKey()])
        ->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'))
        ->fillForm(['custom_attributes.description' => 'Growth lead, EMEA'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(mappedValue($person, $description))->toBe('Growth lead, EMEA');
});

it('offers no From enrichment choice', function (): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');

    mappingForm($headline)->assertFormFieldExists(
        'settings.additional.autofill.mode',
        fn (Radio $mode): bool => array_keys($mode->getOptions()) === ['off', 'ai'],
    );

    $conversation = enrichedSetConversation($this->user);
    $refusal = json_decode(enrichedSetTool(UpdateCustomAttributeTool::class, $conversation)->handle(new Request(['records' => [[
        'entity_type' => 'people', 'code' => $headline->code, 'settings' => ['autofill' => ['mode' => 'enrichment', 'field' => 'headline']],
    ]]])), true);

    expect($refusal['error'] ?? '')->toContain('autofill')
        ->and(PendingAction::query()->where('conversation_id', $conversation)->exists())->toBeFalse()
        ->and(AutofillSetting::fromAdditional($headline->fresh()->settings->additional)->stored())->toBe(['mode' => 'off']);
});

/** @return array<string, array{string, bool, bool}> */
function enrichedSet(Workspace $workspace): array
{
    $codes = array_map(static fn (EnrichedAttribute $enriched): string => $enriched->value, EnrichedAttribute::cases());

    return CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $workspace->id)->where('system_defined', true)->get()
        ->mapWithKeys(static fn (CustomAttribute $attribute): array => ["{$attribute->entity_type}.{$attribute->code}" => [$attribute->type, $attribute->system_defined, $attribute->active]])
        ->only($codes)->sortKeys()->all();
}

function enrichedSetWrite(People|Company $record, array $values): void
{
    resolve(CurrentWorkspace::class)->within($record->workspace_id, function () use ($record, $values): bool {
        $fresh = $record->fresh();

        return $fresh->update(CustomAttributeMerger::merge($fresh, ['custom_attributes' => $values]));
    });
}

function enrichedSetSource(People|Company $record, CustomAttribute $attribute): ?WriteSource
{
    return $record->fresh()->customAttributeValues()->where('custom_attribute_id', $attribute->id)->first()?->source;
}

function enrichedSetConversation(User $user): string
{
    $id = (string) str()->uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $id, 'participant_type' => 'user', 'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->current_workspace_id, 'title' => '', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

/** @param class-string<UpdateCustomAttributeTool|DeleteCustomAttributeTool> $tool */
function enrichedSetTool(string $tool, string $conversation): UpdateCustomAttributeTool|DeleteCustomAttributeTool
{
    $instance = resolve($tool);
    $instance->setConversationId($conversation);

    return $instance;
}
