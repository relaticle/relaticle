<?php

declare(strict_types=1);

use App\Models\CustomAttribute;
use App\Models\People;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Records\Controllers\RecordAutofillController;
use App\Web\Records\Controllers\RecordValueController;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Agents\AutofillAgent;

mutates(RecordAutofillController::class, RecordValueController::class, AttributeController::class);

pest()->group('webkit');

const NEWS_CELL = 'td[data-column="custom_attributes.news"]';

beforeEach(function (): void {
    $this->withVite();

    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->news = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => 'News', 'code' => 'news', 'type' => 'text',
        'active' => true, 'system_defined' => false,
        'settings' => new CustomAttributeSettingsData(additional: ['autofill' => [
            'enabled' => true, 'type' => 'web_agent', 'prompt' => 'Find the latest news.', 'confidence' => true, 'new_options' => false,
        ]]),
    ]);
    $this->nora = People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Nora Reyes']);
    People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Ray Okafor']);
});

it('runs AI autofill from the hover button and offers Recalculate with AI in the value menu', function (): void {
    AutofillAgent::fake([['value' => 'Opened a second office.', 'confidence' => 0.9, 'reasoning' => 'The blog says so.', 'sources' => []]]);
    $cell = companyListRow('Ray Okafor', NEWS_CELL);

    visitAs($this->owner, "/app/{$this->workspace->slug}/people", 1440, 900)
        ->hover($cell)
        ->click(byRole('button', 'Run AI autofill'))
        ->assertSee('AI recalculation requested')
        ->assertSee('1 value is being recalculated')
        ->assertSeeIn($cell, 'Opened a second office.')
        ->rightClick($cell)
        ->assertVisible(byRole('menuitem', 'Recalculate with AI'))
        ->assertNoJavaScriptErrors();
});

it('shows the confidence level, the reasoning and the links when the dot is hovered', function (): void {
    CustomAttributes::writing(
        WriteSource::Ai,
        fn (): bool => $this->nora->update(['custom_attributes' => ['news' => 'Opened a second office.']]),
        confidence: 0.9,
        reasoning: 'The company blog announced it.',
        citations: ['https://news.example.test/nora'],
    );
    $cell = companyListRow('Nora Reyes', NEWS_CELL);
    $dot = "{$cell} >> [data-slot=hover-card-trigger]";
    $card = '[data-slot=confidence]';

    visitAs($this->owner, "/app/{$this->workspace->slug}/people", 1440, 900)
        ->assertVisible($dot)
        ->assertScript("getComputedStyle(document.querySelector('".NEWS_CELL." [data-slot=hover-card-trigger] > span')).backgroundColor !== 'rgba(0, 0, 0, 0)'", true)
        ->hover($dot)
        ->assertSeeIn($card, 'Confidence level')
        ->assertSeeIn($card, 'High')
        ->assertSeeIn($card, 'The company blog announced it.')
        ->assertAttribute("{$card} >> ".byRole('link', 'news.example.test'), 'href', 'https://news.example.test/nora')
        ->hover(byRole('button', 'Import / Export'))
        ->assertMissing($card)
        ->rightClick($cell)
        ->click(byRole('menuitem', 'View confidence'))
        ->assertSeeIn($card, 'The company blog announced it.')
        ->keys(':focus', 'Escape')
        ->assertMissing($card)
        ->assertNoJavaScriptErrors();
});

it('inserts a variable chip from Use variable and from typing a brace, with a fallback', function (): void {
    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => 'Focus', 'code' => 'focus', 'type' => 'text',
        'active' => true, 'system_defined' => false,
    ]);
    $query = http_build_query(['currentEntityType' => 'people', 'action' => 'editField', 'actionArguments' => ['fieldId' => $this->news->getKey()], 'actionComponent' => 'fields']);
    $editor = '[role=dialog] [contenteditable=true]';
    $written = "document.querySelector('{$editor}').innerText.replace(/\\s+/g, ' ').trim()";
    $chip = "{$editor} [data-variable-path=focus]";
    $option = fn (string $name): string => inRole('listbox', 'Use variable', byRole('option', $name));
    $fallback = inRole('dialog', 'Variable settings', byRole('textbox', 'Fallback'));

    visitAs($this->owner, "/app/{$this->workspace->slug}/workspace/custom-attributes?{$query}", 1440, 900)
        ->assertSeeIn($editor, 'Find the latest news.')
        ->keys($editor, array_fill(0, mb_strlen('latest news.'), 'ArrowLeft'))
        ->click(byRole('button', 'Use variable'))
        ->assertVisible($option('Name'))
        ->typeSlowly($editor, 'foc', 20)
        ->assertMissing($option('Name'))
        ->click($option('Focus'))
        ->assertScript($written, 'Find the { Focus }latest news.')
        ->assertAttributeContains($chip, 'title', 'No fallback set up yet')
        ->typeSlowly($editor, '{', 20)
        ->assertVisible($option('Name'))
        ->keys($editor, 'Enter')
        ->assertScript($written, 'Find the { Focus }{ Name }latest news.')
        ->click($chip)
        ->type($fallback, 'renewables')
        ->keys($fallback, 'Enter')
        ->assertMissing($fallback)
        ->assertAttribute($chip, 'title', 'Focus')
        ->click('[role=dialog] button[type=submit]')
        ->assertMissing('[role=dialog]')
        ->assertNoJavaScriptErrors();

    expect($this->news->fresh()->settings->additional['autofill']['prompt'])->toBe('Find the {{focus|renewables}}{{name}}latest news.');
});
