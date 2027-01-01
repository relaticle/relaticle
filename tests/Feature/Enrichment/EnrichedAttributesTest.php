<?php

declare(strict_types=1);

use App\Mcp\Resources\CompanySchemaResource;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\ListCustomAttributesTool;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributeMerger;
use App\Web\Attributes\Controllers\AttributeActivationController;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Attributes\ViewModels\AttributesViewModel;
use App\Web\Records\Controllers\RecordFormController;
use App\Web\Records\Controllers\RecordValueController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\CustomAttribute\DeleteCustomAttributeTool;
use Relaticle\Chat\Tools\CustomAttribute\UpdateCustomAttributeTool;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Support\ValueMenuTarget;
use Relaticle\Enrichment\Actions\CreateEnrichedAttributes;
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Console\Commands\CreateEnrichedAttributesCommand;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\EnrichmentServiceProvider;
use Relaticle\Enrichment\Enums\EmployeeRange;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Relaticle\Enrichment\Jobs\FillEnrichedAttributes;

mutates(
    AutofillSetting::class,
    CreateEnrichedAttributes::class,
    CreateEnrichedAttributesCommand::class,
    CustomAttributes::class,
    EnrichedAttribute::class,
    EnrichmentServiceProvider::class,
    FillEnrichedAttributes::class,
    FillMappedAttributes::class,
    AttributeController::class,
    AttributeActivationController::class,
    AttributesViewModel::class,
    RecordFormController::class,
    RecordValueController::class,
);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
    Http::fake();
    Storage::fake('public');
    Storage::fake('local');
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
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
    RelaticleServer::actingAs($this->user)->resource(CompanySchemaResource::class)->assertOk()->assertDontSee('"revenue_range"');

    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    RelaticleServer::actingAs($this->user)->resource(CompanySchemaResource::class)->assertOk()->assertSee('"revenue_range"');
    DB::flushQueryLog();
    DB::enableQueryLog();
    resolve(CreateEnrichedAttributes::class)->execute($this->workspace);
    DB::disableQueryLog();
    expect(DB::getQueryLog())->toHaveCount(1);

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
        ->and(CustomAttribute::query()->where('entity_type', 'company')->whereIn('code', ['description', 'industry', 'location', 'employee_range', 'founded_year', 'revenue_range'])->distinct()->count('sort_order'))->toBe(6)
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
    DB::flushQueryLog();
    DB::enableQueryLog();
    resolve(CreateEnrichedAttributes::class)->execute($this->workspace);
    DB::disableQueryLog();
    expect(DB::getQueryLog())->toHaveCount(1);
});

it('refuses to delete, rename or switch off an enriched attribute', function (): void {
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $industry = enrichedAttribute($this->workspace, 'company', 'industry');
    $name = $industry->name;

    enrichedAttributeCall('delete', $industry);
    enrichedAttributeCall('delete', $industry, '/activation');
    enrichedAttributeCall('get', $industry, '/edit')->assertForbidden();
    enrichedAttributeCall('put', $industry, '', ['name' => 'Sector', 'type' => 'text'])->assertForbidden();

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

it('locks the attributes a lookup writes and lists the enriched set after the built-in ones', function (): void {
    mappingAttribute($this->workspace, 'company', 'Tier', 'text');
    withHostedBilling();
    config(['hq.workspace_id' => $this->workspace->getKey()]);
    $other = User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $order = fn (string $entityType): array => CustomAttribute::query()->where('entity_type', $entityType)->orderBy('sort_order')->pluck('code')->all();
    $locked = fn (Workspace $workspace): array => CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $workspace->id)
        ->whereIn('code', ['linkedin', 'job_title'])->orderBy('entity_type')->orderBy('code')->get()
        ->mapWithKeys(static fn (CustomAttribute $attribute): array => ["{$attribute->entity_type}.{$attribute->code}" => $attribute->system_defined])->all();

    expect($order('company'))->toBe(['domains', 'linkedin', 'description', 'industry', 'location', 'employee_range', 'founded_year', 'revenue_range', 'tier', 'icp'])
        ->and($order('people'))->toBe(['emails', 'job_title', 'linkedin', 'description', 'location', 'phone_number'])
        ->and($locked($this->workspace))->toBe(['company.linkedin' => true, 'people.job_title' => true, 'people.linkedin' => true])
        ->and($locked($other))->toBe(['company.linkedin' => false, 'people.job_title' => false, 'people.linkedin' => false]);
});

it('locks an enriched attribute the lookup writes and leaves the others editable', function (): void {
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $tier = mappingAttribute($this->workspace, 'company', 'Tier', 'text');
    $rows = enrichedAttributeRows();

    expect(array_map(fn (string $code): bool => $rows[$code]['isLocked'], ['industry', 'linkedin', 'domains', 'tier']))->toBe([true, true, false, false]);
    foreach (['industry', 'linkedin'] as $code) {
        enrichedAttributeCall('get', enrichedAttribute($this->workspace, 'company', $code), '/edit')->assertForbidden();
    }
    enrichedAttributeCall('get', enrichedAttribute($this->workspace, 'company', 'domains'), '/edit')->assertOk();
    enrichedAttributeCall('get', $tier, '/edit')->assertOk();
});

it('badges the enriched set always and the attributes a lookup writes while the allowance lasts', function (): void {
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    mappingAttribute($this->workspace, 'company', 'Tier', 'text');
    $marked = fn (string $code): array => [enrichedAttributeRows()[$code]['isSystem'], enrichedAttributeRows()[$code]['badges']];
    $enriched = [true, [__('enrichment::enrichment.badge')]];

    expect(enrichedAttributeRows()['industry']['name'])->toBe(__('enrichment::enrichment.attributes.industry'))
        ->and($marked('industry'))->toBe($enriched)
        ->and($marked('linkedin'))->toBe($enriched)
        ->and($marked('domains'))->toBe([true, []])
        ->and($marked('tier'))->toBe([false, []]);

    config(['enrichment.allowance' => 0]);

    expect($marked('industry'))->toBe($enriched)
        ->and($marked('revenue_range'))->toBe($enriched)
        ->and($marked('linkedin'))->toBe($enriched)
        ->and($marked('domains'))->toBe([true, []]);

    enrichedAttribute($this->workspace, 'company', 'linkedin')->forceFill(['system_defined' => false])->saveQuietly();

    expect($marked('linkedin'))->toBe([false, []]);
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

it('keeps a value cleared from the value menu empty, whoever wrote it', function (): void {
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $description = enrichedAttribute($this->workspace, 'people', 'description');
    $enriched = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($enriched, ['headline' => 'Head of Growth']);
    $typed = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    $blank = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Sam Thomas', 'custom_attributes' => ['description' => null]]);
    dispatch_sync(new FillEnrichedAttributes($this->workspace->id));
    expect(mappedValue($enriched, $description))->toBe('Head of Growth');

    $this->putJson(enrichedValueUrl($typed, $description), ['value' => 'Typed by a member'])->assertOk();
    foreach ([$enriched, $typed] as $person) {
        $this->deleteJson(enrichedValueUrl($person, $description))->assertOk();
    }
    foreach ([$typed, $blank] as $person) {
        storedProfile($person, ['headline' => 'Head of Sales']);
    }
    dispatch_sync(new FillEnrichedAttributes($this->workspace->id));
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();

    expect(mappedValue($enriched, $description))->toBeNull()
        ->and(mappedValue($typed, $description))->toBeNull()
        ->and(mappedValue($blank, $description))->toBe('Head of Sales');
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
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($person, ['headline' => 'Head of Growth']);
    dispatch_sync(new FillEnrichedAttributes($this->workspace->id));
    $description = enrichedAttribute($this->workspace, 'people', 'description');
    expect(mappedValue($person, $description))->toBe('Head of Growth');

    $form = $this->getJson(route('app.records.forms.edit', ['workspace' => $this->workspace, 'records' => 'people', 'entity' => 'people', 'record' => $person]))->assertOk()->json();
    $this->putJson(route('app.records.forms.update', ['workspace' => $this->workspace, 'records' => 'people', 'entity' => 'people', 'record' => $person]), [
        ...$form['values'],
        'custom_attributes' => [...$form['values']['custom_attributes'], 'description' => 'Growth lead, EMEA'],
        'originals' => $form['originals'],
    ])->assertOk();

    expect(mappedValue($person, $description))->toBe('Growth lead, EMEA');
});

it('offers no From enrichment choice and no autofill choice on an enriched attribute', function (): void {
    $headline = mappingAttribute($this->workspace, 'people', 'Headline', 'text');
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $industry = enrichedAttribute($this->workspace, 'company', 'industry');
    $settings = $industry->settings->toArray();

    expect(enrichedAttributeCall('get', $headline, '/edit')->assertOk()->json('types.0.autofill'))->toBe(['web_agent', 'prompt_completion', 'summarize']);
    enrichedAttributeCall('get', $industry, '/edit')->assertForbidden();

    $conversation = enrichedSetConversation($this->user);
    $refusal = json_decode(enrichedSetTool(UpdateCustomAttributeTool::class, $conversation)->handle(new Request(['records' => [[
        'entity_type' => 'people', 'code' => $headline->code, 'settings' => ['autofill' => ['mode' => 'enrichment', 'field' => 'headline']],
    ]]])), true);
    $ai = json_decode(enrichedSetTool(UpdateCustomAttributeTool::class, $conversation)->handle(new Request(['records' => [[
        'entity_type' => 'company', 'code' => 'industry', 'settings' => ['autofill' => ['enabled' => true, 'type' => 'summarize', 'prompt' => 'Name the industry.']],
    ]]])), true);

    expect($refusal['error'] ?? '')->toContain('autofill')
        ->and($ai['error'] ?? '')->toContain('autofill')
        ->and(PendingAction::query()->where('conversation_id', $conversation)->exists())->toBeFalse()
        ->and(AutofillSetting::fromAdditional($headline->fresh()->settings->additional)->stored())->toBe(['enabled' => false])
        ->and($industry->fresh()->settings->toArray())->toBe($settings);
});

it('leaves a member\'s own attribute with an enriched code alone and keeps an adopted one switched off', function (): void {
    $own = mappingAttribute($this->workspace, 'people', 'Description', 'text');
    $location = mappingAttribute($this->workspace, 'people', 'Home base', 'text');
    $location->update([
        'active' => false,
        'settings' => CustomAttributeSettingsData::from([...$location->settings->toArray(), 'additional' => ['autofill' => ['mode' => 'enrichment', 'field' => 'location']]]),
    ]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($person, ['headline' => 'Head of Growth', 'city' => 'Porto', 'country' => 'Portugal']);

    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();

    expect($own->fresh()->only(['code', 'name', 'system_defined', 'active']))->toBe(['code' => 'description', 'name' => 'Description', 'system_defined' => false, 'active' => true])
        ->and(mappedValue($person, $own))->toBeNull()
        ->and(array_keys(enrichedSet($this->workspace)))->not->toContain('people.description')
        ->and($location->fresh()->only(['code', 'system_defined', 'active']))->toBe(['code' => 'location', 'system_defined' => true, 'active' => false])
        ->and(mappedValue($person, $location))->toBeNull();
    expect(enrichedAttributeCall('get', $own, '/edit')->assertOk()->json('saved'))->toMatchArray(['name' => 'Description', 'isSystem' => false]);
});

it('keeps the other values when another fill adds the same revenue range first', function (): void {
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $company = enrichableCompany($this->user, 'Birch');
    storedProfile($company, ['industry' => 'Software', 'revenue_range' => '$10M-$50M']);
    $raced = false;
    CustomAttributeOption::creating(static function (CustomAttributeOption $option) use (&$raced): void {
        if ($raced || $option->name !== '$10M-$50M') {
            return;
        }

        $raced = true;
        $row = [...$option->getAttributes(), 'id' => $option->newUniqueId(), 'created_at' => now(), 'updated_at' => now()];
        DB::afterRollBack(static fn (): bool => DB::table($option->getTable())->insert($row));
        DB::table($option->getTable())->insert($row);
    });

    dispatch_sync(new FillEnrichedAttributes($this->workspace->id));

    $revenue = enrichedAttribute($this->workspace, 'company', 'revenue_range');
    expect($raced)->toBeTrue()
        ->and($revenue->options()->where('name', '$10M-$50M')->count())->toBe(1)
        ->and(mappedValue($company, $revenue))->toBe($revenue->options()->where('name', '$10M-$50M')->value('id'))
        ->and(mappedValue($company, enrichedAttribute($this->workspace, 'company', 'industry')))->toBe('Software');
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

/**
 * @param  array<string, mixed>  $data
 */
function enrichedAttributeCall(string $method, CustomAttribute $attribute, string $path = '', array $data = []): TestResponse
{
    $url = '/app/'.test()->workspace->slug."/frame/workspace/attributes/{$attribute->getKey()}{$path}";

    return test()->{$method.'Json'}($url, $data);
}

/**
 * @return array<string, array<string, mixed>>
 */
function enrichedAttributeRows(string $entity = 'company'): array
{
    $rows = [];
    test()->get(route('app.workspace.custom-attributes', ['workspace' => test()->workspace, 'currentEntityType' => $entity]))
        ->assertInertia(function (AssertableInertia $page) use (&$rows): void {
            $rows = collect($page->toArray()['props']['attributes'])->keyBy('code')->all();
        });

    return $rows;
}

function enrichedValueUrl(People $person, CustomAttribute $attribute): string
{
    return route('app.records.values.update', ['workspace' => test()->workspace, 'records' => 'people', 'record' => ValueMenuTarget::key($person), 'attribute' => $attribute->getKey()]);
}
