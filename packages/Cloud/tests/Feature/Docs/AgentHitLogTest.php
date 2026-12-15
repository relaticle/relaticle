<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Relaticle\Cloud\Docs\Actions\RecordAgentHit;
use Relaticle\Cloud\Docs\Http\Middleware\RecordDocsAgentHit;

mutates(RecordAgentHit::class, RecordDocsAgentHit::class);

const GPTBOT_USER_AGENT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.2; +https://openai.com/gptbot';
const CLAUDE_USER_AGENT = 'Claude-User (claude-code/2.1.0; +https://support.anthropic.com/)';
const SEARCHBOT_USER_AGENT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.3; +https://openai.com/searchbot';
const BROWSER_USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';

/** @return list<array{day: string, path: string, agent: string, format: string, hits: int}> */
function agentHits(): array
{
    return DB::table('doc_agent_hits')
        ->orderBy('path')
        ->orderBy('agent')
        ->orderBy('format')
        ->get()
        ->map(fn (object $row): array => [
            'day' => (string) $row->day,
            'path' => $row->path,
            'agent' => $row->agent,
            'format' => $row->format,
            'hits' => (int) $row->hits,
        ])
        ->all();
}

beforeEach(function (): void {
    $this->travelTo('2026-12-04 10:00:00');
});

it('counts a markdown fetch by an ai agent once per request', function (): void {
    $this->get('/help/getting-started/create-your-first-company', ['User-Agent' => GPTBOT_USER_AGENT])
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8');
    $this->get('/help/getting-started/create-your-first-company', ['User-Agent' => GPTBOT_USER_AGENT])->assertOk();

    expect(agentHits())->toBe([
        ['day' => '2026-12-04', 'path' => 'help/getting-started/create-your-first-company', 'agent' => 'GPTBot', 'format' => 'markdown', 'hits' => 2],
    ]);
});

it('splits html and markdown', function (): void {
    $this->get('/developers', ['User-Agent' => SEARCHBOT_USER_AGENT])
        ->assertOk()
        ->assertHeader('content-type', 'text/html; charset=UTF-8');
    $this->get('/developers', ['User-Agent' => SEARCHBOT_USER_AGENT, 'Accept' => 'text/markdown'])
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8');

    expect(agentHits())->toBe([
        ['day' => '2026-12-04', 'path' => 'developers', 'agent' => 'OAI-SearchBot', 'format' => 'html', 'hits' => 1],
        ['day' => '2026-12-04', 'path' => 'developers', 'agent' => 'OAI-SearchBot', 'format' => 'markdown', 'hits' => 1],
    ]);
});

it('counts an accept text/markdown request as markdown', function (): void {
    $this->get('/help/getting-started', ['User-Agent' => SEARCHBOT_USER_AGENT, 'Accept' => 'text/markdown, text/html;q=0.9'])
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8');

    expect(agentHits())->toBe([
        ['day' => '2026-12-04', 'path' => 'help/getting-started', 'agent' => 'OAI-SearchBot', 'format' => 'markdown', 'hits' => 1],
    ]);
});

it('counts a .md url as markdown under the page path', function (): void {
    $this->get('/de/help/getting-started/create-your-first-company.md', ['User-Agent' => CLAUDE_USER_AGENT])
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8');

    expect(agentHits())->toBe([
        ['day' => '2026-12-04', 'path' => 'de/help/getting-started/create-your-first-company', 'agent' => 'Claude-User', 'format' => 'markdown', 'hits' => 1],
    ]);
});

it('matches the user agent in any case', function (): void {
    $this->get('/help/getting-started', ['User-Agent' => 'gptbot/1.2'])->assertOk();

    expect(agentHits())->toBe([
        ['day' => '2026-12-04', 'path' => 'help/getting-started', 'agent' => 'GPTBot', 'format' => 'markdown', 'hits' => 1],
    ]);
});

it('ignores a browser, a head request, a 404, a redirect and the mcp endpoint', function (): void {
    $this->get('/help/getting-started/create-your-first-company.md', ['User-Agent' => BROWSER_USER_AGENT])->assertOk();
    $this->head('/help/getting-started/create-your-first-company', ['User-Agent' => GPTBOT_USER_AGENT])->assertOk();
    $this->get('/help/getting-started/no-such-page', ['User-Agent' => GPTBOT_USER_AGENT])->assertNotFound();
    $this->get('/developers/laravel-agent-kit', ['User-Agent' => GPTBOT_USER_AGENT])->assertMovedPermanently();
    $this->postJson('/docs-mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['User-Agent' => CLAUDE_USER_AGENT])->assertOk();

    expect(agentHits())->toBe([]);
});

it('stores no ip, user or session', function (): void {
    expect(Schema::getColumnListing('doc_agent_hits'))
        ->toEqualCanonicalizing(['day', 'path', 'agent', 'format', 'hits']);
});

it('counts an llms.txt fetch', function (string $path): void {
    $this->get("/{$path}", ['User-Agent' => GPTBOT_USER_AGENT])->assertOk();

    expect(agentHits())->toBe([
        ['day' => '2026-12-04', 'path' => $path, 'agent' => 'GPTBot', 'format' => 'markdown', 'hits' => 1],
    ]);
})->with(['llms.txt', 'help/llms.txt', 'developers/llms.txt']);

it('counts the api reference', function (): void {
    $this->get('/developers/api', ['User-Agent' => SEARCHBOT_USER_AGENT])->assertOk();

    expect(agentHits())->toBe([
        ['day' => '2026-12-04', 'path' => 'developers/api', 'agent' => 'OAI-SearchBot', 'format' => 'html', 'hits' => 1],
    ]);
});
