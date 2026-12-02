<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\Billing as BillingFeature;
use App\Features\EmailIntegration;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\CloudServiceProvider;
use Relaticle\Cloud\Marketing\Support\MarketingNavigation;
use Symfony\Component\DomCrawler\Crawler;

mutates(CloudServiceProvider::class, MarketingNavigation::class);

/**
 * @return array<string, string>
 */
function emailPageFaqAnswers(string $html): array
{
    $nodes = (new Crawler($html))
        ->filter('script[type="application/ld+json"]')
        ->each(fn (Crawler $script): array => json_decode($script->text(), true, flags: JSON_THROW_ON_ERROR));

    $faq = collect($nodes)
        ->flatMap(fn (array $node): array => $node['@graph'] ?? [$node])
        ->firstWhere('@type', 'FAQPage');

    return collect($faq['mainEntity'] ?? [])
        ->mapWithKeys(fn (array $question): array => [$question['name'] => $question['acceptedAnswer']['text']])
        ->all();
}

it('renders the email and calendar page with its structured data', function (): void {
    Feature::for(null)->activate(EmailIntegration::class);

    $html = $this->get('/email-and-calendar')->assertOk()->getContent();

    expect($html)->toContain('"FAQPage"')
        ->and($html)->toContain('"BreadcrumbList"')
        ->and($html)->toContain(route('emailAndCalendar'));
});

it('names Outlook and Microsoft accounts when the Microsoft app is configured', function (): void {
    Feature::for(null)->activate(EmailIntegration::class);
    config()->set('services.gmail.client_id', 'gmail-client');
    config()->set('services.azure.client_id', 'azure-client');

    $main = (new Crawler($this->get('/email-and-calendar')->assertOk()->getContent()))->filter('main')->text();

    expect($main)->toContain('Gmail', 'Google', 'Outlook', 'Microsoft');
});

it('names only Gmail and Google when the Microsoft app is not configured', function (): void {
    Feature::for(null)->activate(EmailIntegration::class);
    config()->set('services.gmail.client_id', 'gmail-client');
    config()->set('services.azure.client_id', null);

    $main = (new Crawler($this->get('/email-and-calendar')->assertOk()->getContent()))->filter('main')->text();

    expect($main)->toContain('Gmail', 'Google')
        ->and($main)->not->toContain('Outlook')
        ->and($main)->not->toContain('Microsoft');
});

it('quotes the mailbox limit of each plan only when billing is on', function (): void {
    Feature::for(null)->activate(EmailIntegration::class);

    Feature::define(BillingFeature::class, false);
    $withoutBilling = emailPageFaqAnswers($this->get('/email-and-calendar')->assertOk()->getContent());

    Feature::define(BillingFeature::class, true);
    Feature::purge(BillingFeature::class);
    $html = html_entity_decode($this->get('/email-and-calendar')->assertOk()->getContent());
    $limits = array_values(array_diff_key(emailPageFaqAnswers($html), $withoutBilling));

    expect($withoutBilling)->not->toBeEmpty()
        ->and($limits)->toHaveCount(1)
        ->and($limits[0])->toContain((string) Plan::Pro->connectedMailboxes(), (string) Plan::Scale->connectedMailboxes())
        ->and($html)->not->toContain('The Free plan');
});

it('returns not found when email integration is off', function (): void {
    Feature::for(null)->deactivate(EmailIntegration::class);

    $this->get('/email-and-calendar')->assertNotFound();
});

it('introduces email on the homepage and links the page from the copy and the nav', function (): void {
    Feature::for(null)->activate(EmailIntegration::class);

    $html = $this->get('/')->assertOk()->getContent();
    preg_match('/<header\b.*?<\/header>/s', $html, $header);
    $body = (string) preg_replace(['/<header[\s\S]*?<\/header>/', '/<footer[\s\S]*?<\/footer>/'], '', $html);

    expect($body)->toContain('id="email"')
        ->and($body)->toContain('href="'.route('emailAndCalendar').'"')
        ->and($header[0])->toContain(route('emailAndCalendar'));
});

it('hides the email section and its links when email integration is off', function (): void {
    Feature::for(null)->deactivate(EmailIntegration::class);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->not->toContain('id="email"')
        ->and($html)->not->toContain('/email-and-calendar');
});
