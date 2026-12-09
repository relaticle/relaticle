<?php

declare(strict_types=1);

use App\Support\Locales;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Relaticle\Cloud\Docs\Console\ExportSearchRecordsCommand;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

mutates(ExportSearchRecordsCommand::class, BuildSearchIndex::class);

beforeEach(function (): void {
    Storage::fake('local');
    $this->outputPath = storage_path('framework/testing/docs-search-'.Str::random(8));
});

afterEach(function (): void {
    File::deleteDirectory($this->outputPath);
});

/** @return list<array{url: string, language: string, meta: array{title: string, crumb: string, topic: string}, filters: array{area: list<string>}, sections: list<array{anchor: string, title: string, content: string}>}> */
function exportedSearchRecords(string $path, string $locale): array
{
    return json_decode((string) file_get_contents("{$path}/records-{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);
}

it('writes one record per page per locale with its sections in order and its area filter', function (): void {
    config()->set('documentation.public_url', 'https://docs.example.test');

    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();

    foreach (LocalizedUrl::locales() as $locale) {
        $records = exportedSearchRecords($this->outputPath, $locale);
        $sections = app(BuildSearchIndex::class)($locale, withCode: true)['records'];

        expect($records)->toHaveSameSize(array_unique(array_column($sections, 'path')))
            ->and(collect($records)->pluck('sections')->flatten(1))->toHaveSameSize($sections)
            ->and(array_unique(array_column($records, 'language')))->toBe([$locale])
            ->and(collect($records)->pluck('url')->every(fn (string $url): bool => str_starts_with($url, $locale === 'en' ? '/' : "/{$locale}/") && ! str_contains($url, '#')))->toBeTrue()
            ->and(collect($records)->pluck('filters.area')->flatten()->unique()->sort()->values()->all())->toBe(['docs', 'help'])
            ->and(collect($records)->every(fn (array $record): bool => array_keys($record['meta']) === ['title', 'crumb', 'topic']))->toBeTrue();
    }

    $english = collect(exportedSearchRecords($this->outputPath, 'en'));
    $page = $english->firstWhere('url', '/help/getting-started/create-your-first-company');
    $limits = collect($page['sections'])->firstWhere('anchor', 'limits-and-what-it-cant-do');
    $guide = $english->firstWhere('url', '/developers/mcp');

    expect($page['meta']['title'])->toBe(app(DocsRepository::class)->find('help/getting-started/create-your-first-company')->title)
        ->and($page['meta']['crumb'])->toBe('Getting started')
        ->and($page['filters'])->toBe(['area' => ['help']])
        ->and($page['sections'][0]['anchor'])->toBe('')
        ->and($limits['title'])->toBe("Limits and what it can't do")
        ->and($limits['content'])->toContain('Custom attributes')
        ->and($guide['meta']['crumb'])->toBe(app(DocsRepository::class)->findCategory('docs/mcp')->title)
        ->and($guide['filters'])->toBe(['area' => ['docs']]);
});

it('gives each page its category description as a topic', function (): void {
    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();

    $update = collect(exportedSearchRecords($this->outputPath, 'en'))->firstWhere('url', '/help/import/update-existing-records');

    expect($update['meta']['topic'])->toBe(app(DocsRepository::class)->findCategory('help/import')->description)
        ->and($update['meta']['topic'])->toContain('CSV');
});

it('writes prose without table syntax, list markers or directive fences', function (): void {
    $content = storage_path('framework/testing/docs-search-content-'.Str::random(8));
    File::ensureDirectoryExists("{$content}/help/ledgers");
    File::put("{$content}/help/ledgers/_index.md", "---\ntitle: Ledgers\ndescription: Keep ledgers in step.\norder: 1\n---\n");
    File::put("{$content}/help/ledgers/balance-a-ledger.md", <<<'MARKDOWN'
        ---
        title: Balance a ledger
        description: Balances a ledger.
        order: 1
        ---

        :::who
        Owners can do this.
        :::

        ::::steps
        1. Open the **Ledger** page.
        2. Click **Balance**, then **Confirm**.
        ::::

        ## Limits

        | Limit | Detail |
        |:------|-------:|
        | Entries | Up to 500 a day |
        | Undo | None. Check the totals first |

        - Archived ledgers stay as they are.
        * Closed ledgers too.
        MARKDOWN);
    Config::set('documentation.content_path', $content);
    Config::set('documentation.cache.enabled', false);
    app()->forgetInstance(DocsRepository::class);

    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();

    $page = collect(exportedSearchRecords($this->outputPath, 'en'))->firstWhere('url', '/help/ledgers/balance-a-ledger');
    $forRela = collect(app(BuildSearchIndex::class)('en')['records'])->where('path', 'help/ledgers/balance-a-ledger')->pluck('content');

    File::deleteDirectory($content);

    expect(array_column($page['sections'], 'content'))->toBe([
        'Owners can do this. Open the Ledger page. Click Balance, then Confirm.',
        'Entries: Up to 500 a day. Undo: None. Check the totals first. Archived ledgers stay as they are. Closed ledgers too.',
    ])
        ->and($forRela->all())->toBe(array_column($page['sections'], 'content'));
});

it('rebuilds records cached by an older revision of the text cleaning', function (): void {
    Config::set('documentation.cache.enabled', true);
    $repository = app(DocsRepository::class);

    $contentOnlySignature = Locales::within('en', fn (): string => hash('sha256', $repository->pages('en')
        ->map(fn (DocPage $page): string => "{$page->path}:{$page->title}:{$page->body}")
        ->implode('|').'||'.$repository->categories('en')
        ->map(fn (DocCategory $category): string => "{$category->path}:{$category->title}")
        ->implode('|').'||'.DocUrl::root().'||'.DocUrl::localePrefix()));

    Cache::forever('documentation.search-index.en.code', ['signature' => $contentOnlySignature, 'records' => [[
        'path' => 'help/import/update-existing-records',
        'title' => 'Update existing records with an import',
        'section' => 'Limits',
        'anchor' => 'limits',
        'content' => '| Limit | Detail | |---|---| | Undo | None |',
        'url' => '/help/import/update-existing-records#limits',
        'crumb' => 'Importing data',
    ]]]);

    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();

    $contents = collect(exportedSearchRecords($this->outputPath, 'en'))->pluck('sections')->flatten(1)->pluck('content');

    expect($contents)->toHaveSameSize(app(BuildSearchIndex::class)('en', withCode: true)['records'])
        ->and($contents->filter(fn (string $content): bool => str_contains($content, '|---|')))->toBeEmpty();
});

it('keeps code in search records', function (): void {
    $content = storage_path('framework/testing/docs-search-content-'.Str::random(8));
    File::ensureDirectoryExists("{$content}/docs/agents");
    File::put("{$content}/docs/agents/terminal.md", <<<'MARKDOWN'
        ---
        title: Terminal agents
        description: Connects a terminal agent.
        order: 1
        ---

        ## Connect

        Run this in your shell, then set `QUOKKA_TOKEN`.

        ```bash
        quokka-cli attach --server zephyr
        ```
        MARKDOWN);
    Config::set('documentation.content_path', $content);
    Config::set('documentation.cache.enabled', false);
    app()->forgetInstance(DocsRepository::class);

    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();

    $exported = collect(collect(exportedSearchRecords($this->outputPath, 'en'))->firstWhere('url', '/developers/agents/terminal')['sections'])->firstWhere('title', 'Connect');
    $forRela = collect(app(BuildSearchIndex::class)('en')['records'])->firstWhere('section', 'Connect');

    File::deleteDirectory($content);

    expect($exported['content'])->toContain('quokka-cli attach --server zephyr')
        ->and($exported['content'])->toContain('QUOKKA_TOKEN')
        ->and($forRela['content'])->not->toContain('zephyr')
        ->and($forRela['content'])->not->toContain('QUOKKA_TOKEN');
});

it('adds one record per api tag with a section per operation when the spec exists', function (): void {
    Storage::disk('local')->put('scribe/openapi.yaml', <<<'YAML'
        openapi: 3.1.0
        info:
          title: Fixture Ledger API
          version: 1.0.0
        tags:
          - name: Ledgers
          - name: Ledger Entries
        paths:
          /api/v1/ledgers/{id}:
            get:
              tags: [Ledgers]
              summary: Show a ledger
              description: Returns one ledger with its `balance_cents`.
              parameters:
                - name: id
                  in: path
                  required: true
                - name: include_archived
                  in: query
              responses:
                '200':
                  description: The ledger.
            parameters:
              - name: tenant_hint
                in: header
          /api/v1/ledger-entries:
            post:
              tags: [Ledger Entries]
              summary: ''
              requestBody:
                content:
                  application/json:
                    schema:
                      type: object
                      properties:
                        amount_cents:
                          type: integer
              responses:
                '201':
                  description: The entry.
        YAML);

    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();

    $tags = collect(exportedSearchRecords($this->outputPath, 'en'))->filter(fn (array $record): bool => $record['filters']['area'] === ['api'])->values();
    $ledgers = $tags->firstWhere('url', '/developers/api#tag/ledgers');
    $entries = $tags->firstWhere('url', '/developers/api#tag/ledger-entries');

    expect($tags)->toHaveCount(2)
        ->and($ledgers['meta'])->toBe(['title' => 'Ledgers', 'crumb' => __('cloud::docs.tabs.api'), 'topic' => ''])
        ->and($ledgers['sections'])->toHaveCount(1)
        ->and($ledgers['sections'][0]['anchor'])->toBe('tag/ledgers/get-api-v1-ledgers-id')
        ->and($ledgers['sections'][0]['title'])->toBe('Show a ledger')
        ->and($ledgers['sections'][0]['content'])->toContain('Returns one ledger with its balance_cents.')
        ->and($ledgers['sections'][0]['content'])->toContain('include_archived')
        ->and($ledgers['sections'][0]['content'])->toContain('GET /api/v1/ledgers/{id}')
        ->and($entries['sections'][0]['title'])->toBe('POST /api/v1/ledger-entries')
        ->and($entries['sections'][0]['content'])->toContain('amount_cents')
        ->and(collect(exportedSearchRecords($this->outputPath, 'de'))->pluck('filters.area')->flatten())->not->toContain('api');
});

it('removes the records of a locale that is no longer listed', function (): void {
    File::ensureDirectoryExists($this->outputPath);
    File::put("{$this->outputPath}/records-nl.json", '[]');
    File::put("{$this->outputPath}/notes.txt", 'kept');

    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();

    expect(File::exists("{$this->outputPath}/records-nl.json"))->toBeFalse()
        ->and(File::exists("{$this->outputPath}/notes.txt"))->toBeTrue()
        ->and(File::exists("{$this->outputPath}/records-en.json"))->toBeTrue();
});

it('writes the same files twice', function (): void {
    Storage::disk('local')->put('scribe/openapi.yaml', "openapi: 3.1.0\ninfo:\n  title: Fixture\n  version: 1.0.0\npaths:\n  /api/v1/ledgers:\n    get:\n      tags: [Ledgers]\n      summary: List ledgers\n      responses:\n        '200':\n          description: The ledgers.\n");
    $second = "{$this->outputPath}-again";

    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();
    $this->artisan('docs:search-records', ['--path' => $second])->assertSuccessful();

    $files = fn (string $path): array => collect(File::files($path))
        ->mapWithKeys(fn (SplFileInfo $file): array => [$file->getFilename() => hash_file('sha256', $file->getPathname())])
        ->sortKeys()
        ->all();

    $first = $files($this->outputPath);
    $again = $files($second);

    File::deleteDirectory($second);

    expect(array_keys($first))->toBe(['records-de.json', 'records-en.json', 'records-es.json', 'records-fr.json', 'records-it.json'])
        ->and($again)->toBe($first);
});
