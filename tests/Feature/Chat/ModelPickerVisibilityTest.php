<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\Plan;
use App\Features\Billing;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\User;
use App\Services\SelfHostedEntitlements;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Http\Presenters\ChatClient;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Cloud\Entitlements\PlanEntitlements;

mutates(ChatClient::class, ModelRegistry::class, SelfHostedEntitlements::class, PlanEntitlements::class);

/**
 * @return array{allowedModels: list<string>, paymentLocked: bool, currentPlanLabel: ?string, modelOptions: list<array{value: string, label: string}>}
 */
function pickerOn(object $test, string $page = 'chat'): array
{
    [$url, $prop] = $test->pickerPages[$page];

    if ($page === 'panel') {
        return $test->getJson($url)->assertOk()->json('models');
    }

    return $test->get($url)->assertOk()->inertiaProps("{$prop}.models");
}

/**
 * @return list<string>
 */
function pickerLabels(object $test, string $page = 'chat'): array
{
    return array_column(pickerOn($test, $page)['modelOptions'], 'label');
}

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);

    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
    $this->pickerPages = [
        'chat' => [route('app.chats', $this->user->currentWorkspace), 'client'],
        'home' => [route('app.home', $this->user->currentWorkspace), 'chat'],
        'panel' => [route('app.frame.chat', $this->user->currentWorkspace), null],
    ];
});

dataset('picker pages', ['the chat page' => 'chat', 'the home page' => 'home', 'the chat panel' => 'panel']);

it('shows the Ollama model in the picker only when it is configured', function (string $page): void {
    config()->set('chat.ollama.model', 'qwen3:14b');
    app()->forgetInstance(ModelRegistry::class);

    expect(pickerLabels($this, $page))->toContain('qwen3:14b');

    config()->set('chat.ollama.model', null);
    app()->forgetInstance(ModelRegistry::class);

    expect(pickerLabels($this, $page))->not->toContain('qwen3:14b');
})->with('picker pages');

it('drives the picker from the model registry and hides models whose provider key is missing', function (): void {
    config()->set('ai.providers.openai.key', null);
    app()->forgetInstance(ModelRegistry::class);

    expect(pickerLabels($this))
        ->toContain('Sonnet 5')
        ->toContain('Auto')
        ->not->toContain('GPT 5.5')
        ->not->toContain('Gemini 3 Flash');
});

it('shows env-configured self-hosted models in the picker', function (): void {
    config()->set('chat.self_hosted.url', 'http://vllm.local/v1');
    config()->set('chat.self_hosted.models', 'llama3.1:70b, qwen3:32b');
    config()->set('ai.providers.selfhosted.url', 'http://vllm.local/v1');
    app()->forgetInstance(ModelRegistry::class);

    expect(pickerLabels($this))->toContain('llama3.1:70b')->toContain('qwen3:32b');
});

it('locks premium models in the picker for a trial workspace without its own data', function (string $page): void {
    withHostedBilling();

    $this->user->currentWorkspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(14)])->save();

    $state = pickerOn($this, $page);

    expect($state['paymentLocked'])->toBeTrue()
        ->and($state['allowedModels'])->toContain('claude-sonnet-5')
        ->and($state['allowedModels'])->not->toContain('claude-opus-5-5');
})->with('picker pages');

it('keeps premium models locked without the trial flag on the baseline', function (): void {
    withHostedBilling();

    $state = pickerOn($this, 'panel');

    expect($state['paymentLocked'])->toBeFalse()
        ->and($state['allowedModels'])->not->toContain('claude-opus-5-5');
});

it('keeps premium models locked for a trial workspace with its own record', function (): void {
    withHostedBilling();

    $workspace = $this->user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(14)])->save();
    Company::factory()->create([
        'workspace_id' => $workspace->getKey(),
        'creation_source' => CreationSource::WEB,
    ]);

    $state = pickerOn($this);

    expect($state['paymentLocked'])->toBeTrue()
        ->and($state['allowedModels'])->not->toContain('claude-opus-5-5');
});

it('offers every configured model in the picker on a self-hosted install', function (): void {
    Feature::define(Billing::class, false);
    useProFirstAutoChain();

    expect(pickerOn($this)['allowedModels'])->toContain('claude-opus-5');
});

it('keeps Pro-only models out of the picker for a billing-on the baseline workspace', function (): void {
    withHostedBilling();
    useProFirstAutoChain();

    expect(pickerOn($this, 'panel')['allowedModels'])->not->toContain('claude-opus-5');
});

it('leaves the plan label out on a self-hosted install', function (string $page): void {
    Feature::define(Billing::class, false);

    expect(pickerOn($this, $page)['currentPlanLabel'])->toBeNull();
})->with('picker pages');

it('omits the plan label when the workspace has no plan', function (): void {
    withHostedBilling();

    expect(pickerOn($this, 'panel')['currentPlanLabel'])->toBeNull();
});

it('identifies legacy access in the chat', function (): void {
    withHostedBilling();
    $this->user->currentWorkspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    expect(pickerOn($this)['currentPlanLabel'])->toBe(__('billing.plans.legacy_free'));
});
