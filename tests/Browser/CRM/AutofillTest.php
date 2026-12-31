<?php

declare(strict_types=1);

use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Controllers\RecordAutofillController;
use App\Web\Records\Controllers\RecordValueController;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Filament\AutofillActions;

mutates(RecordAutofillController::class, RecordValueController::class);

pest()->group('webkit');

const NEWS_CELL = '[class~="fi-ta-cell-custom-attributes.news"]';

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    $this->actingAs($this->user);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->news = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => 'News', 'code' => 'news', 'type' => 'text',
        'active' => true, 'system_defined' => false,
        'settings' => new CustomAttributeSettingsData(additional: ['autofill' => [
            'enabled' => true, 'type' => 'web_agent', 'prompt' => 'Find the latest news.', 'confidence' => true, 'new_options' => false,
        ]]),
    ]);
    $this->nora = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    $this->ray = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ray Okafor']);
});

it('asks before a column run and fills the column', function (): void {
    AutofillAgent::fake([
        ['value' => 'Opened a second office.', 'confidence' => 0.9, 'reasoning' => 'The blog says so.', 'sources' => []],
        ['value' => 'Raised a seed round.', 'confidence' => 0.6, 'reasoning' => 'One article.', 'sources' => []],
    ]);
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900);

    $page->script(openColumnMenu('custom_attributes.news'));
    waitUntil($page, menuItemFocused())
        ->assertVisible(columnMenuItem(AutofillActions::SETTINGS))
        ->assertSeeIn(columnMenuItem(AutofillActions::SETTINGS), 'AI autofill settings')
        ->assertSeeIn(columnMenuItem(AutofillActions::COLUMN), 'Run AI autofill')
        ->click(columnMenuItem(AutofillActions::COLUMN))
        ->assertSee('Recalculate values')
        ->assertSee('By confirming the recalculation, 2 records will be updated.')
        ->click('Confirm')
        ->assertSee('AI recalculation requested')
        ->assertSee('2 values are being recalculated');
    waitUntil($page, sprintf('[...document.querySelectorAll(`%s`)].map((cell) => cell.innerText).join(" ").includes("Raised a seed round.")', NEWS_CELL))
        ->assertSeeIn(NEWS_CELL, 'Opened a second office.')
        ->assertMissing('[data-value-pending]')
        ->assertNoJavaScriptErrors();
});

it('runs AI autofill from the hover button and offers Recalculate with AI in the value menu', function (): void {
    AutofillAgent::fake([['value' => 'Opened a second office.', 'confidence' => 0.9, 'reasoning' => 'The blog says so.', 'sources' => []]]);
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900);
    $cell = sprintf('%s [data-value-menu-record="people:%s"]', NEWS_CELL, $this->ray->getKey());

    $page->hover($cell)
        ->assertVisible('[data-value-hover-button="autofill"]')
        ->assertSeeIn('[data-value-hover-button="autofill"]', 'Run AI autofill')
        ->click('[data-value-hover-button="autofill"]')
        ->assertSee('AI recalculation requested')
        ->assertSee('1 value is being recalculated');
    waitUntil($page, sprintf('document.querySelector(`%s`)?.innerText.includes("Opened a second office.") === true', $cell))
        ->rightClick($cell)
        ->assertVisible('.fi-value-menu [data-value-menu-item="autofill"]')
        ->assertSeeIn('.fi-value-menu [data-value-menu-item="autofill"]', 'Recalculate with AI')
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
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900);
    $dot = sprintf('%s [data-confidence]', NEWS_CELL);

    $page->assertVisible($dot)
        ->assertScript(sprintf('getComputedStyle(document.querySelector(`%s`), "::after").backgroundColor !== "rgba(0, 0, 0, 0)"', $dot), true)
        ->script(sprintf('(() => { const cell = document.querySelector(`%s`); const rect = cell.getBoundingClientRect(); cell.dispatchEvent(new PointerEvent("pointermove", { bubbles: true, pointerType: "mouse", clientX: rect.right - 16, clientY: rect.top + rect.height / 2 })); })()', $dot));

    $page->assertVisible('[data-confidence-card]')
        ->assertSeeIn('[data-confidence-card]', 'Confidence level')
        ->assertSeeIn('[data-confidence-card]', 'High')
        ->assertSeeIn('[data-confidence-card]', 'The company blog announced it.')
        ->assertSeeIn('[data-confidence-card] [data-confidence-citation]', 'news.example.test')
        ->rightClick($dot)
        ->assertVisible('.fi-value-menu [data-value-menu-item="confidence"]')
        ->click('.fi-value-menu [data-value-menu-item="confidence"]')
        ->assertVisible('[data-confidence-card]')
        ->keys('[data-confidence-card]', 'Escape')
        ->assertMissing('[data-confidence-card]')
        ->assertNoJavaScriptErrors();
});

it('inserts a variable chip from Use variable and from typing a brace, with a fallback', function (): void {
    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => 'Focus', 'code' => 'focus', 'type' => 'text',
        'active' => true, 'system_defined' => false,
    ]);
    $query = http_build_query(['currentEntityType' => 'people', 'action' => 'editField', 'actionArguments' => ['fieldId' => $this->news->getKey()], 'actionComponent' => 'fields']);
    $editor = '.fi-modal .fi-prompt-editor-input';
    $state = 'window.Alpine.$data(document.querySelector(`[data-prompt-editor]`)).state';
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/workspace/custom-attributes?{$query}", 1440, 900);

    waitUntil($page, "document.querySelector(`{$editor}`) !== null")
        ->script("document.querySelector(`{$editor}`).editor.commands.focus(10)");
    $page->click('[data-use-variable-trigger]')
        ->typeSlowly($editor, 'foc', 20)
        ->assertMissing('.fi-prompt-picker [data-variable="name"]')
        ->click('.fi-prompt-picker [data-variable="focus"]')
        ->assertScript($state, 'Find the {{focus}}latest news.')
        ->assertScript('document.querySelector(`.fi-prompt-variable`).classList.contains(`fi-prompt-variable-warning`)', true);

    $page->typeSlowly($editor, '{', 20)
        ->keys($editor, 'Enter')
        ->assertScript($state, 'Find the {{focus}}{{name}}latest news.')
        ->click('.fi-prompt-variable[data-variable-path="focus"]')
        ->type('.fi-prompt-settings input', 'renewables')
        ->keys('.fi-prompt-settings input', 'Enter')
        ->assertScript($state, 'Find the {{focus|renewables}}{{name}}latest news.')
        ->click('.fi-modal-footer-actions button[type="submit"]');

    waitUntil($page, 'window.Livewire.all().every((component) => (component.$wire.mountedActions ?? []).length === 0)');
    expect($this->news->fresh()->settings->additional['autofill']['prompt'])->toBe('Find the {{focus|renewables}}{{name}}latest news.');
    $page->assertNoJavaScriptErrors();
});
