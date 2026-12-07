<?php

declare(strict_types=1);

use App\Features\Billing as BillingFeature;
use App\Features\Documentation;
use App\Models\Workspace;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Marketing\Enums\ConnectableAssistant;
use Relaticle\Cloud\Marketing\Http\Controllers\AssistantPagesController;
use Symfony\Component\DomCrawler\Crawler;

mutates(AssistantPagesController::class, ConnectableAssistant::class);

function assistantPageText(string $html): string
{
    $text = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html) ?? $html;
    $text = strip_tags($text);

    return trim(preg_replace('/\s+/', ' ', html_entity_decode($text)) ?? $text);
}

function assistantPageAnswers(string $html): string
{
    return (new Crawler($html))->filter('#assistant-faq')->text();
}

it('renders an assistant page with its structured data', function (ConnectableAssistant $assistant): void {
    $html = $this->get("/crm-for-{$assistant->value}")->assertOk()->getContent();

    expect((new Crawler($html))->filter('h1')->text())->toContain($assistant->label())
        ->and($html)->toContain('"FAQPage"')
        ->and($html)->toContain('"BreadcrumbList"')
        ->and($html)->toContain('<link rel="canonical" href="'.route("assistants.{$assistant->value}").'"');
})->with(ConnectableAssistant::cases());

it('leaves the setup steps to the help article it links', function (ConnectableAssistant $assistant): void {
    $html = $this->get("/crm-for-{$assistant->value}")->assertOk()->getContent();

    expect($html)->toContain('href="'.route('help.show', ['category' => 'ai-assistant', 'slug' => 'connect-claude-or-chatgpt']).'"')
        ->and($html)->not->toContain('navigator.clipboard.writeText')
        ->and($html)->not->toContain(AssistantPagesController::CHATGPT_PLUGIN_URL);
})->with(ConnectableAssistant::cases());

it('points the hero setup button at the help article', function (ConnectableAssistant $assistant): void {
    $button = (new Crawler($this->get("/crm-for-{$assistant->value}")->assertOk()->getContent()))->filter('[data-setup-guide]');

    expect($button)->toHaveCount(1)
        ->and($button->attr('href'))->toBe(route('help.show', ['category' => 'ai-assistant', 'slug' => 'connect-claude-or-chatgpt']));
})->with(ConnectableAssistant::cases());

it('hides the hero setup button while the help articles are off', function (): void {
    Feature::deactivate(Documentation::class);

    $html = $this->get('/crm-for-claude')->assertOk()->getContent();

    expect((new Crawler($html))->filter('[data-setup-guide]'))->toHaveCount(0)
        ->and($html)->not->toContain('connect-claude-or-chatgpt');
});

it('shows an example exchange built from the default pipeline stages', function (string $assistant): void {
    $playground = (new Crawler($this->get("/crm-for-{$assistant}")->assertOk()->getContent()))->filter('[data-assistant-playground]');

    expect($playground)->toHaveCount(1)
        ->and($playground->text())->toContain(
            __('enums/custom-attributes.opportunity.stage.options.proposal_price_quote'),
            __('enums/custom-attributes.opportunity.stage.options.negotiation_review'),
        );
})->with(['claude', 'chatgpt']);

it('links each assistant page to the other, the setup guide and pricing from its own copy', function (): void {
    $html = $this->get('/crm-for-claude')->assertOk()->getContent();

    $body = (string) preg_replace(['/<header[\s\S]*?<\/header>/', '/<footer[\s\S]*?<\/footer>/'], '', $html);

    expect($body)->toContain('href="'.route('assistants.chatgpt').'"')
        ->and($body)->toContain('href="'.route('help.show', ['category' => 'ai-assistant', 'slug' => 'connect-claude-or-chatgpt']).'"')
        ->and($body)->toContain('href="'.route('pricing').'"');
});

it('says the workspace needs Cloud Pro after the trial rather than calling the connector free', function (): void {
    withHostedBilling();

    $text = assistantPageText($this->get('/crm-for-chatgpt')->assertOk()->getContent());

    expect($text)->not->toContain('The connector is free');
});

it('has no copy holes from empty interpolations', function (string $assistant): void {
    $html = $this->get("/crm-for-{$assistant}")->assertOk()->getContent();

    expect($html)
        ->not->toMatch('/\s-day Cloud/')
        ->not->toContain(':name')
        ->not->toContain(':count')
        ->not->toContain(':days')
        ->not->toContain(':assistant');
})->with(['claude', 'chatgpt']);

it('is linked from the AI-native CRM page copy so a reader can reach both pages', function (): void {
    $html = $this->get('/ai-native-crm')->assertOk()->getContent();

    $body = (string) preg_replace(['/<header[\s\S]*?<\/header>/', '/<footer[\s\S]*?<\/footer>/'], '', $html);

    expect($body)->toContain('href="'.route('assistants.claude').'"')
        ->and($body)->toContain('href="'.route('assistants.chatgpt').'"');
});

it('names the Cloud Pro trial in the cost answer when billing is on', function (): void {
    withHostedBilling();

    expect(assistantPageAnswers($this->get('/crm-for-claude')->assertOk()->getContent()))->toContain(Workspace::PRO_TRIAL_DAYS.'-day');
});

it('leaves the trial out of the cost answer when billing is off', function (): void {
    Feature::define(BillingFeature::class, false);

    expect(assistantPageAnswers($this->get('/crm-for-claude')->assertOk()->getContent()))->not->toContain(Workspace::PRO_TRIAL_DAYS.'-day');
});

it('names the built-in assistant from config rather than a hardcoded literal', function (): void {
    config()->set('chat.assistant_name', 'Testbot');

    $this->get('/crm-for-chatgpt')->assertOk()->assertSee('Testbot');
});
