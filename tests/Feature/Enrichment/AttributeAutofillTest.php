<?php

declare(strict_types=1);

use App\Contracts\AiCredits;
use App\Data\AiSettings;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributeMerger;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Prompts\AgentPrompt;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\MeteredAiCredits;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\RemoveEnrichedData;
use Relaticle\Enrichment\Actions\RunAutofill;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\AutofillActions;
use Relaticle\Enrichment\Filament\AutofillFormSection;
use Relaticle\Enrichment\Jobs\FillWithAi;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Queries\AutofillQuery;
use Relaticle\Enrichment\Queries\RecordFactsQuery;

mutates(
    AttributesAutofill::class,
    AutofillActions::class,
    AutofillAgent::class,
    AutofillFormSection::class,
    AutofillQuery::class,
    AutofillSetting::class,
    FillWithAi::class,
    MeteredAiCredits::class,
    RecordFactsQuery::class,
    RemoveEnrichedData::class,
    RunAutofill::class,
);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->model = 'claude-haiku-4-5-20251001';
});

it('answers a select attribute with one of its options or blank', function (): void {
    $tier = autofillAttribute($this->workspace, 'Tier', 'select', options: ['Startup', 'Enterprise']);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('Unicorn'), autofillAnswer('enterprise')]);

    autofillOnPage($person);

    expect(mappedValue($person, $tier))->toBeNull()
        ->and($tier->options()->count())->toBe(2)
        ->and(autofillRow($person, $tier)->status)->toBe(EnrichmentStatus::NoMatch);

    autofillOnPage($person);

    expect(mappedValue($person, $tier))->toBe($tier->options()->where('name', 'Enterprise')->value('id'))
        ->and($tier->options()->count())->toBe(2);
    AutofillAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->agent->options === ['Startup', 'Enterprise']);
});

it('charges one credit for a plain fill and nothing for a blank one', function (): void {
    autofillMeter($this->workspace, 100);
    $summary = autofillAttribute($this->workspace, 'Summary');
    $blank = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    $filled = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer(null), autofillAnswer('Runs a solar installer.')]);

    autofillOnPage($blank);
    autofillOnPage($filled);

    $ledger = AiCreditTransaction::query()->where('workspace_id', $this->workspace->getKey())->where('type', 'autofill')->get();
    expect($ledger)->toHaveCount(1)
        ->and($ledger->sole()->credits_charged)->toBe(1)
        ->and(resolve(AiCredits::class)->quote($this->model, false))->toBe(1)
        ->and(AiCreditBalance::query()->where('workspace_id', $this->workspace->getKey())->value('credits_remaining'))->toBe(99)
        ->and(mappedValue($filled, $summary))->toBe('Runs a solar installer.')
        ->and(mappedValue($blank, $summary))->toBeNull();
});

it('charges the web price when it searched', function (int $searched, ?string $answer, Closure $price): void {
    autofillMeter($this->workspace, 100);
    $news = autofillAttribute($this->workspace, 'News', web: true);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $searches = array_merge(...array_map(static fn (int $call): array => [
        ['type' => 'server_tool_use', 'id' => "srvtoolu_{$call}", 'name' => 'web_search', 'input' => ['query' => 'Nora Reyes']],
        ['type' => 'web_search_tool_result', 'tool_use_id' => "srvtoolu_{$call}", 'content' => []],
    ], range(1, $searched)));
    Http::fake(['api.anthropic.com/*' => Http::response([
        'id' => 'msg_autofill', 'type' => 'message', 'role' => 'assistant', 'model' => $this->model,
        'content' => [...$searches, ['type' => 'text', 'text' => json_encode(autofillAnswer($answer, 0.7, ['https://news.example.test/nora']))]],
        'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 11485, 'output_tokens' => 199],
    ])]);

    autofillOnPage($person);

    $charge = AiCreditTransaction::query()->where('workspace_id', $this->workspace->getKey())->where('type', 'autofill')->sole();
    expect($charge->credits_charged)->toBe($price->call($this))
        ->and($charge->credits_charged)->toBeGreaterThan(resolve(AiCredits::class)->quote($this->model, false))
        ->and($charge->input_tokens)->toBe(11485)
        ->and(mappedValue($person, $news))->toBe($answer);
    Http::assertSent(fn (Request $request): bool => collect($request['tools'] ?? [])->pluck('max_uses', 'name')->all() === ['web_search' => 3, 'web_fetch' => 3]
        && isset($request['output_config']));
})->with([
    'three searches' => [3, 'Opened a second office.', fn (): int => resolve(AiCredits::class)->quote($this->model, true)],
    'one search' => [1, 'Opened a second office.', fn (): int => resolve(AiCredits::class)->quote($this->model, false) + config('chat.web_search_credit_cost')],
    'a blank answer after one search' => [1, null, fn (): int => resolve(AiCredits::class)->quote($this->model, false) + config('chat.web_search_credit_cost')],
]);

it('queues only what the balance covers and says so', function (): void {
    autofillMeter($this->workspace, 10);
    $news = autofillAttribute($this->workspace, 'News', web: true);
    $first = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $second = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    AutofillAgent::fake([autofillAnswer('Only one')]);

    expect(resolve(AiCredits::class)->quote($this->model, true))->toBe(7);
    autofillSelection([$first, $second], $news)->assertNotified(__('enrichment::enrichment.autofill.partial', ['queued' => 1, 'count' => 2]));

    AutofillAgent::assertPromptedTimes(1);
    expect(Enrichment::query()->where('kind', EnrichmentKind::AttributesAutofill)->count())->toBe(1);
});

it('refuses in the job when the balance fell below the quote', function (): void {
    autofillMeter($this->workspace, 10);
    $news = autofillAttribute($this->workspace, 'News', web: true);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake();
    Queue::fake();

    autofillOnPage($person);
    AiCreditBalance::query()->where('workspace_id', $this->workspace->getKey())->update(['credits_remaining' => 6]);
    Queue::pushed(FillWithAi::class)->each(fn (FillWithAi $job): mixed => app()->call([$job, 'handle']));

    AutofillAgent::assertNeverPrompted();
    expect(autofillRow($person, $news))->status->toBe(EnrichmentStatus::Failed)->error->toBe('credits')
        ->and(AiCreditTransaction::query()->where('workspace_id', $this->workspace->getKey())->where('type', 'autofill')->exists())->toBeFalse()
        ->and(autofillWritten($person, $news))->toBeFalse();
});

it('refuses before the run on an empty balance', function (): void {
    autofillMeter($this->workspace, 0);
    $summary = autofillAttribute($this->workspace, 'Summary');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake();

    autofillOnPage($person)->assertNotified(__('enrichment::enrichment.autofill.credits'));

    AutofillAgent::assertNeverPrompted();
    expect(Enrichment::query()->where('kind', EnrichmentKind::AttributesAutofill)->exists())->toBeFalse()
        ->and(mappedValue($person, $summary))->toBeNull();
});

it('fills only an empty value', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $typed = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    autofillWrite($typed, $summary, 'Typed by a member');
    $empty = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('Filled by AI')]);

    autofillSelection([$typed, $empty], $summary);

    AutofillAgent::assertPromptedTimes(1);
    expect(mappedValue($typed, $summary))->toBe('Typed by a member')
        ->and(mappedValue($empty, $summary))->toBe('Filled by AI');
});

it('replaces only its own value on Run again', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $own = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $rela = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    CustomAttributes::writing(WriteSource::Ai, fn (): mixed => autofillWrite($rela, $summary, 'Written by Rela'));
    $typed = enrichablePerson($this->user, 'sam@example.test', 'Sam Thomas');
    autofillWrite($typed, $summary, 'Typed by a member');
    AutofillAgent::fake([autofillAnswer('First answer'), autofillAnswer('Second answer')]);

    autofillSelection([$own, $rela, $typed], $summary);
    autofillSelection([$own, $rela, $typed], $summary);

    AutofillAgent::assertPromptedTimes(2);
    expect(mappedValue($own, $summary))->toBe('Second answer')
        ->and(mappedValue($rela, $summary))->toBe('Written by Rela')
        ->and(mappedValue($typed, $summary))->toBe('Typed by a member')
        ->and(autofillRow($own, $summary)->attempt)->toBe(2);
});

it('charges again when a row that failed after its charge runs again', function (): void {
    autofillMeter($this->workspace, 100);
    $summary = autofillAttribute($this->workspace, 'Summary');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('First answer'), autofillAnswer('Second answer')]);

    autofillOnPage($person);
    autofillRow($person, $summary)->update(['status' => EnrichmentStatus::Failed, 'error' => 'failed']);
    autofillOnPage($person);

    AutofillAgent::assertPromptedTimes(2);
    expect(AiCreditTransaction::query()->where('workspace_id', $this->workspace->getKey())->where('type', 'autofill')->count())->toBe(2)
        ->and(mappedValue($person, $summary))->toBe('Second answer');
});

it('runs again over its own value of every shape', function (string $type, mixed $first, mixed $second, mixed $stored): void {
    $attribute = autofillAttribute($this->workspace, 'Answer', $type, options: ['Solar', 'Wind', 'Hydro']);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer($first), autofillAnswer($second)]);

    autofillOnPage($person);
    autofillOnPage($person);

    AutofillAgent::assertPromptedTimes(2);
    $value = mappedValue($person, $attribute);
    $names = $attribute->options->pluck('name', 'id');
    expect(match ($type) {
        'multi-select' => collect($value)->map(fn (mixed $id): ?string => $names[$id] ?? null)->all(),
        'date' => $value?->toDateString(),
        'link' => collect($value)->all(),
        default => $value,
    })->toBe($stored);
})->with([
    'link' => ['link', 'https://first.example.test', 'https://second.example.test', ['https://second.example.test']],
    'multi-select' => ['multi-select', ['Solar', 'Wind'], ['Hydro'], ['Hydro']],
    'currency' => ['currency', 1500, 2500.5, 2500.5],
    'date' => ['date', '2026-03-01', '2026-04-02', '2026-04-02'],
]);

it('never offers email or phone attributes', function (string $type): void {
    $text = mappingAttribute($this->workspace, 'people', 'Notes summary', 'text');
    $contact = mappingAttribute($this->workspace, 'people', 'Backup contact', $type);
    $contact->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => 'Find it.', 'web' => false]])]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');

    mappingForm($text)->assertFormFieldExists('settings.additional.autofill.mode', fn (Radio $mode): bool => array_key_exists('ai', $mode->getOptions()));
    mappingForm($contact)->assertFormFieldHidden('settings.additional.autofill.mode');
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionDoesNotExist(autofillRecordAction());
})->with(['email', 'phone']);

it('keeps notes, emails, encrypted attributes and the stored profile out of the prompt', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $plain = mappingAttribute($this->workspace, 'people', 'Focus', 'text');
    $secret = mappingAttribute($this->workspace, 'people', 'Private memo', 'text');
    $secret->update(['settings' => new CustomAttributeSettingsData(encrypted: true)]);
    $person = enrichablePerson($this->user, 'nora@secret.test', 'Nora Reyes');
    autofillWrite($person, $plain, 'Plain fact about solar');
    autofillWrite($person, $secret, 'encrypted-secret');
    $person->notes()->attach(Note::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'note-secret']));
    storedProfile($person, ['headline' => 'profile-secret']);
    AutofillAgent::fake([autofillAnswer('A summary')]);

    autofillOnPage($person);

    AutofillAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Plain fact about solar')
        && str_contains($prompt->prompt, 'Nora Reyes')
        && ! Str::contains($prompt->prompt, ['nora@secret.test', 'Private memo', 'encrypted-secret', 'note-secret', 'profile-secret']));
});

it('runs without web tools when the workspace switched web search off', function (): void {
    $news = autofillAttribute($this->workspace, 'News', web: true);
    $first = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $second = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    AutofillAgent::fake([autofillAnswer('With the web'), autofillAnswer('Without the web')]);

    autofillOnPage($first);
    $this->workspace->update(['ai_settings' => AiSettings::from(['web_search' => false])]);
    autofillOnPage($second);

    AutofillAgent::assertPrompted(fn (AgentPrompt $prompt): bool => count([...$prompt->agent->tools()]) === 2 && str_contains($prompt->prompt, 'Nora Reyes'));
    AutofillAgent::assertPrompted(fn (AgentPrompt $prompt): bool => [...$prompt->agent->tools()] === [] && str_contains($prompt->prompt, 'Ray Okafor'));
    expect(mappedValue($second, $news))->toBe('Without the web');
});

it('stores blank for an answer the attribute cannot hold', function (string $type, mixed $answer): void {
    $attribute = autofillAttribute($this->workspace, 'Answer', $type);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer($answer)]);

    autofillOnPage($person);

    AutofillAgent::assertPromptedTimes(1);
    expect(mappedValue($person, $attribute))->toBeNull()
        ->and(autofillRow($person, $attribute)->status)->toBe(EnrichmentStatus::NoMatch);
})->with([
    'prose for a date' => ['date', 'Sometime next spring'],
    'a text of 2,001 characters' => ['text', str_repeat('a', AttributesAutofill::MAX_TEXT + 1)],
]);

it('states the credits before a column run', function (): void {
    autofillMeter($this->workspace, 100);
    $summary = autofillAttribute($this->workspace, 'Summary');
    $typed = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    autofillWrite($typed, $summary, 'Typed by a member');
    enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    enrichablePerson($this->user, 'sam@example.test', 'Sam Thomas');
    $credits = 2 * resolve(AiCredits::class)->quote($this->model, false);
    AutofillAgent::fake([autofillAnswer('One'), autofillAnswer('Two')]);

    livewire(ListPeople::class)
        ->mountAction('autofillColumn')
        ->fillForm(['attribute' => $summary->getKey()])
        ->assertMountedActionModalSee(trans_choice('enrichment::enrichment.autofill.cost', 2, ['count' => 2, 'credits' => $credits]))
        ->callMountedAction();

    AutofillAgent::assertPromptedTimes(2);
    expect(AiCreditTransaction::query()->where('workspace_id', $this->workspace->getKey())->where('type', 'autofill')->sum('credits_charged'))->toBe($credits)
        ->and(mappedValue($typed, $summary))->toBe('Typed by a member');
});

it('hides With AI and the run actions without the entitlement', function (): void {
    withHostedBilling();
    config(['hq.workspace_id' => Workspace::factory()->create()->getKey()]);
    $summary = autofillAttribute($this->workspace, 'Summary');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');

    mappingForm($summary)->assertFormFieldHidden('settings.additional.autofill.mode');
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionDoesNotExist(autofillRecordAction());
    livewire(ListPeople::class)
        ->assertActionHidden('autofillColumn')
        ->assertActionHidden(TestAction::make('autofillSelected')->table()->bulk());

    config(['hq.workspace_id' => $this->workspace->getKey()]);

    mappingForm($summary)->assertFormFieldExists('settings.additional.autofill.mode', fn (Radio $mode): bool => array_key_exists('ai', $mode->getOptions()));
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionVisible(autofillRecordAction());
});

it('refuses attributes.autofill over REST and MCP with a validation error', function (): void {
    config([
        'enrichment.allowance' => 500, 'enrichment.live' => true, 'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42, 'enrichment.treg.daily_micro' => 100000,
    ]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $payload = ['kind' => EnrichmentKind::AttributesAutofill->value, 'record_ids' => [$person->id]];
    enrichmentOverApi($this->user);

    $this->postJson('/api/v1/enrichments', $payload)->assertUnprocessable()->assertJsonValidationErrors(['kind']);
    $this->getJson('/api/v1/enrichments?kind=attributes.autofill')->assertUnprocessable()->assertJsonValidationErrors(['kind']);
    enrichmentCall('request-enrichment', $payload)->assertOk()->assertJsonPath('result.isError', true);

    expect(Enrichment::query()->withoutGlobalScopes()->exists())->toBeFalse();
});

it('removes the rows of a deleted attribute', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('A summary')]);
    autofillOnPage($person);
    expect(autofillRow($person, $summary)->status)->toBe(EnrichmentStatus::Applied);

    livewire('manage-fields-table', ['entityType' => 'people'])
        ->callAction('deactivateField', arguments: ['fieldId' => $summary->getKey()])
        ->callAction('deleteField', arguments: ['fieldId' => $summary->getKey()]);

    expect(CustomAttribute::query()->whereKey($summary->getKey())->exists())->toBeFalse()
        ->and(Enrichment::query()->where('kind', EnrichmentKind::AttributesAutofill)->exists())->toBeFalse();
});

it('shows the confidence and the sources on the record', function (): void {
    autofillAttribute($this->workspace, 'Summary', web: true);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('A summary', 0.82, ['https://news.example.test/nora', 'javascript:alert(1)'])]);

    autofillOnPage($person);

    livewire(ViewPeople::class, ['record' => $person->id])
        ->mountAction(autofillRecordAction())
        ->assertMountedActionModalSee(__('enrichment::enrichment.autofill.confidence', ['percent' => 82]))
        ->assertMountedActionModalSeeHtml('href="https://news.example.test/nora"')
        ->assertMountedActionModalDontSee('javascript:alert(1)');
});

it('writes nothing after the setting is switched off or its attribute deleted', function (Closure $change): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('Too late')]);
    Queue::fake();

    autofillOnPage($person);
    $change($summary);
    Queue::pushed(FillWithAi::class)->each(fn (FillWithAi $job): mixed => app()->call([$job, 'handle']));

    AutofillAgent::assertNeverPrompted();
    expect(autofillWritten($person, $summary))->toBeFalse()
        ->and(Enrichment::query()->where('kind', EnrichmentKind::AttributesAutofill)->whereIn('status', [EnrichmentStatus::Queued, EnrichmentStatus::Applied])->exists())->toBeFalse();
})->with('autofill stopped');

it('writes nothing when the setting is switched off during the model call', function (Closure $change): void {
    Exceptions::fake();
    $summary = autofillAttribute($this->workspace, 'Summary');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([function () use ($change, $summary): array {
        $change($summary);

        return autofillAnswer('Too late');
    }]);

    autofillOnPage($person);

    AutofillAgent::assertPromptedTimes(1);
    Exceptions::assertNothingReported();
    expect(autofillWritten($person, $summary))->toBeFalse();
})->with('autofill stopped');

it('leaves a person with only an AI value open to lookups after its removal', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('A summary')]);
    autofillOnPage($person);

    removeEnrichedOnPage($person);

    expect(mappedValue($person, $summary))->toBeNull()
        ->and(DB::table('linkedin_suppressions')->where('workspace_id', $this->workspace->getKey())->exists())->toBeFalse();
});

dataset('autofill stopped', [
    'switched off' => [fn (CustomAttribute $attribute): bool => $attribute->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'off']])])],
    'deleted' => [fn (CustomAttribute $attribute): ?bool => $attribute->delete()],
]);

function autofillAttribute(Workspace $workspace, string $name, string $type = 'text', bool $web = false, array $options = []): CustomAttribute
{
    $attribute = mappingAttribute($workspace, 'people', $name, $type);
    foreach ($options as $order => $option) {
        $attribute->options()->create(['tenant_id' => $workspace->getKey(), 'name' => $option, 'sort_order' => $order]);
    }

    $attribute->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => "Fill {$name}.", 'web' => $web]])]);

    return $attribute->fresh('options');
}

function autofillAnswer(mixed $value, float $confidence = 0.8, array $sources = []): array
{
    return ['value' => $value, 'confidence' => $confidence, 'sources' => $sources];
}

function autofillRecordAction(): TestAction
{
    return TestAction::make('autofill')->schemaComponent('quickActions', schema: 'infolist');
}

function autofillOnPage(People $person): Testable
{
    return livewire(ViewPeople::class, ['record' => $person->id])->callAction(autofillRecordAction());
}

function autofillSelection(array $people, CustomAttribute $attribute): Testable
{
    return livewire(ListPeople::class)
        ->selectTableRecords(array_map(static fn (People $person): string => $person->getKey(), $people))
        ->callAction([['name' => 'autofillSelected', 'context' => ['table' => true, 'bulk' => true]]], data: ['attribute' => $attribute->getKey()]);
}

function autofillWrite(People $person, CustomAttribute $attribute, string $value): bool
{
    $fresh = $person->fresh();

    return $fresh->update(CustomAttributeMerger::merge($fresh, ['custom_attributes' => [$attribute->code => $value]]));
}

function autofillWritten(People $person, CustomAttribute $attribute): bool
{
    return $person->fresh('customAttributeValues.customAttribute')->customAttributeValues
        ->where('custom_attribute_id', $attribute->getKey())
        ->contains(fn (CustomAttributeValue $value): bool => filled($value->getValue()));
}

function autofillRow(People $person, CustomAttribute $attribute): Enrichment
{
    return Enrichment::query()->forRecord($person)->where('custom_attribute_id', $attribute->getKey())->sole();
}

function autofillMeter(Workspace $workspace, int $credits): void
{
    withHostedBilling();
    config(['hq.workspace_id' => $workspace->getKey()]);
    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => $credits, 'credits_used' => 0, 'purchased_credits' => 0,
        'period_starts_at' => now()->startOfMonth(), 'period_ends_at' => now()->endOfMonth(),
    ]);
}
