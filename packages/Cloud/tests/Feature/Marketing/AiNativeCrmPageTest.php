<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\Billing as BillingFeature;
use App\Models\Workspace;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\CloudServiceProvider;
use Symfony\Component\DomCrawler\Crawler;

mutates(CloudServiceProvider::class);

function aiNativeCrmPageText(string $html): string
{
    $text = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html) ?? $html;
    $text = strip_tags($text);

    return trim(preg_replace('/\s+/', ' ', html_entity_decode($text)) ?? $text);
}

function aiNativeCrmStructuredData(string $html): string
{
    return implode(' ', (new Crawler($html))->filter('script[type="application/ld+json"]')->each(fn (Crawler $script): string => $script->text()));
}

it('renders the AI-native CRM page with its structured data', function (): void {
    $html = $this->get('/ai-native-crm')->assertOk()->getContent();

    expect($html)->toContain('data-ai-native-toggle')
        ->and($html)->toContain('"FAQPage"')
        ->and($html)->toContain('"BreadcrumbList"')
        ->and($html)->toContain(route('aiNativeCrm'));
});

it('scopes the approval promise to the assistant and says MCP writes commit directly', function (): void {
    $text = aiNativeCrmPageText($this->get('/ai-native-crm')->assertOk()->getContent());

    expect($text)->toContain(config('chat.assistant_name'))
        ->and($text)->not->toMatch('/MCP[^.]*approv|approv[^.]*MCP/i');
});

it('links to the assistant page, self-hosting, and the MCP docs', function (): void {
    $html = $this->get('/ai-native-crm')->assertOk()->getContent();

    expect($html)->toContain(route('ai'))
        ->and($html)->toContain(route('selfHosted'))
        ->and($html)->toContain(route('documentation.show', ['category' => 'mcp']));
});

it('is linked from the assistant page so the sitemap crawler can find it', function (): void {
    $this->get('/ai')->assertOk()->assertSee(route('aiNativeCrm'), false);
});

it('describes the Cloud Pro trial when billing is on', function (): void {
    withHostedBilling();

    $answers = aiNativeCrmStructuredData($this->get('/ai-native-crm')->assertOk()->getContent());

    expect($answers)->toContain(Workspace::PRO_TRIAL_DAYS.'-day')
        ->and($answers)->toContain(Number::format(Plan::Pro->credits()).'-credit');
});

it('describes the free allowance when billing is off', function (): void {
    Feature::define(BillingFeature::class, false);

    $answers = aiNativeCrmStructuredData($this->get('/ai-native-crm')->assertOk()->getContent());

    expect($answers)->toContain(Number::format(Plan::Baseline->credits()).'-credit')
        ->and($answers)->not->toContain(Workspace::PRO_TRIAL_DAYS.'-day');
});

it('names the assistant from config rather than a hardcoded literal', function (): void {
    config()->set('chat.assistant_name', 'Testbot');

    $this->get('/ai-native-crm')->assertOk()->assertSee('Testbot');
});

it('has no copy holes from empty interpolations', function (): void {
    $html = $this->get('/ai-native-crm')->assertOk()->getContent();

    expect($html)
        ->not->toMatch('/with\s+tools/')
        ->not->toMatch('/\s-day Cloud/')
        ->not->toMatch('/\s-credit/')
        ->not->toContain(':name')
        ->not->toContain(':count');
});

it('links every check to the page that proves it', function (): void {
    $html = $this->get('/ai-native-crm')->assertOk()->getContent();

    expect(substr_count($html, 'data-ai-native-check>'))->toBe(5)
        ->and($html)->toContain(route('documentation.page', ['category' => 'mcp', 'slug' => 'reference']).'#schema-resources')
        ->and($html)->toContain(route('help.show', ['category' => 'ai-assistant', 'slug' => 'approve-what-the-assistant-changes']));
});
