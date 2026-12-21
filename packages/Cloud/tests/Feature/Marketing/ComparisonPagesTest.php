<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Relaticle\Cloud\Marketing\Http\Controllers\AlternativesController;
use Relaticle\Cloud\Marketing\Http\Controllers\ComparisonController;
use Relaticle\Cloud\Marketing\Support\CompetitorFacts;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Symfony\Component\DomCrawler\Crawler;

mutates(AlternativesController::class, ComparisonController::class);

/**
 * @return list<array{0: string, 1: string}>
 */
function comparisonPages(): array
{
    /** @var array{compare: list<string>, alternatives: list<string>} $declared */
    $declared = require dirname(__DIR__, 3).'/config/comparisons.php';

    return [
        ...array_map(fn (string $slug): array => ["/compare/relaticle-vs-{$slug}", $slug], $declared['compare']),
        ...array_map(fn (string $slug): array => ["/alternatives/{$slug}", $slug], $declared['alternatives']),
    ];
}

it('renders each declared comparison page with a facts table and dates', function (string $url, string $slug): void {
    $facts = CompetitorFacts::all();
    $html = $this->get($url)->assertOk()->assertSee($facts[$slug]['name'])->getContent();

    $verified = array_map(
        fn (string $key): string => Date::parse($facts[$key]['verified'])->isoFormat('LL'),
        ['relaticle', $slug],
    );

    $table = (new Crawler($html))->filter('#glance, #comparison');

    expect($table)->toHaveCount(1)
        ->and($table->text())->toContain($facts['relaticle']['name'], $facts[$slug]['name'])
        ->and(Str::contains($html, $verified))->toBeTrue("{$url} must date its facts");
})->with(comparisonPages());

it('never gives a vendor with a public repository the contributors answer of a vendor without one', function (): void {
    $facts = CompetitorFacts::all();
    $answers = ['public' => [], 'closed' => []];

    foreach (comparisonPages() as [$url, $slug]) {
        $row = (new Crawler($this->get($url)->assertOk()->getContent()))->filter('[data-fact="contributors"]');

        if ($row->count() === 0) {
            continue;
        }

        $answers[isset($facts[$slug]['source_urls']['repository']) ? 'public' : 'closed'][] = $row->filter('p')->last()->filter('span')->last()->text();
    }

    expect($answers['public'])->not->toBeEmpty()
        ->and($answers['closed'])->not->toBeEmpty()
        ->and(array_values(array_intersect($answers['public'], $answers['closed'])))->toBe([]);
});

it('404s for undeclared competitors', function (): void {
    $this->get('/compare/relaticle-vs-salesforce')->assertNotFound();
});

it('serves comparison pages as clean markdown without nav chrome', function (string $url, string $competitor): void {
    $markdown = $this->get($url, ['Accept' => 'text/markdown'])
        ->assertOk()
        ->getContent();

    expect($markdown)->toContain($competitor)
        ->and($markdown)->not->toContain('Skip to');
})->with([
    ['/compare/relaticle-vs-twenty', 'Twenty'],
    ['/alternatives/attio', 'Attio'],
]);

it('renders question-shaped headings and primary source links on comparison pages', function (): void {
    $html = $this->get('/compare/relaticle-vs-twenty')->assertOk()->getContent();
    $details = (new Crawler($html))->filter('#details');

    $questions = array_filter(
        $details->filter('h2')->each(fn (Crawler $heading): string => trim($heading->text())),
        fn (string $heading): bool => str_ends_with($heading, '?'),
    );

    expect(count($questions))->toBeGreaterThanOrEqual(2)
        ->and($details->filter('a[href^="https://"][target="_blank"]')->count())->toBeGreaterThanOrEqual(1)
        ->and($html)->toContain('Twenty CRM')
        ->and($html)->toContain('https://twenty.com/pricing')
        ->and($html)->toContain('https://github.com/twentyhq/twenty');
});

it('keeps editorial pricing citations followable in each language', function (string $path): void {
    foreach (LocalizedUrl::locales() as $locale) {
        $prefix = $locale === 'en' ? '' : '/'.$locale;
        $html = $this->get($prefix.$path)->assertOk()->getContent();
        $link = (new Crawler($html))->filter('a[href="https://relaticle.com/pricing"][target="_blank"]');

        expect($link->count())->toBe(1)
            ->and($link->attr('rel'))->toBe('noopener');
    }
})->with(['/compare/relaticle-vs-twenty', '/alternatives/hubspot']);

it('marks comparison pages with dateModified and about entities in the JSON-LD graph', function (): void {
    $html = $this->get('/compare/relaticle-vs-espocrm')->assertOk()->getContent();

    expect($html)->toContain('"dateModified"')
        ->and($html)->toContain('"about"')
        ->and($html)->toContain('"SoftwareApplication"')
        ->and($html)->toContain('https://github.com/espocrm/espocrm');
});

it('gives each page a search title that leads with open source and stays under 60 characters', function (string $url): void {
    $page = new Crawler($this->get($url)->assertOk()->getContent());
    $title = $page->filter('title')->text();

    expect(mb_strlen($title))->toBeLessThanOrEqual(60)
        ->and($title)->toContain('Open Source')
        ->and($page->filter('meta[property="og:title"]')->attr('content'))->toBe($title);
})->with(array_column(comparisonPages(), 0));

it('keeps the on-page heading short and distinct from the longer search title', function (string $url): void {
    $page = new Crawler($this->get($url)->assertOk()->getContent());

    $headings = $page->filter('h1');
    $title = $page->filter('title')->text();

    expect($headings)->toHaveCount(1)
        ->and($headings->text())->not->toBe('')
        ->and($title)->not->toBe($headings->text().' - Relaticle')
        ->and(mb_strlen($headings->text()))->toBeLessThan(mb_strlen($title));
})->with(array_column(comparisonPages(), 0));

it('keeps competitor prices out of meta descriptions so the facts file stays the only source', function (string $url): void {
    $html = $this->get($url)->assertOk()->getContent();

    preg_match('/<meta name="description" content="([^"]*)"/', $html, $matches);

    expect($matches[1] ?? '')->not->toBeEmpty()
        ->and($matches[1])->not->toMatch('/\$\d/')
        ->and(mb_strlen($matches[1]))->toBeLessThanOrEqual(160);
})->with(array_column(comparisonPages(), 0));

it('does not lowercase the leading acronym of an extensibility fact in alternatives prose', function (): void {
    $html = $this->get('/alternatives/hubspot')->assertOk()->getContent();

    expect($html)->not->toContain('rEST')
        ->and($html)->toMatch('/\bREST API\b/');
});

it('keeps Attio FAQ structured data consistent with readable answers', function (): void {
    $crawler = new Crawler($this->get('/alternatives/attio')->assertOk()->getContent());
    $questions = $crawler->filter('#attio-faq details')->each(fn (Crawler $item): array => [
        '@type' => 'Question',
        'name' => $item->filter('summary')->text(),
        'acceptedAnswer' => [
            '@type' => 'Answer',
            'text' => $item->filter('p')->text(),
        ],
    ]);
    $schemas = $crawler->filter('script[type="application/ld+json"]')
        ->each(fn (Crawler $script): array => json_decode($script->text(), true, flags: JSON_THROW_ON_ERROR));
    $faq = collect($schemas)->flatMap(fn (array $schema): array => $schema['@graph'] ?? [$schema])
        ->firstWhere('@type', 'FAQPage');

    expect($questions)->not->toBeEmpty()
        ->and($faq['mainEntity'])->toBe($questions);
});

it('offers a trial and self-hosting before the Attio comparison', function (): void {
    $hero = (new Crawler($this->get('/alternatives/attio')->assertOk()->getContent()))->filter('#attio-intro');

    expect($hero->filter('a[href="'.route('login').'"]'))->toHaveCount(1)
        ->and($hero->filter('a[href="'.route('selfHosted').'"]'))->toHaveCount(1);
});

it('keeps every primary source of the Attio page in the markdown response', function (): void {
    $html = $this->get('/alternatives/attio')->assertOk()->getContent();
    $markdown = $this->get('/alternatives/attio', ['Accept' => 'text/markdown'])->assertOk()->getContent();

    $sources = array_filter(
        array_unique((new Crawler($html))->filter('main a[href^="https://"]')->each(fn (Crawler $link): string => (string) $link->attr('href'))),
        fn (string $href): bool => ! str_starts_with($href, url('/')),
    );
    $missing = array_values(array_filter($sources, fn (string $source): bool => ! str_contains($markdown, $source)));

    expect($sources)->not->toBeEmpty()
        ->and($missing)->toBe([]);
});
