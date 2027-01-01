<?php

declare(strict_types=1);

use App\Actions\Workspace\SetWorkspaceWebSearch;
use App\Data\AiSettings;
use App\Models\User;
use App\Web\Workspaces\Controllers\WorkspaceAssistantController;
use App\Web\Workspaces\ViewModels\WorkspaceViewModel;
use Inertia\Testing\AssertableInertia;
use Relaticle\Chat\Enums\WebAccess;
use Relaticle\Chat\Http\Controllers\AssistantSettingsController;
use Relaticle\Chat\Http\Presenters\WebSearchSetting;

mutates(
    AssistantSettingsController::class,
    WebSearchSetting::class,
    AiSettings::class,
    WebAccess::class,
    WorkspaceAssistantController::class,
    WorkspaceViewModel::class,
    SetWorkspaceWebSearch::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->switch = route('app.frame.workspace.assistant.update', $this->workspace);
});

it('stores the owner web search choice under its snake case key', function (): void {
    $this->put($this->switch, ['web_search' => false])->assertInertiaFlash('toast.status', 'success');

    expect(json_decode((string) $this->workspace->fresh()->getRawOriginal('ai_settings'), true))->toBe(['web_search' => false]);
});

it('refuses the owner of another workspace and changes nothing', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->create());

    expect($this->putJson($this->switch, ['web_search' => false])->status())->toBeIn([403, 404])
        ->and($this->workspace->fresh()->ai_settings->webSearch)->toBeTrue();
});

it('keeps both web search controls open while one web model is available', function (): void {
    config()->set('ai.providers.anthropic.key', '');
    config()->set('ai.providers.openai.key', 'sk-test');

    $this->get(route('app.settings.assistant', $this->workspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('webSearch.isOpen', true)
        ->where('webSearch.hint', fn (?string $hint): bool => ! str_contains((string) $hint, 'No model on this install can search the web.')));
    $this->get(route('app.workspace', $this->workspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('webSearch', ['isOn' => true, 'isOpen' => true]));
});
