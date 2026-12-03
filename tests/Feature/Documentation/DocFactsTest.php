<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Mcp\Servers\RelaticleServer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Relaticle\Documentation\Facts\CoreFacts;
use Relaticle\Documentation\Facts\DocFacts;
use Relaticle\Documentation\Facts\McpToolCatalog;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\ImportWizard\Enums\ImportEntityType;

mutates(DocFacts::class, DocsRepository::class, CoreFacts::class, McpToolCatalog::class, Plan::class);

beforeEach(function (): void {
    $this->fixturePath = storage_path('framework/testing/doc-facts-'.Str::random(8));
});

afterEach(function (): void {
    File::deleteDirectory($this->fixturePath);
});

function writeFactsFixture(string $root, string $body): void
{
    File::ensureDirectoryExists("{$root}/help/open");
    File::ensureDirectoryExists("{$root}/de/help/open");
    File::put("{$root}/help/open/_index.md", "---\ntitle: Open\ndescription: An open category.\norder: 1\n---\n\nCategory {{ fact:test.rows }}.\n");
    File::put("{$root}/help/open/page.md", "---\ntitle: Page\ndescription: An English page.\norder: 1\n---\n\n## Limits\n\n{$body}\n");
    File::put("{$root}/de/help/open/_index.md", "---\ntitle: Offen\ndescription: Eine offene Kategorie.\norder: 1\n---\n\nKategorie.\n");
    File::put("{$root}/de/help/open/page.md", "---\ntitle: Seite\ndescription: Eine deutsche Seite.\norder: 1\n---\n\n## Grenzen\n\n{$body}\n");

    Config::set('documentation.content_path', $root);
    Config::set('documentation.cache.enabled', false);
}

it('expands a fact token in the page body, its search records and its category body', function (): void {
    writeFactsFixture($this->fixturePath, 'Up to {{ fact:test.rows }} rows.');
    app(DocFacts::class)->define('test.rows', fn (): string => '10,000');

    $repository = new DocsRepository;
    $records = (new BuildSearchIndex($repository))('en')['records'];

    expect($repository->find('help/open/page', 'en')->body)->toContain('Up to 10,000 rows.')
        ->and($repository->findCategory('help/open', 'en')->body)->toContain('Category 10,000.')
        ->and(collect($records)->where('path', 'help/open/page')->pluck('content')->implode(' '))->toContain('10,000');
});

it('resolves facts in the locale of the manifest being built', function (): void {
    writeFactsFixture($this->fixturePath, 'Locale {{ fact:test.locale }}.');
    app(DocFacts::class)->define('test.locale', fn (): string => app()->getLocale());
    app()->setLocale('en');

    $repository = new DocsRepository;

    expect($repository->find('help/open/page', 'de')->body)->toContain('Locale de.')
        ->and($repository->find('help/open/page', 'en')->body)->toContain('Locale en.')
        ->and(app()->getLocale())->toBe('en');
});

it('rebuilds the cached manifest when a fact changes and no file does', function (): void {
    writeFactsFixture($this->fixturePath, 'Up to {{ fact:test.rows }} rows.');
    Config::set('app.debug', false);
    Config::set('documentation.cache.enabled', true);
    Cache::forget('documentation.manifest.en');
    app(DocFacts::class)->define('test.rows', fn (): string => '10,000');

    expect((new DocsRepository)->find('help/open/page', 'en')->body)->toContain('Up to 10,000 rows.')
        ->and(Cache::has('documentation.manifest.en'))->toBeTrue();

    app(DocFacts::class)->define('test.rows', fn (): string => '20,000');

    expect((new DocsRepository)->find('help/open/page', 'en')->body)->toContain('Up to 20,000 rows.');
});

it('leaves an unknown token literal instead of failing the page', function (): void {
    writeFactsFixture($this->fixturePath, 'Up to {{ fact:no.such }} rows.');

    $page = (new DocsRepository)->find('help/open/page', 'en');

    expect($page)->not->toBeNull()
        ->and($page->body)->toContain('Up to {{ fact:no.such }} rows.')
        ->and(app(DocFacts::class)->unknownIn($page->body))->toBe(['no.such']);
});

it('leaves a fact token inside fenced code literal', function (): void {
    writeFactsFixture($this->fixturePath, "Up to {{ fact:test.rows }} rows.\n\n```md\n{{ fact:test.rows }}\n```");
    app(DocFacts::class)->define('test.rows', fn (): string => '10,000');

    $body = (new DocsRepository)->find('help/open/page', 'en')->body;

    expect($body)->toContain('Up to 10,000 rows.')
        ->and($body)->toContain("```md\n{{ fact:test.rows }}\n```")
        ->and(app(DocFacts::class)->unknownIn("```\n{{ fact:no.such }}\n```"))->toBe([]);
});

it('skips every code block the commonmark parser finds', function (string $markdown, string $expanded): void {
    $facts = new DocFacts;
    $facts->define('test.rows', fn (): string => '10,000');
    $facts->define('code.rows', fn (): string => 'EXPANDED');

    $prose = new DocFacts;
    $prose->define('test.rows', fn (): string => '10,000');

    expect($facts->expand($markdown))->toBe($expanded)
        ->and($prose->unknownIn($markdown))->toBe([]);
})->with([
    'tilde fence' => ["~~~\n{{ fact:code.rows }}\n~~~\n\n{{ fact:test.rows }}", "~~~\n{{ fact:code.rows }}\n~~~\n\n10,000"],
    'four backticks around three' => ["````md\n```\n{{ fact:code.rows }}\n```\n````\n\n{{ fact:test.rows }}", "````md\n```\n{{ fact:code.rows }}\n```\n````\n\n10,000"],
    'fence opened on a numbered item' => ["1. ```bash\n   {{ fact:code.rows }}\n   ```\n\n{{ fact:test.rows }}", "1. ```bash\n   {{ fact:code.rows }}\n   ```\n\n10,000"],
    'fence opened on a bullet item' => ["- ```bash\n  {{ fact:code.rows }}\n  ```\n\n{{ fact:test.rows }}", "- ```bash\n  {{ fact:code.rows }}\n  ```\n\n10,000"],
    'fence indented under a numbered step' => ["1. Run this:\n\n    ```bash\n    {{ fact:code.rows }}\n    ```\n\n{{ fact:test.rows }}", "1. Run this:\n\n    ```bash\n    {{ fact:code.rows }}\n    ```\n\n10,000"],
    'tab-indented fence under a numbered step' => ["1. Run this:\n\n\t```bash\n\t{{ fact:code.rows }}\n\t```\n\n{{ fact:test.rows }}", "1. Run this:\n\n\t```bash\n\t{{ fact:code.rows }}\n\t```\n\n10,000"],
    'fence inside a blockquote' => ["> ```\n> {{ fact:code.rows }}\n> ```\n\n{{ fact:test.rows }}", "> ```\n> {{ fact:code.rows }}\n> ```\n\n10,000"],
    'indented code block' => ["Example:\n\n    {{ fact:code.rows }}\n\n{{ fact:test.rows }}", "Example:\n\n    {{ fact:code.rows }}\n\n10,000"],
    'unclosed fence at end of file' => ["{{ fact:test.rows }}\n\n```\n{{ fact:code.rows }}\n\nmore", "10,000\n\n```\n{{ fact:code.rows }}\n\nmore"],
    'inline code before a token' => ["```x``` text\n{{ fact:test.rows }}", "```x``` text\n10,000"],
    'token split across lines' => ["{{\nfact:code.rows }} and {{ fact:test.rows }}", "{{\nfact:code.rows }} and 10,000"],
]);

it('rebuilds the cached manifest for another locale when only its fact value changes', function (): void {
    writeFactsFixture($this->fixturePath, 'Value {{ fact:test.value }}.');
    Config::set('app.debug', false);
    Config::set('documentation.cache.enabled', true);
    Cache::forget('documentation.manifest.de');
    app()->setLocale('en');
    app(DocFacts::class)->define('test.value', fn (): string => app()->getLocale() === 'de' ? 'eins' : 'same');

    expect((new DocsRepository)->find('help/open/page', 'de')->body)->toContain('Value eins.');

    app(DocFacts::class)->define('test.value', fn (): string => app()->getLocale() === 'de' ? 'zwei' : 'same');

    expect((new DocsRepository)->find('help/open/page', 'de')->body)->toContain('Value zwei.');
});

it('rejects a fact key that no token can match', function (): void {
    expect(fn () => (new DocFacts)->define('Test Rows', fn (): string => '10,000'))
        ->toThrow(InvalidArgumentException::class, 'Test Rows');
});

it('lists every MCP tool the server registers in exactly one docs group', function (): void {
    $grouped = array_merge(...array_values(McpToolCatalog::GROUPS));
    $registered = (new ReflectionClass(RelaticleServer::class))->getProperty('tools')->getDefaultValue();

    expect($grouped)->toHaveCount(count(array_unique($grouped)))
        ->and($grouped)->toEqualCanonicalizing($registered);
});

it('has a docs description for every MCP tool in every locale', function (): void {
    $keys = collect(McpToolCatalog::GROUPS)
        ->flatten()
        ->map(fn (string $tool): string => 'docs-mcp-tools.tools.'.app($tool)->name())
        ->merge(array_map(fn (string $group): string => "docs-mcp-tools.groups.{$group}", array_keys(McpToolCatalog::GROUPS)));

    $missing = collect(config('app.available_locales'))
        ->crossJoin($keys)
        ->filter(fn (array $pair): bool => trans($pair[1], [], $pair[0]) === $pair[1])
        ->map(fn (array $pair): string => implode(' ', $pair))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('states the API limits the API enforces', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $token = $user->createToken('test', ['*'])->plainTextToken;
    $limit = $this->withToken($token)->getJson('/api/v1/companies')->assertOk()->headers->get('X-RateLimit-Limit');

    $facts = new DocFacts;
    CoreFacts::register($facts);

    expect($user->personalWorkspace()->plan)->toBe(Plan::Free)
        ->and($facts->expand('{{ fact:api.limits }}'))->toContain('| '.__('Reads per token')." | {$limit} |");
});

it('names every import record type', function (): void {
    $expanded = app(DocFacts::class)->expand('{{ fact:import.record_types }}');

    foreach (ImportEntityType::cases() as $type) {
        expect($expanded)->toContain($type->label());
    }
});
