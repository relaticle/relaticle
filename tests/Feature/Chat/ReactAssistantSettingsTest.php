<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Relaticle\Chat\Enums\WebSearchPreference;
use Relaticle\Chat\Http\Controllers\AssistantSettingsController;
use Relaticle\Chat\Http\Presenters\WebSearchSetting;
use Relaticle\Chat\Http\ViewModels\AssistantSettingsViewModel;
use Relaticle\Chat\Services\ModelRegistry;

mutates(AssistantSettingsController::class, AssistantSettingsViewModel::class, WebSearchSetting::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create(['ai_preferences' => ['default_model' => 'claude-sonnet-5']]);
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    $this->page = "/app/{$this->workspace->slug}/settings/assistant";
    $this->save = "/app/{$this->workspace->slug}/frame/account/assistant";
});

it('saves how the assistant may search the web and nothing else', function (): void {
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Account/Assistant')
        ->where('webSearch.chosen', 'ask')
        ->where('webSearch.isOpen', true)
        ->has('webSearch.choices', 3));

    $this->put($this->save, ['web_search' => 'allow'])->assertInertiaFlash('toast.title', 'Saved');
    $this->put($this->save, ['web_search' => 'sometimes'])->assertSessionHasErrors('web_search');

    expect($this->user->fresh()->ai_preferences)->toEqual(['default_model' => 'claude-sonnet-5', 'web_search' => 'allow']);
});

it('names the price of a search only where the workspace pays with credits', function (bool $isMetered): void {
    if ($isMetered) {
        withHostedBilling();
        $this->workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(7)])->save();
    }

    config()->set('chat.web_search_credit_cost', 3);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('webSearch.hint', fn (string $hint): bool => str_contains($hint, 'Each search uses 3 credits.') === $isMetered));
})->with(['with credits' => true, 'without' => false]);

it('closes the choice where web search is off', function (string $where, string $why): void {
    if ($where === 'workspace') {
        $this->workspace->update(['ai_settings' => ['web_search' => false]]);
    } else {
        config()->set(['ai.providers.anthropic.key' => '', 'ai.providers.openai.key' => '', 'chat.self_hosted.url' => 'http://127.0.0.1:11434/v1', 'chat.self_hosted.models' => 'qwen3:8b', 'ai.providers.selfhosted.url' => 'http://127.0.0.1:11434/v1']);
        app()->forgetInstance(ModelRegistry::class);
    }

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('webSearch.isOpen', false)
        ->where('webSearch.hint', $why));
    $this->put($this->save, ['web_search' => 'allow'])->assertForbidden();

    expect(WebSearchPreference::of($this->user->fresh()))->toBe(WebSearchPreference::Ask);
})->with([
    ['workspace', 'Your workspace owner turned web search off.'],
    ['install', 'No model on this install can search the web.'],
]);
