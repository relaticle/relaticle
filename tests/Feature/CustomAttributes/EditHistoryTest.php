<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\SetCustomAttributeValue;
use App\Enums\WorkspaceRole;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Queries\CustomAttributes\ValueHistoryQuery;
use App\Support\ActivityLog\MergedActivityRenderer;
use App\Support\CurrentWorkspace;
use App\Web\Records\Controllers\RecordActivityController;
use App\Web\Records\Controllers\RecordAutofillController;
use App\Web\Records\Controllers\RecordValueController;
use App\Web\Records\Presenters\RecordCells;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\People\UpdatePersonTool;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\RecordValues;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Support\ValueMenuTarget;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    RecordValueController::class,
    RecordValues::class,
    RecordCells::class,
    RecordAutofillController::class,
    RecordActivityController::class,
    ValueMenuTarget::class,
    ValueHistoryQuery::class,
    SetCustomAttributeValue::class,
    MergedActivityRenderer::class,
);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
    Http::preventStrayRequests();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Manuk Minasyan']);
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    $this->jobTitle = enrichedAttribute($this->workspace, 'people', 'job_title');
});

function personValueUrl(People $person, CustomAttribute $attribute): string
{
    return route('app.records.values.show', ['workspace' => test()->workspace, 'records' => 'people', 'record' => ValueMenuTarget::key($person), 'attribute' => $attribute]);
}

function pasteValue(People $person, CustomAttribute $attribute, ?string $value): TestResponse
{
    return test()->putJson(personValueUrl($person, $attribute), ['value' => $value]);
}

function clearValue(People $person, CustomAttribute $attribute): TestResponse
{
    return test()->deleteJson(personValueUrl($person, $attribute));
}

/** @return list<array<string, mixed>> */
function valueHistory(People $person, CustomAttribute $attribute): array
{
    return test()->getJson(personValueUrl($person, $attribute))->assertOk()->json();
}

/** @return array<string, string> */
function personTableMarks(People $person, CustomAttribute $attribute): array
{
    $row = collect(test()->get(route('app.people.index', test()->workspace))->assertOk()->inertiaProps('rows.data'))->firstWhere('id', $person->id);

    return $row['cells']["custom_attributes.{$attribute->code}"]['marks'] ?? [];
}

/** @return array<string, string> */
function personPageMarks(People $person, CustomAttribute $attribute): array
{
    $fields = test()->get(route('app.people.view', ['workspace' => test()->workspace, 'record' => $person]))->assertOk()->inertiaProps('details.fields');

    return collect($fields)->first(fn (array $field): bool => ($field['cell']['marks']['data-value-menu'] ?? null) === (string) $attribute->id)['cell']['marks'] ?? [];
}

it('lists a value\'s changes newest first with who and when', function (): void {
    $this->user->update(['timezone' => 'Asia/Tokyo']);
    $edit = fn (string $title) => $this->putJson(route('app.records.forms.update', ['workspace' => $this->workspace, 'records' => 'people', 'entity' => 'people', 'record' => $this->person]), [
        'name' => 'Nora Reyes',
        'custom_attributes' => ['job_title' => $title],
    ])->assertOk();

    $this->travelTo('2026-12-18 08:46:00');
    $edit('Founder');
    $this->travelTo('2026-12-18 16:23:00');
    $edit('Advisor');

    expect(valueHistory($this->person, $this->jobTitle))->toBe([
        ['source' => 'user', 'actor' => 'Manuk Minasyan', 'avatar' => $this->user->profile_photo_url, 'at' => '19 Dec 2026 1:23 AM', 'value' => 'Advisor'],
        ['source' => 'user', 'actor' => 'Manuk Minasyan', 'avatar' => $this->user->profile_photo_url, 'at' => '18 Dec 2026 5:46 PM', 'value' => 'Founder'],
    ]);
});

it('names Enrichment and autofill as the actor', function (): void {
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    storedProfile($this->person, ['headline' => 'Head of Growth']);
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $description = enrichedAttribute($this->workspace, 'people', 'description');

    $pricing = mappingAttribute($this->workspace, 'people', 'Pricing model', 'text');
    $pricing->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => 'Name the pricing model.']])]);
    AutofillAgent::fake([['value' => 'Usage based', 'confidence' => 0.8, 'sources' => []]]);
    $this->postJson(route('app.records.record.autofill.store', ['workspace' => $this->workspace, 'records' => 'people', 'record' => $this->person]))->assertOk();

    $actor = fn (CustomAttribute $attribute): array => array_map(
        static fn (array $entry): array => [$entry['source'], $entry['actor'], $entry['avatar'], $entry['value']],
        valueHistory($this->person, $attribute),
    );
    expect($actor($description))->toBe([['enrichment', 'Enrichment', null, 'Head of Growth']])
        ->and($actor($pricing->fresh()))->toBe([['ai_inferred', 'AI autofill', null, 'Usage based']]);

    $entries = collect($this->getJson(route('app.records.activity', ['workspace' => $this->workspace, 'records' => 'people', 'record' => $this->person]))->assertOk()->json('groups'))
        ->flatMap(fn (array $group): array => $group['entries']);
    $line = fn (string $actor): ?array => $entries->where('title', $actor)->map(fn (array $entry): array => [$entry['text'], $entry['changed'], array_column($entry['changes'], 'new')])->first();

    expect($line('Enrichment'))->toBe(['changed', 'Description', ['Head of Growth']])
        ->and($line('AI autofill'))->toBe(['changed', 'Pricing model', ['Usage based']])
        ->and($entries->pluck('notes')->flatten()->all())->not->toContain('Via Enrichment', 'Via AI autofill');
});

it('stamps a clear from the menu, never a blank written with a new record, and lifts it when a value returns', function (): void {
    $this->travelTo('2026-12-19 09:00:00');
    $created = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ray Okafor', 'custom_attributes' => ['job_title' => null]]);
    $stamp = fn (People $person): ?string => CustomAttributeValue::query()->withoutGlobalScopes()->where('entity_id', $person->id)
        ->where('custom_attribute_id', $this->jobTitle->id)->sole()->cleared_at?->toDateTimeString();

    expect($stamp($created))->toBeNull();

    pasteValue($this->person, $this->jobTitle, 'Founder')->assertOk();
    expect($stamp($this->person))->toBeNull();

    clearValue($this->person, $this->jobTitle)->assertOk();
    expect($stamp($this->person))->toBe('2026-12-19 09:00:00');

    $this->travel(1)->hour();
    clearValue($this->person, $this->jobTitle)->assertOk();
    expect($stamp($this->person))->toBe('2026-12-19 09:00:00');

    pasteValue($this->person, $this->jobTitle, 'Advisor')->assertOk();
    expect($stamp($this->person))->toBeNull();
});

it('stamps a clear when a member approves an assistant clear', function (): void {
    $this->travelTo('2026-12-19 09:00:00');
    pasteValue($this->person, $this->jobTitle, 'Founder')->assertOk();
    resolve(CurrentWorkspace::class)->set($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    $conversation = (string) str()->uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversation, 'participant_type' => 'user', 'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(), 'title' => '', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $tool = resolve(UpdatePersonTool::class);
    $tool->setConversationId($conversation);
    $tool->handle(new Request(['records' => [['id' => (string) $this->person->id, 'custom_attributes' => ['job_title' => null]]]]));

    resolve(PendingActionService::class)->approve(PendingAction::query()->where('conversation_id', $conversation)->sole(), $this->user);

    expect(CustomAttributeValue::query()->withoutGlobalScopes()->where('entity_id', $this->person->id)->where('custom_attribute_id', $this->jobTitle->id)->sole())
        ->string_value->toBeNull()
        ->source->toBe(WriteSource::Ai)
        ->cleared_at->toDateTimeString()->toBe('2026-12-19 09:00:00');
});

it('refuses to paste or clear on a read-only attribute and marks it locked', function (): void {
    pasteValue($this->person, $this->jobTitle, 'Founder')->assertOk();
    $this->jobTitle->update(['settings' => new CustomAttributeSettingsData(read_only: true)]);

    clearValue($this->person, $this->jobTitle)->assertJsonValidationErrors(['value' => __('custom-attributes::custom-attributes.value_menu.forbidden')]);
    pasteValue($this->person, $this->jobTitle, 'Advisor')->assertJsonValidationErrors(['value' => __('custom-attributes::custom-attributes.value_menu.forbidden')]);

    expect(mappedValue($this->person, $this->jobTitle))->toBe('Founder')
        ->and(personTableMarks($this->person, $this->jobTitle))->toHaveKey('data-value-menu-locked');
});

it('lets a viewer read the history but not change a value, and marks the value locked', function (): void {
    pasteValue($this->person, $this->jobTitle, 'Founder')->assertOk();
    expect(personTableMarks($this->person, $this->jobTitle))->not->toHaveKey('data-value-menu-locked');

    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    clearValue($this->person, $this->jobTitle)->assertJsonValidationErrors('value');
    pasteValue($this->person, $this->jobTitle, 'Advisor')->assertJsonValidationErrors('value');

    expect(mappedValue($this->person, $this->jobTitle))->toBe('Founder')
        ->and(valueHistory($this->person, $this->jobTitle))->toHaveCount(1)
        ->and(personTableMarks($this->person, $this->jobTitle))->toHaveKey('data-value-menu-locked');
});

it('pastes what it copied for every kind of value', function (string $type, array $options, mixed $value): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', $type);
    foreach ($options as $order => $option) {
        $attribute->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => $option, 'sort_order' => $order]);
    }
    $ids = $attribute->options()->pluck('id', 'name');
    $stored = is_array($value) ? array_map(fn (string $name): string => $ids[$name], $value) : ($ids[$value] ?? $value);
    $this->person->saveCustomAttributes(['answer' => $stored]);
    $target = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ray Okafor']);

    $copied = personTableMarks($this->person, $attribute)['data-value-menu-copy'] ?? null;
    pasteValue($target, $attribute, $copied)->assertOk();

    expect($copied)->not->toBeNull()
        ->and(mappedValue($target, $attribute))->not->toBeNull()->toBe(mappedValue($this->person, $attribute));
})->with([
    'number' => ['number', [], 1234],
    'currency' => ['currency', [], 1234.5],
    'select' => ['select', ['Solar', 'Wind, offshore'], 'Wind, offshore'],
    'multi-select' => ['multi-select', ['Solar', 'Wind, offshore', 'Hydro'], ['Wind, offshore', 'Hydro']],
    'toggle on' => ['toggle', [], true],
    'toggle off' => ['toggle', [], false],
]);

it('pastes a copied date or time back unchanged in the member\'s locale and zone', function (string $type, string $locale, string $zone, string $stored, string $shown): void {
    $this->user->update(['timezone' => $zone, 'locale' => $locale]);
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', $type);
    $this->person->saveCustomAttributes(['answer' => $stored]);
    $target = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ray Okafor']);

    $copied = personTableMarks($this->person, $attribute)['data-value-menu-copy'] ?? null;
    pasteValue($target, $attribute, $copied)->assertOk();

    expect($copied)->toBe($shown)
        ->and((string) mappedValue($target, $attribute))->toBe((string) mappedValue($this->person, $attribute));
})->with([
    '5 March in Spanish' => ['date', 'es', 'UTC', '2026-03-05', '05/03/2026'],
    '19 December in Spanish' => ['date', 'es', 'UTC', '2026-12-19', '19/12/2026'],
    '14:00 four hours ahead of UTC' => ['date-time', 'en', 'Asia/Dubai', '2026-12-19 10:00:00', 'Dec 19, 2026 14:00'],
]);

it('keeps a pasted option name that holds a comma whole', function (): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', 'multi-select');
    foreach (['Acme, Inc', 'Birch'] as $order => $option) {
        $attribute->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => $option, 'sort_order' => $order]);
    }

    pasteValue($this->person, $attribute, 'Acme, Inc')->assertOk();

    expect(mappedValue($this->person, $attribute))->toBe([$attribute->options()->where('name', 'Acme, Inc')->value('id')]);
});

it('reads a pasted yes or no in every language and as true, false, 1 or 0', function (string $pasted, bool $stored): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', 'toggle');

    pasteValue($this->person, $attribute, $pasted)->assertOk();

    expect(mappedValue($this->person, $attribute))->toBe($stored);
})->with([
    'Ja' => ['Ja', true],
    'Sí' => ['Sí', true],
    'Oui' => ['Oui', true],
    'Sì' => ['Sì', true],
    'true' => ['true', true],
    '1' => ['1', true],
    'Nein' => ['Nein', false],
    'Non' => ['Non', false],
    'false' => ['false', false],
    '0' => ['0', false],
]);

it('offers the menu on email and link values in the table and on the record page', function (string $code, array $value, string $copied): void {
    $attribute = enrichedAttribute($this->workspace, 'people', $code);
    $this->person->saveCustomAttributes([$code => $value]);

    expect(personTableMarks($this->person, $attribute)['data-value-menu-copy'] ?? null)->toBe($copied)
        ->and(personPageMarks($this->person, $attribute)['data-value-menu-copy'] ?? null)->toBe($copied);
})->with([
    'email' => ['emails', ['nora@birch.test'], 'nora@birch.test'],
    'two emails' => ['emails', ['nora@birch.test', 'nora@home.test'], "nora@birch.test\nnora@home.test"],
    'link' => ['linkedin', ['https://www.linkedin.com/in/nora'], 'https://www.linkedin.com/in/nora'],
]);

it('shows why a paste was refused', function (): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Seats', 'number');

    pasteValue($this->person, $attribute, 'twelve')->assertJsonValidationErrors(['value' => 'The Seats field must be a number.']);

    expect(mappedValue($this->person, $attribute))->toBeNull();
});

it('refuses an attribute from another workspace or record type', function (string $owner): void {
    $other = match ($owner) {
        'workspace' => enrichedAttribute(User::factory()->withWorkspace()->create()->currentWorkspace, 'people', 'job_title'),
        'record type' => mappingAttribute($this->workspace, 'company', 'Job title', 'text'),
    };

    expect(fn () => CustomAttributes::writeValue($this->person, $other, 'Founder'))
        ->toThrow(fn (HttpException $error) => expect($error->getStatusCode())->toBe(403));
    expect(mappedValue($this->person, $this->jobTitle))->toBeNull()
        ->and(CustomAttributeValue::query()->withoutGlobalScopes()->where('custom_attribute_id', $other->id)->exists())->toBeFalse();
})->with(['workspace', 'record type']);

it('adds no query to the people table', function (): void {
    foreach (range(1, 9) as $row) {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => "Person {$row}"]);
        $person->saveCustomAttributes(['job_title' => "Title {$row}"]);
        $person->saveCustomAttributes(['job_title' => "Title {$row} again"]);
    }
    $renderQueries = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = json_encode($this->get(route('app.people.index', $this->workspace))->assertOk()->inertiaProps('rows.data'));
        DB::disableQueryLog();

        expect($rows)->toContain('Title 1 again');

        return [array_column(DB::getQueryLog(), 'query'), substr_count($rows, '"data-value-menu":')];
    };
    CustomAttributes::writeValuesUsing(null);
    $this->get(route('app.people.index', $this->workspace))->assertOk();

    [$withoutMenu, $plainCells] = $renderQueries();
    CustomAttributes::writeValuesUsing(fn (): null => null);
    [$withMenu, $menuCells] = $renderQueries();

    expect($menuCells)->toBeGreaterThanOrEqual(10)
        ->and($plainCells)->toBe(0)
        ->and($withMenu)->toBe($withoutMenu);
});

it('reads value history without a workspace bound and rejects mismatched attributes', function (): void {
    pasteValue($this->person, $this->jobTitle, 'Founder')->assertOk();
    $companySameCode = mappingAttribute($this->workspace, 'company', 'Job title', 'text');

    resolve(CurrentWorkspace::class)->forget();

    $query = resolve(ValueHistoryQuery::class);
    expect($query->changes($this->user, $this->person, $this->jobTitle))->toHaveCount(1)
        ->and($query->changes($this->user, $this->person, $companySameCode))->toBe([]);
});

it('refuses a paste into an active attribute of a retired field type without a server error', function (): void {
    $retired = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'type' => 'file-upload',
        'code' => 'legacy_file',
        'name' => 'Legacy file',
    ]);

    pasteValue($this->person, $retired, 'resume.pdf')->assertJsonValidationErrors('value');

    expect(CustomAttributeValue::query()->withoutGlobalScopes()->where('custom_attribute_id', $retired->id)->exists())->toBeFalse();
});
