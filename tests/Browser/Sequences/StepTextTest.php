<?php

declare(strict_types=1);

use App\Models\User;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Livewire\SequenceEditor;

pest()->group('webkit');

mutates(SequenceEditor::class);

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->step = (string) Str::ulid();
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Quote follow-up'], 0);
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, $sequence, ['name' => 'Quote follow-up', 'steps' => [
        ['id' => $this->step, 'kind' => 'email', 'title' => 'Send the quote', 'mode' => 'draft', 'subject' => 'Your quote', 'body' => '<p>Hello</p>'],
    ]], 1);
    $this->url = "/app/{$this->user->currentWorkspace->slug}/sequences/{$this->sequence->id}";
    $this->saved = fn (int $step = 0) => $this->sequence->refresh()->draft->steps[$step];
    $this->card = "[data-sequence-step=\"$this->step\"]";
    $this->body = "[data-body=\"$this->step\"] .sequence-field";
});

it('adds an AI text by keyboard, changes its instruction, and brings a deleted one back', function (): void {
    [$card, $body] = [$this->card, $this->body];
    $form = "$card [data-ai-form]";
    $chip = "$body [data-variable-chip^=\"ai.\"]";
    $page = visitAs($this->user, $this->url, 1440, 900)->click($body)->keys($body, 'End')
        ->click("$card [data-insert-ai]")->assertFocused("$form input")
        ->keys("$form input", 'Enter')->assertSeeIn($form, __('sequences::writing.required'))
        ->typeSlowly("$form input", 'One sentence about their last order', 2)->keys("$form input", 'Enter')
        ->assertMissing($form)->assertSeeIn($chip, '✦ One sentence about their last order')
        ->typeSlowly($body, ' Bye', 5)->assertVisible('[data-save-state=saved]');

    $prompt = ($this->saved)()->prompts[0];
    expect($prompt)->toEqual(['id' => $prompt['id'], 'instruction' => 'One sentence about their last order', 'length' => 'sentence'])
        ->and(($this->saved)()->body)->toBe("<p>Hello{{ai.{$prompt['id']}}} Bye</p>");

    $page->refresh()->click($chip)->assertVisible($form)->assertValue("$form input", 'One sentence about their last order')
        ->select("$form select", 'paragraph')->fill("$form input", 'One paragraph about their renewal')->click("$form [data-apply-ai]")
        ->assertSeeIn($chip, '✦ One paragraph about their renewal')->assertVisible('[data-save-state=saved]');
    expect(($this->saved)()->prompts)->toEqual([['id' => $prompt['id'], 'instruction' => 'One paragraph about their renewal', 'length' => 'paragraph']]);

    $page->click($chip)->keys($body, 'Backspace')->assertMissing($chip)->assertVisible('[data-save-state=saved]');
    expect(($this->saved)()->prompts)->toBe([]);
    $page->keys($body, 'ControlOrMeta+z')->assertSeeIn($chip, '✦ One paragraph about their renewal')->assertVisible('[data-save-state=saved]')->assertNoJavaScriptErrors();
    expect(($this->saved)()->prompts)->toHaveCount(1);
});

it('keeps an AI text added while a save is on its way', function (): void {
    [$card, $body] = [$this->card, $this->body];
    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible($body);
    holdSequenceRequest($page, 'saveDraft');
    $page->click($body)->keys($body, 'End')->typeSlowly($body, ' Bye', 5)->assertScript('!!window.resumeRequest')
        ->click("$card [data-insert-ai]")->fill("$card [data-ai-form] input", 'One sentence about their last order')->click("$card [data-apply-ai]")
        ->assertVisible("$body [data-variable-chip^=\"ai.\"]");
    $page->script('window.resumeRequest()');
    $page->assertVisible('[data-save-state=saved]')->assertSeeIn("$body [data-variable-chip^=\"ai.\"]", '✦ One sentence about their last order')->assertNoJavaScriptErrors();

    expect(($this->saved)()->prompts)->toHaveCount(1)->and(($this->saved)()->body)->toContain(($this->saved)()->prompts[0]['id']);
});

it('gives a copied step AI texts of its own, and warns when the step sends by itself', function (): void {
    [$card, $body] = [$this->card, $this->body];
    $page = visitAs($this->user, $this->url, 1440, 900)->click($body)->keys($body, 'End')
        ->click("$card [data-insert-ai]")->fill("$card [data-ai-form] input", 'One sentence about their last order')->click("$card [data-apply-ai]")
        ->assertVisible('[data-save-state=saved]')
        ->click("$card [data-step-actions]")->click(__('sequences::editor.duplicate'))->assertCount('[data-variable-chip^="ai."]', 2)
        ->assertVisible('[data-save-state=saved]');
    expect(array_column([($this->saved)(0)->prompts[0], ($this->saved)(1)->prompts[0]], 'instruction', 'id'))->toHaveCount(2);

    $page->assertMissing("$card [data-unread-ai]")->select("$card [data-step-mode]", 'automatic')->assertVisible("$card [data-unread-ai]")
        ->click($body)->click("$card [data-insert-ai]")->assertVisible("$card [data-needs-reader]")->assertNoJavaScriptErrors();
});

it('hides the button when the install has no AI provider', function (): void {
    config(['ai.providers' => []]);

    visitAs($this->user, $this->url, 1440, 900)->click($this->body)->assertVisible("$this->card [data-format=bold]")->assertMissing("$this->card [data-insert-ai]");
});
