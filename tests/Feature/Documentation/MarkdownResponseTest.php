<?php

declare(strict_types=1);

use App\Features\Documentation;
use App\Support\DetectsPublicMarkdownRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\Documentation\Support\ClosestPages;
use Relaticle\Documentation\Support\DocMarkdown;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Spatie\MarkdownResponse\Middleware\ProvideMarkdownResponse;

mutates(DetectsPublicMarkdownRequest::class, DocUrl::class, ClosestPages::class, DocMarkdown::class);

it('names no docs mcp server without cloud', function (): void {
    config()->set('documentation.mcp_url', null);
    $page = app(DocsRepository::class)->pages('en')->first();

    $lines = explode("\n", app(DocMarkdown::class)->page($page));

    expect(array_slice($lines, 0, 3))->toBe([
        '> Documentation index: '.DocUrl::llmsTxt($page->area),
        '',
        "# {$page->title}",
    ]);
});

it('converts a real html table to pipe-table markdown', function (): void {
    Route::middleware(ProvideMarkdownResponse::class)->get('/__markdown-table-fixture', fn () => response(<<<'HTML'
        <html>
        <body>
        <main>
            <table>
                <thead>
                    <tr><th>Plan</th><th>Price</th></tr>
                </thead>
                <tbody>
                    <tr><td>Free</td><td>$0</td></tr>
                    <tr><td>Pro</td><td>$29</td></tr>
                </tbody>
            </table>
        </main>
        </body>
        </html>
        HTML));

    $markdown = $this->get('/__markdown-table-fixture', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->getContent();

    expect($markdown)->toContain('| Plan | Price |')
        ->and($markdown)->toContain('| Free | $0 |')
        ->and($markdown)->toContain('| Pro | $29 |');
});

it('gives agents a markdown 404 that links the indexes', function (array $headers, string $url): void {
    $this->get($url, $headers)
        ->assertNotFound()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8')
        ->assertSee('# Not found', false)
        ->assertSee(DocUrl::root().'/llms.txt', false)
        ->assertSee(DocUrl::area(DocUrl::HELP), false)
        ->assertSee(DocUrl::area(DocUrl::DOCS), false)
        ->assertSee(route('openapi.json'), false);
})->with([
    'markdown accept header' => [['Accept' => 'text/markdown'], '/no-such-page'],
    'ai user agent' => [['Accept' => '*/*', 'User-Agent' => 'Mozilla/5.0 (compatible; ClaudeBot/1.0)'], '/no-such-page'],
    'md suffix' => [['Accept' => '*/*'], '/no-such-page.md'],
]);

it('keeps the html 404 for browsers, including in-app wire:navigate fetches', function (array $headers): void {
    $this->get('/no-such-page', $headers)
        ->assertNotFound()
        ->assertHeader('content-type', 'text/html; charset=UTF-8');
})->with([
    'page load' => [['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8']],
    'wire:navigate' => [['Accept' => '*/*', 'X-Livewire-Navigate' => '1']],
    'generic client' => [['Accept' => '*/*']],
]);

it('keeps the json 404 for the api', function (): void {
    $this->getJson('/api/v1/no-such-endpoint')
        ->assertNotFound()
        ->assertHeader('content-type', 'application/json');

    $this->get('/api/v1/no-such-endpoint', ['Accept' => 'text/markdown'])
        ->assertNotFound()
        ->assertHeader('content-type', 'application/json');
});

it('serves no markdown 404 while markdown responses are switched off', function (): void {
    config(['markdown-response.enabled' => false]);

    expect($this->get('/no-such-page', ['Accept' => 'text/markdown'])->assertNotFound()->headers->get('content-type'))
        ->not->toContain('text/markdown');
});

it('echoes the missing url as inert code in the markdown 404', function (string $path): void {
    $body = $this->get($path, ['Accept' => 'text/markdown'])->assertNotFound()->getContent();

    expect($body)->toMatch('/^Nothing lives at `[^`\n]+`\.$/m');
})->with([
    'markdown link' => ['/x[login](https://evil.example)'],
    'backtick breakout' => ['/x`[login](https://evil.example)`'],
]);

it('builds the markdown 404 index links from the documentation public url', function (): void {
    config()->set('documentation.public_url', 'https://docs.example.test');

    $this->get('/no-such-page', ['Accept' => 'text/markdown'])
        ->assertNotFound()
        ->assertSee('- Site index: https://docs.example.test/llms.txt', false)
        ->assertSee('- Help center: https://docs.example.test/help', false)
        ->assertSee('- Developer docs: https://docs.example.test/developers', false);
});

it('suggests the closest pages in the markdown 404', function (string $path, array $expected): void {
    $body = $this->get($path, ['Accept' => '*/*'])
        ->assertNotFound()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8')
        ->getContent();

    $docs = app(DocsRepository::class);
    $lines = array_map(function (string $contentPath) use ($docs): string {
        $page = $docs->find($contentPath, 'en');

        return "- {$page->title}: ".DocUrl::page($page);
    }, $expected);

    expect($body)->toContain('# Not found')
        ->and(closestPageLines($body))->toBe($lines);
})->with([
    'misspelt slug' => ['/help/getting-started/create-your-frist-company.md', ['help/getting-started/create-your-first-company', 'help/getting-started/add-your-first-person']],
    'more than three matches' => ['/help/records/to-records.md', ['help/records/people-records', 'help/records/company-records', 'help/records/opportunity-records']],
    'shared category prefix only' => ['/help/getting-started/zzzz.md', []],
    'segment under three characters' => ['/developers/mc.md', []],
    'misspelt developer category' => ['/developers/rest-apii.md', ['docs/rest-api/overview']],
    'misspelt developer page' => ['/developers/mcp/laravel-agent-kt.md', ['docs/mcp/laravel-agent-kit']],
]);

it('links the closest pages at their english url from a localized path', function (): void {
    $body = $this->get('/de/developers/mcpp.md', ['Accept' => '*/*'])->assertNotFound()->getContent();

    expect(closestPageLines($body))->toContain('- Connect an AI agent to the MCP server: '.DocUrl::root().'/developers/mcp')
        ->and(implode("\n", closestPageLines($body)))->not->toContain('/de/');
});

it('suggests a page scoring exactly 60 and drops one just under', function (): void {
    $root = storage_path('framework/testing/closest-pages-'.Str::random(8));
    $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    File::ensureDirectoryExists("{$root}/help/fixture");
    File::put("{$root}/help/fixture/_index.md", "---\ntitle: Fixture\ndescription: A fixture category.\norder: 1\n---\n\nBody.\n");
    File::put("{$root}/help/fixture/abcdefqrst.md", "---\ntitle: At the threshold\ndescription: Scores 60.\norder: 1\n---\n\nBody.\n");
    File::put("{$root}/help/fixture/abcdefgh-xxxxxxxx.md", "---\ntitle: Under the threshold\ndescription: Scores 59.26.\norder: 2\n---\n\nBody.\n");
    config()->set('documentation.content_path', $root);
    config()->set('documentation.cache.enabled', false);
    app()->forgetInstance(DocsRepository::class);

    $body = $this->get('/zz/abcdefghij.md', ['Accept' => '*/*'])->assertNotFound()->getContent();

    expect(closestPageLines($body))->toBe(['- At the threshold: '.DocUrl::helpPage('fixture', 'abcdefqrst')]);
});

it('strips the md suffix when suffix detection is off', function (): void {
    config()->set('markdown-response.detection.detect_via_md_suffix', false);

    $page = app(DocsRepository::class)->find('help/import/prepare-your-csv', 'en');

    $body = $this->get('/help/import/your-csv.md', ['Accept' => 'text/markdown'])
        ->assertNotFound()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8')
        ->getContent();

    expect(closestPageLines($body))->toBe(["- {$page->title}: ".DocUrl::page($page)]);
});

it('lists no closest pages for an unrelated path', function (): void {
    $this->get('/no-such-page', ['Accept' => 'text/markdown'])
        ->assertNotFound()
        ->assertDontSee('## Closest pages', false);
});

it('lists no closest pages when the documentation feature is off', function (): void {
    Feature::for(null)->deactivate(Documentation::class);

    $this->get('/help/getting-started/create-your-frist-company.md', ['Accept' => '*/*'])
        ->assertNotFound()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8')
        ->assertSee('# Not found', false)
        ->assertDontSee('## Closest pages', false);
});

/** @return list<string> */
function closestPageLines(string $body): array
{
    if (! str_contains($body, "## Closest pages\n\n")) {
        return [];
    }

    return array_values(array_filter(explode("\n", Str::after($body, "## Closest pages\n\n"))));
}
