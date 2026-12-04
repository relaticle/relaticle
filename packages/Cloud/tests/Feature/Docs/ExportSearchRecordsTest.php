<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Relaticle\Cloud\Docs\Console\ExportSearchRecordsCommand;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocsRepository;

mutates(ExportSearchRecordsCommand::class, BuildSearchIndex::class);

beforeEach(function (): void {
    Storage::fake('local');
    $this->outputPath = storage_path('framework/testing/docs-search-'.Str::random(8));
});

afterEach(function (): void {
    File::deleteDirectory($this->outputPath);
});

/** @return list<array{url: string, content: string, language: string, meta: array{title: string, section: string, crumb: string}, filters: array{area: list<string>}}> */
function exportedSearchRecords(string $path, string $locale): array
{
    return json_decode((string) file_get_contents("{$path}/records-{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);
}

it('writes one record per section per locale with its area filter', function (): void {
    config()->set('documentation.public_url', 'https://docs.example.test');

    $this->artisan('docs:search-records', ['--path' => $this->outputPath])->assertSuccessful();

    foreach (config('app.available_locales') as $locale) {
        $records = exportedSearchRecords($this->outputPath, $locale);

        expect($records)->toHaveSameSize(app(BuildSearchIndex::class)($locale, withCode: true)['records'])
            ->and(array_unique(array_column($records, 'language')))->toBe([$locale])
            ->and(collect($records)->pluck('url')->every(fn (string $url): bool => str_starts_with($url, $locale === 'en' ? '/' : "/{$locale}/")))->toBeTrue()
            ->and(collect($records)->pluck('filters.area')->flatten()->unique()->sort()->values()->all())->toBe(['docs', 'help'])
            ->and(collect($records)->every(fn (array $record): bool => array_keys($record['meta']) === ['title', 'section', 'crumb']))->toBeTrue();
    }

    $english = collect(exportedSearchRecords($this->outputPath, 'en'));
    $section = $english->firstWhere('url', '/help/getting-started/create-your-first-company#if-you-dont-see-the-fields-you-expect');
    $guide = $english->firstWhere('url', '/developers/mcp');

    expect($section['meta']['section'])->toBe("If you don't see the fields you expect")
        ->and($section['meta']['crumb'])->toBe('Getting started')
        ->and($section['filters'])->toBe(['area' => ['help']])
        ->and($section['content'])->toContain('Custom attributes')
        ->and($guide['meta']['crumb'])->toBe(app(DocsRepository::class)->findCategory('docs/mcp')->title)
        ->and($guide['filters'])->toBe(['area' => ['docs']]);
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

    $exported = collect(exportedSearchRecords($this->outputPath, 'en'))->firstWhere('meta.section', 'Connect');
    $forRela = collect(app(BuildSearchIndex::class)('en')['records'])->firstWhere('section', 'Connect');

    File::deleteDirectory($content);

    expect($exported['content'])->toContain('quokka-cli attach --server zephyr')
        ->and($exported['content'])->toContain('QUOKKA_TOKEN')
        ->and($forRela['content'])->not->toContain('zephyr')
        ->and($forRela['content'])->not->toContain('QUOKKA_TOKEN');
});

it('adds one record per api operation when the spec exists', function (): void {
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

    $operations = collect(exportedSearchRecords($this->outputPath, 'en'))->filter(fn (array $record): bool => $record['filters']['area'] === ['api'])->values();
    $show = $operations->firstWhere('url', '/developers/api#tag/ledgers/get-api-v1-ledgers-id');
    $create = $operations->firstWhere('url', '/developers/api#tag/ledger-entries/post-api-v1-ledger-entries');

    expect($operations)->toHaveCount(2)
        ->and($show['meta'])->toBe(['title' => 'Ledgers', 'section' => 'Show a ledger', 'crumb' => __('cloud::docs.tabs.api')])
        ->and($show['content'])->toContain('Returns one ledger with its balance_cents.')
        ->and($show['content'])->toContain('include_archived')
        ->and($show['content'])->toContain('GET /api/v1/ledgers/{id}')
        ->and($create['meta']['section'])->toBe('POST /api/v1/ledger-entries')
        ->and($create['content'])->toContain('amount_cents')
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

    expect(array_keys($first))->toBe(['records-de.json', 'records-en.json', 'records-es.json', 'records-fr.json'])
        ->and($again)->toBe($first);
});
