<?php

declare(strict_types=1);

use App\Data\AiSettings;
use App\Filament\Pages\Workspace\CustomAttributes as CustomAttributesPage;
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
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Prompts\AgentPrompt;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\MeteredAiCredits;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\CustomAttributes\Filament\Integration\Support\ValueMenuTarget;
use Relaticle\CustomAttributes\Livewire\ValueMenu;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\RunAutofill;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillType;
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
    AutofillType::class,
    FillWithAi::class,
    MeteredAiCredits::class,
    RecordFactsQuery::class,
    RunAutofill::class,
    SourceMark::class,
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

it('offers each type only on its attribute types', function (string $type, array $offered): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', $type);

    $form = mappingForm($attribute);

    if ($offered === []) {
        $form->assertFormFieldHidden('settings.additional.autofill.enabled');

        return;
    }

    $form->fillForm(['settings.additional.autofill.enabled' => true])
        ->assertFormFieldExists('settings.additional.autofill.type', fn (Select $select): bool => array_keys($select->getOptions()) === $offered);
})->with([
    'text' => ['text', ['web_agent', 'prompt_completion', 'summarize']],
    'number' => ['number', ['web_agent', 'prompt_completion']],
    'currency' => ['currency', ['web_agent', 'prompt_completion']],
    'select' => ['select', ['classify']],
    'multi-select' => ['multi-select', ['classify']],
    'date' => ['date', []],
    'email' => ['email', []],
    'phone' => ['phone', []],
    'link' => ['link', []],
    'toggle' => ['toggle', []],
]);

it('hides Web agent while the workspace web search switch is off', function (): void {
    $news = mappingAttribute($this->workspace, 'people', 'News', 'text');
    $this->workspace->update(['ai_settings' => AiSettings::from(['web_search' => false])]);

    mappingForm($news)
        ->fillForm(['settings.additional.autofill.enabled' => true])
        ->assertFormFieldExists('settings.additional.autofill.type', fn (Select $select): bool => array_keys($select->getOptions()) === ['prompt_completion', 'summarize']);
});

it('saves a type, its prompt and its checkboxes from the form', function (): void {
    $focus = mappingAttribute($this->workspace, 'people', 'Focus', 'text');
    $news = mappingAttribute($this->workspace, 'people', 'News', 'text');

    mappingForm($news)
        ->fillForm([
            'settings.additional.autofill.enabled' => true,
            'settings.additional.autofill.type' => 'web_agent',
            'settings.additional.autofill.prompt' => 'Find the latest news about',
            'settings.additional.autofill.confidence' => false,
        ])
        ->fillForm(['autofill_variable' => $focus->code])
        ->assertSchemaStateSet(['settings.additional.autofill.prompt' => 'Find the latest news about {{focus}}'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($news->fresh()->settings->additional['autofill'])->toBe([
        'enabled' => true, 'type' => 'web_agent', 'prompt' => 'Find the latest news about {{focus}}', 'confidence' => false, 'new_options' => false,
    ]);
});

it('refuses a variable that is not an attribute of the record', function (): void {
    $pitch = mappingAttribute($this->workspace, 'people', 'Pitch', 'text');

    mappingForm($pitch)
        ->fillForm([
            'settings.additional.autofill.enabled' => true,
            'settings.additional.autofill.type' => 'prompt_completion',
            'settings.additional.autofill.prompt' => 'Write a pitch about {{missing}}.',
        ])
        ->callMountedAction()
        ->assertHasFormErrors(['settings.additional.autofill']);

    expect(AutofillSetting::of($pitch->fresh())->on())->toBeFalse();
});

it('converts the settings saved before the four types', function (string $type, array $saved, array $shown): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', $type);
    $attribute->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => $saved])]);

    mappingForm($attribute->fresh())->assertSchemaStateSet(array_combine(
        array_map(static fn (string $key): string => "settings.additional.autofill.{$key}", array_keys($shown)),
        $shown,
    ));
})->with([
    'a prompt with the web' => ['text', ['mode' => 'ai', 'prompt' => 'Find the news.', 'web' => true], ['enabled' => true, 'type' => 'web_agent', 'prompt' => 'Find the news.']],
    'a select' => ['select', ['mode' => 'ai', 'prompt' => 'Pick a tier.', 'web' => true], ['enabled' => true, 'type' => 'classify', 'prompt' => 'Pick a tier.']],
    'any other' => ['number', ['mode' => 'ai', 'prompt' => 'Count the staff.', 'web' => false], ['enabled' => true, 'type' => 'prompt_completion', 'every_attribute' => true]],
    'a type with none left' => ['date', ['mode' => 'ai', 'prompt' => 'Find the founding date.'], []],
]);

it('reads every attribute for a converted prompt completion', function (): void {
    $focus = mappingAttribute($this->workspace, 'people', 'Focus', 'text');
    $staff = mappingAttribute($this->workspace, 'people', 'Staff', 'number');
    $staff->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => 'Count the staff.', 'web' => false]])]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    autofillWrite($person, $focus, 'Rooftop solar');
    AutofillAgent::fake([autofillAnswer(12)]);

    autofillOnPage($person);

    AutofillAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Rooftop solar')
        && $prompt->agent->kind === AutofillType::PromptCompletion);
    expect(mappedValue($person, $staff))->toBe(12);
});

it('lets prompt completion read only its variables', function (): void {
    $focus = mappingAttribute($this->workspace, 'people', 'Focus', 'text');
    $memo = mappingAttribute($this->workspace, 'people', 'Memo', 'text');
    $pitch = autofillAttribute($this->workspace, 'Pitch', kind: AutofillType::PromptCompletion, prompt: 'Write a pitch about {{focus}} for {{name}}.');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    autofillWrite($person, $focus, 'Rooftop solar');
    autofillWrite($person, $memo, 'Memo body');
    AutofillAgent::fake([autofillAnswer('A pitch')]);

    autofillOnPage($person);

    AutofillAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Rooftop solar')
        && str_contains($prompt->prompt, 'Nora Reyes')
        && str_contains($prompt->prompt, 'Write a pitch about [Focus] for [Name].')
        && ! str_contains($prompt->prompt, 'Memo body'));
    expect(mappedValue($person, $pitch))->toBe('A pitch');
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
    AutofillAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->agent->options === ['Startup', 'Enterprise'] && $prompt->agent->kind === AutofillType::Classify);
});

it('creates an option only when new options are allowed', function (bool $allowed, int $options): void {
    $tier = autofillAttribute($this->workspace, 'Tier', 'select', options: ['Startup'], newOptions: $allowed);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('Enterprise')]);

    autofillOnPage($person);

    AutofillAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->agent->newOptions === $allowed);
    expect($tier->options()->count())->toBe($options)
        ->and(mappedValue($person, $tier))->toBe($tier->options()->where('name', 'Enterprise')->value('id'));
})->with([
    'allowed' => [true, 2],
    'not allowed' => [false, 1],
]);

it('charges 10 credits for web agent and 1 otherwise', function (string $type, AutofillType $kind, mixed $answer, int $credits): void {
    autofillMeter($this->workspace, 100);
    $attribute = autofillAttribute($this->workspace, 'Answer', $type, kind: $kind, options: ['Startup']);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer($answer)]);

    autofillOnPage($person);

    expect(autofillLedger($this->workspace)->sole()->credits_charged)->toBe($credits)
        ->and(AiCreditBalance::query()->where('workspace_id', $this->workspace->getKey())->value('credits_remaining'))->toBe(100 - $credits)
        ->and(mappedValue($person, $attribute))->not->toBeNull();
})->with([
    'web agent' => ['text', AutofillType::WebAgent, 'Opened a second office.', 10],
    'prompt completion' => ['number', AutofillType::PromptCompletion, 42, 1],
    'summarize record' => ['text', AutofillType::Summarize, 'Runs a solar installer.', 1],
    'classify record' => ['select', AutofillType::Classify, 'Startup', 1],
]);

it('refunds a blank text answer', function (): void {
    autofillMeter($this->workspace, 100);
    $summary = autofillAttribute($this->workspace, 'Summary');
    $blank = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    $filled = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer(null), autofillAnswer('Runs a solar installer.')]);

    autofillOnPage($blank);
    autofillOnPage($filled);

    expect(autofillLedger($this->workspace))->toHaveCount(1)
        ->and(autofillLedger($this->workspace)->sole()->credits_charged)->toBe(1)
        ->and(AiCreditBalance::query()->where('workspace_id', $this->workspace->getKey())->value('credits_remaining'))->toBe(99)
        ->and(mappedValue($filled, $summary))->toBe('Runs a solar installer.')
        ->and(mappedValue($blank, $summary))->toBeNull();
});

it('charges an unmatched classification', function (): void {
    autofillMeter($this->workspace, 100);
    $tier = autofillAttribute($this->workspace, 'Tier', 'select', options: ['Startup', 'Enterprise']);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('Unicorn')]);

    autofillOnPage($person);

    expect(autofillLedger($this->workspace)->sole()->credits_charged)->toBe(1)
        ->and(mappedValue($person, $tier))->toBeNull()
        ->and(autofillRow($person, $tier)->status)->toBe(EnrichmentStatus::NoMatch);
});

it('gives the web agent at most 3 searches and 3 page reads', function (): void {
    autofillMeter($this->workspace, 100);
    $news = autofillAttribute($this->workspace, 'News', kind: AutofillType::WebAgent);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    Http::fake(['api.anthropic.com/*' => Http::response([
        'id' => 'msg_autofill', 'type' => 'message', 'role' => 'assistant', 'model' => $this->model,
        'content' => [
            ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search', 'input' => ['query' => 'Nora Reyes']],
            ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => []],
            ['type' => 'text', 'text' => json_encode(autofillAnswer('Opened a second office.', 0.7, ['https://news.example.test/nora']))],
        ],
        'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 11485, 'output_tokens' => 199],
    ])]);

    autofillOnPage($person);

    expect(autofillLedger($this->workspace)->sole())->credits_charged->toBe(10)->input_tokens->toBe(11485)
        ->and(mappedValue($person, $news))->toBe('Opened a second office.');
    Http::assertSent(fn (Request $request): bool => collect($request['tools'] ?? [])->pluck('max_uses', 'name')->all() === ['web_search' => 3, 'web_fetch' => 3]
        && isset($request['output_config']));
});

it('queues only what the balance covers and says so', function (): void {
    autofillMeter($this->workspace, 10);
    $news = autofillAttribute($this->workspace, 'News', kind: AutofillType::WebAgent);
    $first = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $second = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    AutofillAgent::fake([autofillAnswer('Only one')]);

    autofillSelection([$first, $second], $news)->assertNotified(__('enrichment::enrichment.autofill.partial', ['queued' => 1, 'count' => 2]));

    AutofillAgent::assertPromptedTimes(1);
    expect(Enrichment::query()->where('kind', EnrichmentKind::AttributesAutofill)->count())->toBe(1);
});

it('refuses in the job when the balance fell below the price', function (): void {
    autofillMeter($this->workspace, 10);
    $news = autofillAttribute($this->workspace, 'News', kind: AutofillType::WebAgent);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake();
    Queue::fake();

    autofillOnPage($person);
    AiCreditBalance::query()->where('workspace_id', $this->workspace->getKey())->update(['credits_remaining' => 9]);
    Queue::pushed(FillWithAi::class)->each(fn (FillWithAi $job): mixed => app()->call([$job, 'handle']));

    AutofillAgent::assertNeverPrompted();
    expect(autofillRow($person, $news))->status->toBe(EnrichmentStatus::Failed)->error->toBe('credits')
        ->and(autofillLedger($this->workspace)->isEmpty())->toBeTrue()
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

it('keeps a value cleared from the value menu empty, whoever wrote it', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $filled = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $typed = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    AutofillAgent::fake([autofillAnswer('Filled by AI'), autofillAnswer('Second answer'), autofillAnswer('Third answer')]);
    autofillOnPage($filled);
    expect(mappedValue($filled, $summary))->toBe('Filled by AI');

    livewire(ValueMenu::class)->call('paste', ValueMenuTarget::key($typed), $summary->id, 'Typed by a member')->assertReturned(true);
    foreach ([$filled, $typed] as $person) {
        livewire(ValueMenu::class)->call('clear', ValueMenuTarget::key($person), $summary->id)->assertReturned(true);
    }
    autofillOnPage($filled);
    autofillSelection([$filled, $typed], $summary);

    AutofillAgent::assertPromptedTimes(1);
    expect(mappedValue($filled, $summary))->toBeNull()
        ->and(mappedValue($typed, $summary))->toBeNull();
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
    expect(autofillLedger($this->workspace))->toHaveCount(2)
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
    expect($type === 'multi-select' ? collect($value)->map(fn (mixed $id): ?string => $names[$id] ?? null)->all() : $value)->toBe($stored);
})->with([
    'multi-select' => ['multi-select', ['Solar', 'Wind'], ['Hydro'], ['Hydro']],
    'currency' => ['currency', 1500, 2500.5, 2500.5],
    'number' => ['number', 12, 40, 40],
    'text' => ['text', 'First answer', 'Second answer', 'Second answer'],
]);

it('never offers email or phone attributes', function (string $type): void {
    $text = mappingAttribute($this->workspace, 'people', 'Notes summary', 'text');
    $contact = mappingAttribute($this->workspace, 'people', 'Backup contact', $type);
    $contact->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => 'Find it.', 'web' => false]])]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');

    mappingForm($text)->assertFormFieldVisible('settings.additional.autofill.enabled');
    mappingForm($contact)->assertFormFieldHidden('settings.additional.autofill.enabled');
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
    expect(mappedValue($person, $summary))->toBe('A summary');
});

it('runs without web tools when the workspace switched web search off', function (): void {
    $news = autofillAttribute($this->workspace, 'News', kind: AutofillType::WebAgent);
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
    'prose for a number' => ['number', 'About forty'],
    'a text of 2,001 characters' => ['text', str_repeat('a', AttributesAutofill::MAX_TEXT + 1)],
]);

it('states the records and credits before a column run', function (): void {
    autofillMeter($this->workspace, 200);
    $news = autofillAttribute($this->workspace, 'News', kind: AutofillType::WebAgent);
    $typed = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    autofillWrite($typed, $news, 'Typed by a member');
    foreach (range(1, 15) as $number) {
        enrichablePerson($this->user, "person{$number}@example.test", "Person {$number}");
    }
    AutofillAgent::fake(array_fill(0, 15, autofillAnswer('Opened a second office.')));

    livewire(ListPeople::class)
        ->mountAction(TestAction::make('autofillColumn')->arguments(['attribute' => $news->getKey()]))
        ->assertMountedActionModalSee(['Recalculate values', 'By confirming the recalculation, 15 records will be updated.', '150 credits will be used'])
        ->callMountedAction()
        ->assertNotified(autofillRequested(15))
        ->assertDispatched('value-action-started');

    AutofillAgent::assertPromptedTimes(15);
    expect(autofillLedger($this->workspace)->sum('credits_charged'))->toBe(150)
        ->and(mappedValue($typed, $news))->toBe('Typed by a member');
});

it('recalculates the chosen values from the value menu and reads AI is thinking until they land', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $first = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $second = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    $keys = [ValueMenuTarget::key($first), ValueMenuTarget::key($second)];
    $thinking = 'data-value-pending="'.__('enrichment::enrichment.autofill.thinking').'"';
    AutofillAgent::fake([autofillAnswer('First summary'), autofillAnswer('Second summary')]);
    Queue::fake();
    $table = livewire(ListPeople::class)->assertSeeHtml('data-value-actions="autofill"')->assertDontSeeHtml($thinking);

    livewire(ValueMenu::class)
        ->call('act', 'autofill', $keys, (string) $summary->getKey())
        ->assertReturned(true)
        ->assertDispatched('value-action-started', attribute: (string) $summary->getKey(), records: $keys)
        ->assertNotified(autofillRequested(2));
    $table->dispatch('value-action-started', attribute: (string) $summary->getKey(), records: $keys)->assertSeeHtml($thinking);

    Queue::pushed(FillWithAi::class)->each(fn (FillWithAi $job): mixed => app()->call([$job, 'handle']));

    $table->call('$refresh')->assertDontSeeHtml($thinking)->assertSee(['First summary', 'Second summary']);
});

it('offers Recalculate with AI and the hover button only on an empty or AI value', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $typed = enrichablePerson($this->user, 'ray@example.test', 'Ray Okafor');
    autofillWrite($typed, $summary, 'Typed by a member');
    $empty = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');

    $html = livewire(ListPeople::class)->html();

    expect(substr_count($html, 'data-value-actions="autofill"'))->toBe(2)
        ->and(substr_count($html, 'data-value-hover="autofill"'))->toBe(1)
        ->and($html)->toContain('data-value-menu-record="'.ValueMenuTarget::key($empty).'"');
});

it('shows the confidence dot only when confidence levels are on', function (bool $on): void {
    $news = autofillAttribute($this->workspace, 'News', kind: AutofillType::WebAgent, confidence: $on);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('Opened a second office.', 0.9, ['https://news.example.test/nora'], 'The company blog says so.')]);

    autofillOnPage($person);

    $html = livewire(ListPeople::class)->assertSee('Opened a second office.')->html();
    expect(str_contains($html, 'data-confidence="high"'))->toBe($on)
        ->and(str_contains($html, 'data-confidence-reasoning="The company blog says so."'))->toBe($on)
        ->and(str_contains($html, 'https:\/\/news.example.test\/nora') || str_contains($html, 'https://news.example.test/nora'))->toBe($on)
        ->and(CustomAttributeValue::query()->where('custom_attribute_id', $news->getKey())->sole())
        ->confidence->toBe(0.9)->reasoning->toBe('The company blog says so.')->citations->toBe(['https://news.example.test/nora']);
})->with([
    'on' => [true],
    'off' => [false],
]);

it('reads the confidence of every row without a query of its own', function (): void {
    $news = autofillAttribute($this->workspace, 'News', kind: AutofillType::WebAgent);
    foreach (range(1, 5) as $number) {
        autofillWrite(enrichablePerson($this->user, "person{$number}@example.test", "Person {$number}"), $news, "News {$number}");
    }
    $renderQueryCount = function (): int {
        livewire(ListPeople::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        livewire(ListPeople::class)->assertSee(['News 1', 'News 5']);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $plain = $renderQueryCount();
    CustomAttributeValue::query()->where('custom_attribute_id', $news->getKey())->update([
        'source' => WriteSource::Ai->value, 'confidence' => 0.5, 'reasoning' => 'Read on the web.', 'citations' => json_encode(['https://news.example.test']),
    ]);

    livewire(ListPeople::class)->assertSeeHtml('data-confidence="medium"');
    expect($renderQueryCount())->toBe($plain);
});

it('hides the type and the run actions without the entitlement', function (): void {
    withHostedBilling();
    config(['hq.workspace_id' => Workspace::factory()->create()->getKey()]);
    $summary = autofillAttribute($this->workspace, 'Summary');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');

    mappingForm($summary)->assertFormFieldHidden('settings.additional.autofill.enabled');
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionDoesNotExist(autofillRecordAction());
    livewire(ListPeople::class)
        ->assertActionHidden(TestAction::make('autofillColumn')->arguments(['attribute' => $summary->getKey()]))
        ->assertActionHidden(TestAction::make('autofillSettings')->arguments(['attribute' => $summary->getKey()]))
        ->assertActionHidden(TestAction::make('autofillSelected')->table()->bulk())
        ->assertDontSeeHtml('data-value-actions=');

    config(['hq.workspace_id' => $this->workspace->getKey()]);

    mappingForm($summary)->assertFormFieldVisible('settings.additional.autofill.enabled');
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionVisible(autofillRecordAction());
    livewire(ListPeople::class)->assertActionVisible(TestAction::make('autofillColumn')->arguments(['attribute' => $summary->getKey()]));
});

it('opens the attribute form from AI autofill settings', function (): void {
    $summary = autofillAttribute($this->workspace, 'Summary');
    $query = ['action' => 'editField', 'actionArguments' => ['fieldId' => (string) $summary->getKey()], 'actionComponent' => 'fields'];

    livewire(ListPeople::class)
        ->callAction(TestAction::make('autofillSettings')->arguments(['attribute' => $summary->getKey()]))
        ->assertRedirect(CustomAttributesPage::getUrl(['currentEntityType' => 'people', ...$query]));

    Livewire::withQueryParams($query)
        ->test('manage-fields-table', ['entityType' => 'people'])
        ->call('mountDefaultActions')
        ->assertSet('mountedActions.0.name', 'editField')
        ->assertSchemaStateSet(['settings.additional.autofill.type' => 'summarize']);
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

it('shows the confidence, the reasoning and the sources on the record', function (): void {
    autofillAttribute($this->workspace, 'Summary', kind: AutofillType::WebAgent);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    AutofillAgent::fake([autofillAnswer('A summary', 0.82, ['https://news.example.test/nora', 'javascript:alert(1)'], 'Two articles agree.')]);

    autofillOnPage($person);

    livewire(ViewPeople::class, ['record' => $person->id])
        ->mountAction(autofillRecordAction())
        ->assertMountedActionModalSeeHtml('data-autofill-confidence="high"')
        ->assertMountedActionModalSee('Two articles agree.')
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

dataset('autofill stopped', [
    'switched off' => [fn (CustomAttribute $attribute): bool => $attribute->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['enabled' => false]])])],
    'deleted' => [fn (CustomAttribute $attribute): ?bool => $attribute->delete()],
]);

function autofillAttribute(
    Workspace $workspace,
    string $name,
    string $type = 'text',
    ?AutofillType $kind = null,
    ?string $prompt = null,
    array $options = [],
    bool $confidence = true,
    bool $newOptions = false,
): CustomAttribute {
    $attribute = mappingAttribute($workspace, 'people', $name, $type);
    foreach ($options as $order => $option) {
        $attribute->options()->create(['tenant_id' => $workspace->getKey(), 'name' => $option, 'sort_order' => $order]);
    }

    $kind ??= match ($type) {
        'select', 'multi-select' => AutofillType::Classify,
        'text', 'textarea' => AutofillType::Summarize,
        default => AutofillType::PromptCompletion,
    };
    $attribute->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => [
        'enabled' => true, 'type' => $kind->value, 'prompt' => $prompt ?? "Fill {$name}.", 'confidence' => $confidence, 'new_options' => $newOptions,
    ]])]);

    return $attribute->fresh('options');
}

function autofillAnswer(mixed $value, float $confidence = 0.8, array $sources = [], string $reasoning = ''): array
{
    return ['value' => $value, 'confidence' => $confidence, 'reasoning' => $reasoning, 'sources' => $sources];
}

function autofillRequested(int $values): Notification
{
    return Notification::make()->success()->title(__('enrichment::enrichment.autofill.requested'))
        ->body(trans_choice('enrichment::enrichment.autofill.recalculating', $values, ['count' => $values]));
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

function autofillLedger(Workspace $workspace): Collection
{
    return AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->where('type', 'autofill')->get();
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
