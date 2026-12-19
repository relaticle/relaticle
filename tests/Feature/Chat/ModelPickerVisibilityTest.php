<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\Plan;
use App\Features\Billing;
use App\Features\OnboardSeed;
use App\Filament\Pages\Dashboard;
use App\Models\Company;
use App\Models\User;
use App\Services\SelfHostedEntitlements;
use Filament\Facades\Filament;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Relaticle\Chat\Livewire\Chat\ChatInterface;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Cloud\Entitlements\PlanEntitlements;

mutates(ModelRegistry::class, SelfHostedEntitlements::class, PlanEntitlements::class);

/**
 * @return array{
 *     allowedModels: list<string>,
 *     paymentLocked: bool
 * }
 */
function pickerState(string $html): array
{
    $html = html_entity_decode($html);

    preg_match("/allowedModels: JSON\.parse\('(.+?)'\)/", $html, $models);
    preg_match('/paymentLocked: (true|false)/', $html, $locked);

    expect($models)->not->toBeEmpty()
        ->and($locked)->not->toBeEmpty();

    return [
        'allowedModels' => json_decode(preg_replace('/\\\\+u0022/', '"', $models[1]), true),
        'paymentLocked' => $locked[1] === 'true',
    ];
}

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);

    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
    Filament::setTenant($this->user->currentWorkspace);
});

it('shows the Ollama model in the chat picker when configured', function (): void {
    config()->set('chat.ollama.model', 'qwen3:14b');
    app()->forgetInstance(ModelRegistry::class);

    Livewire::test(ChatInterface::class)
        ->assertSee('qwen3:14b', stripInitialData: false);
});

it('hides the Ollama model from the chat picker when not configured', function (): void {
    config()->set('chat.ollama.model', null);
    app()->forgetInstance(ModelRegistry::class);

    Livewire::test(ChatInterface::class)
        ->assertDontSee('qwen3:14b', stripInitialData: false);
});

it('hides cloud models whose provider key is not configured', function (): void {
    config()->set('ai.providers.openai.key', null);
    app()->forgetInstance(ModelRegistry::class);

    Livewire::test(ChatInterface::class)
        ->assertSee('Sonnet 5', stripInitialData: false)
        ->assertDontSee('GPT 5.5', stripInitialData: false);
});

it('shows the Ollama model on the dashboard picker when configured', function (): void {
    config()->set('chat.ollama.model', 'qwen3:14b');
    app()->forgetInstance(ModelRegistry::class);

    livewire(Dashboard::class)
        ->assertSee('qwen3:14b', stripInitialData: false);
});

it('hides the Ollama model from the dashboard picker when not configured', function (): void {
    config()->set('chat.ollama.model', null);
    app()->forgetInstance(ModelRegistry::class);

    livewire(Dashboard::class)
        ->assertDontSee('qwen3:14b', stripInitialData: false);
});

it('drives the chat picker from the model registry', function (): void {
    config()->set('ai.providers.openai.key', null);
    app()->forgetInstance(ModelRegistry::class);

    Livewire::test(ChatInterface::class)
        ->assertSee('Sonnet 5', stripInitialData: false)   // anthropic key set in tests
        ->assertSee('Auto', stripInitialData: false)
        ->assertDontSee('GPT 5.5', stripInitialData: false)   // openai key nulled → hidden
        ->assertDontSee('Gemini 3 Flash', stripInitialData: false); // supports_tools=false → never shown
});

it('shows env-configured self-hosted models in the picker', function (): void {
    config()->set('chat.self_hosted.url', 'http://vllm.local/v1');
    config()->set('chat.self_hosted.models', 'llama3.1:70b, qwen3:32b');
    config()->set('ai.providers.selfhosted.url', 'http://vllm.local/v1');
    app()->forgetInstance(ModelRegistry::class);

    Livewire::test(ChatInterface::class)
        ->assertSee('llama3.1:70b', stripInitialData: false)
        ->assertSee('qwen3:32b', stripInitialData: false);
});

it('locks premium models in the chat picker for a trial workspace without its own data', function (): void {
    withHostedBilling();

    $this->user->currentWorkspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(14)])->save();

    $state = pickerState(Livewire::test(ChatInterface::class)->html());

    expect($state['paymentLocked'])->toBeTrue()
        ->and($state['allowedModels'])->toContain('claude-sonnet-5')
        ->and($state['allowedModels'])->not->toContain('claude-opus-5-5');
});

it('locks premium models in the dashboard picker for a trial workspace without its own data', function (): void {
    withHostedBilling();

    $this->user->currentWorkspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(14)])->save();

    $state = pickerState(livewire(Dashboard::class)->html());

    expect($state['paymentLocked'])->toBeTrue()
        ->and($state['allowedModels'])->toContain('claude-sonnet-5')
        ->and($state['allowedModels'])->not->toContain('claude-opus-5-5');
});

it('keeps premium models locked without the trial flag on the baseline', function (): void {
    withHostedBilling();

    $state = pickerState(Livewire::test(ChatInterface::class)->html());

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

    $state = pickerState(Livewire::test(ChatInterface::class)->html());

    expect($state['paymentLocked'])->toBeTrue()
        ->and($state['allowedModels'])->not->toContain('claude-opus-5-5');
});

it('offers every configured model in the picker on a self-hosted install', function (): void {
    Feature::define(Billing::class, false);
    useProFirstAutoChain();

    $state = pickerState(Livewire::test(ChatInterface::class)->html());

    expect($state['allowedModels'])->toContain('claude-opus-5');
});

it('keeps Pro-only models out of the picker for a billing-on the baseline workspace', function (): void {
    withHostedBilling();
    useProFirstAutoChain();

    $state = pickerState(Livewire::test(ChatInterface::class)->html());

    expect($state['allowedModels'])->not->toContain('claude-opus-5');
});

it('leaves the plan label out of the chat on a self-hosted install', function (): void {
    Feature::define(Billing::class, false);

    expect(html_entity_decode(Livewire::test(ChatInterface::class)->html()))->toContain('currentPlanLabel: null');
});

it('leaves the plan label out of the dashboard composer on a self-hosted install', function (): void {
    Feature::define(Billing::class, false);

    expect(html_entity_decode(livewire(Dashboard::class)->html()))->toContain('currentPlanLabel: null');
});

it('omits the plan label when the workspace has no plan', function (): void {
    withHostedBilling();

    expect(html_entity_decode(Livewire::test(ChatInterface::class)->html()))->toContain('currentPlanLabel: null');
});

it('identifies legacy access in the chat', function (): void {
    withHostedBilling();
    $this->user->currentWorkspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    expect(html_entity_decode(Livewire::test(ChatInterface::class)->html()))
        ->toContain("currentPlanLabel: '".__('billing.plans.legacy_free')."'")
        ->not->toContain('currentPlanLabel: null');
});
