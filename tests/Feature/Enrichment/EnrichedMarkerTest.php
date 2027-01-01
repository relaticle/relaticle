<?php

declare(strict_types=1);

use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Controllers\RecordFormController;
use App\Web\Records\Controllers\RecordTableController;
use App\Web\Records\Presenters\RecordTableProps;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\People\UpdatePersonTool;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Support\SourceMark;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;

mutates(SourceMark::class, RecordTableController::class, RecordTableProps::class, RecordFormController::class);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
    Http::fake();
    Queue::fake();
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    TenantContextService::setTenantId($this->workspace->getKey());
    config(['enrichment.allowance' => 500]);
    $this->travelTo('2026-12-12 10:00:00');
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('tints an enriched value with no hover label', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));

    $marks = markerCell(markerList('people'), $person, 'job_title')['marks'];

    expect($marks['data-enriched'] ?? null)->toBe('enrichment')
        ->and($marks)->not->toHaveKey('title')
        ->and(json_encode(markerList('people')))->not->toContain('Filled from enrichment');
});

it('draws no mark on the record page', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));

    $page = json_encode(markerProps(route('app.people.view', ['workspace' => $this->workspace, 'record' => $person])));

    expect($page)->toContain('Founder')
        ->not->toContain('data-enriched')
        ->not->toContain('data-source-mark')
        ->not->toContain('data-ai-badge');
});

it('marks a value filled by the assistant', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    Auth::guard('web')->setUser($this->user);
    $conversation = (string) str()->uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversation, 'participant_type' => 'user', 'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(), 'title' => '', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $tool = resolve(UpdatePersonTool::class);
    $tool->setConversationId($conversation);
    $tool->handle(new Request(['records' => [['id' => (string) $person->id, 'custom_attributes' => ['job_title' => 'Founder']]]]));

    resolve(PendingActionService::class)->approve(PendingAction::query()->where('conversation_id', $conversation)->sole(), $this->user);

    expect(CustomAttributeValue::query()->where('entity_id', $person->id)->whereRelation('customAttribute', 'code', 'job_title')->sole()->source)
        ->toBe(WriteSource::Ai)
        ->and(markerCell(markerList('people'), $person, 'job_title')['marks']['data-enriched'] ?? null)->toBe('ai_inferred');
});

it('drops the mark when a member edits the value', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));

    expect(markerCell(markerList('people'), $person, 'job_title')['marks']['data-enriched'] ?? null)->toBe('enrichment');

    markerSave($person, ['name' => 'Nora Reyes', 'custom_attributes' => ['job_title' => 'Advisor']]);

    expect(json_encode(markerCell(markerList('people'), $person, 'job_title')))->toContain('Advisor')
        ->and(markerCell(markerList('people'), $person, 'job_title')['marks'] ?? [])->not->toHaveKey('data-enriched')
        ->and(CustomAttributeValue::query()->where('entity_id', $person->id)->whereRelation('customAttribute', 'code', 'job_title')->sole()->source)
        ->toBe(WriteSource::User);
});

it('keeps the mark on a value the edit left unchanged', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));

    markerSave($person, ['name' => 'Nora R.']);

    expect($person->fresh()->name)->toBe('Nora R.')
        ->and(markerCell(markerList('people'), $person, 'job_title')['marks']['data-enriched'] ?? null)->toBe('enrichment')
        ->and(CustomAttributeValue::query()->where('entity_id', $person->id)->whereRelation('customAttribute', 'code', 'job_title')->sole()->source)
        ->toBe(WriteSource::Enrichment);
});

it('names the enriched columns and the autofill columns in their headers', function (): void {
    config(['enrichment.live' => true, 'enrichment.treg.token' => 'offline-only', 'enrichment.treg.org' => 42, 'enrichment.treg.daily_micro' => 100000]);
    foreach ([
        'Headline' => ['autofill' => ['mode' => 'ai', 'prompt' => 'Summarize this record.']],
        'Segment' => [],
        'Tier' => ['autofill' => ['mode' => 'off']],
    ] as $name => $additional) {
        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => $name, 'code' => strtolower($name),
            'type' => 'text', 'settings' => new CustomAttributeSettingsData(additional: $additional),
        ]);
    }

    $columns = markerColumns(markerList('people'));

    expect($columns['Headline']['autofill'])->toBe('AI autofill')
        ->and($columns['Headline']['run'])->not->toBeNull()
        ->and($columns['Job Title']['enriched'])->toBe('This is an enriched attribute. Relaticle fills it with data from GetLeads, Descovo, Crawl4AI and HarvestAPI.')
        ->and([$columns['Segment']['enriched'], $columns['Segment']['autofill'], $columns['Tier']['enriched'], $columns['Tier']['autofill']])->toBe([null, null, null, null]);
});

it('marks the header of the attributes a lookup writes while the allowance lasts', function (int $allowance): void {
    config([
        'enrichment.allowance' => $allowance,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    $people = markerColumns(markerList('people'));
    $companies = markerColumns(markerList('companies'));

    expect($companies)->toHaveKeys(['LinkedIn', 'Domains'])
        ->and($companies['Domains']['enriched'])->toBeNull()
        ->and([$people['Job Title']['enriched'] !== null, $people['LinkedIn']['enriched'] !== null, $companies['LinkedIn']['enriched'] !== null])
        ->toBe(array_fill(0, 3, $allowance > 0));
})->with(['an allowance' => 500, 'no allowance' => 0]);

it('adds no query to the people table', function (): void {
    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => 'Headline', 'code' => 'headline',
        'type' => 'text', 'settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => 'Summarize this record.']]),
    ]);
    foreach (range(1, 5) as $row) {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => "Person {$row}"]);
        $person->saveCustomAttributes(['job_title' => "Title {$row}", 'headline' => "Headline {$row}"]);
    }

    $renderQueryCount = function (): int {
        markerList('people');
        DB::flushQueryLog();
        DB::enableQueryLog();
        expect(json_encode(markerList('people')))->toContain('Title 1')->toContain('Title 5');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $unmarked = $renderQueryCount();
    CustomAttributeValue::query()->where('tenant_id', $this->workspace->getKey())->update(['source' => WriteSource::Enrichment->value]);

    expect(json_encode(markerList('people')))->toContain('"data-enriched":"enrichment"')
        ->and(markerColumns(markerList('people'))['Headline']['autofill'])->not->toBeNull()
        ->and($renderQueryCount())->toBe($unmarked);
});

/**
 * @return array<string, mixed>
 */
function markerProps(string $url): array
{
    $props = [];
    test()->get($url)->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    return $props;
}

/**
 * @return array<string, mixed>
 */
function markerList(string $records): array
{
    return markerProps(route("app.{$records}.index", test()->workspace));
}

/**
 * @param  array<string, mixed>  $page
 * @return array<string, mixed>
 */
function markerCell(array $page, People $person, string $code): array
{
    $row = collect($page['rows']['data'])->firstWhere('id', $person->getKey());

    return $row['cells']["custom_attributes.{$code}"] ?? [];
}

/**
 * @param  array<string, mixed>  $page
 * @return array<string, array<string, mixed>>
 */
function markerColumns(array $page): array
{
    return collect($page['table']['columns'])->keyBy('original')->all();
}

/**
 * @param  array<string, mixed>  $draft
 */
function markerSave(People $person, array $draft): void
{
    $form = test()->getJson(route('app.records.forms.edit', ['workspace' => test()->workspace, 'records' => 'people', 'entity' => 'people', 'record' => $person]))->assertOk()->json();

    test()->putJson(route('app.records.forms.update', ['workspace' => test()->workspace, 'records' => 'people', 'entity' => 'people', 'record' => $person]), [
        ...$form['values'],
        ...$draft,
        'custom_attributes' => [...$form['values']['custom_attributes'], ...$draft['custom_attributes'] ?? []],
        'originals' => $form['originals'],
    ])->assertOk();
}
