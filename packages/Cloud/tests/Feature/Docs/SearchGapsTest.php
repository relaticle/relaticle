<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Tools\SearchDocsTool;
use Relaticle\Cloud\Docs\Actions\RecordDocsSearchGap;
use Relaticle\Cloud\Docs\Http\Controllers\DocsSearchGapController;
use Relaticle\Cloud\Docs\Http\Requests\DocsSearchGapRequest;
use Relaticle\Cloud\Docs\Listeners\RecordDocsSearchMiss;
use Relaticle\Cloud\Docs\Mcp\DocsServer;
use Relaticle\Cloud\Docs\Mcp\Tools\SearchDocsTool as McpSearchDocsTool;
use Relaticle\Cloud\Docs\Models\DocSearchGap;

mutates(RecordDocsSearchGap::class, RecordDocsSearchMiss::class, DocsSearchGapController::class, DocsSearchGapRequest::class, DocSearchGap::class);

/** @return list<array{string, string, string}> */
function docSearchGaps(): array
{
    return DocSearchGap::query()->orderBy('id')->get()
        ->map(fn (DocSearchGap $gap): array => [$gap->query, $gap->source, $gap->locale])
        ->all();
}

it('records a rela docs search that found nothing', function (): void {
    resolve(SearchDocsTool::class)->handle(new Request(['query' => '  Zxqv   WIBBLEFROTZ ']));

    expect(docSearchGaps())->toBe([['zxqv wibblefrotz', 'rela', 'en']])
        ->and(DocSearchGap::query()->sole()->created_at)->not->toBeNull();
});

it('records an mcp docs search that found nothing', function (): void {
    DocsServer::tool(McpSearchDocsTool::class, ['query' => 'zxqv wibblefrotz', 'locale' => 'de'])
        ->assertOk()
        ->assertStructuredContent(['results' => []]);

    expect(docSearchGaps())->toBe([['zxqv wibblefrotz', 'mcp', 'de']]);
});

it('records nothing for a search with results', function (): void {
    resolve(SearchDocsTool::class)->handle(new Request(['query' => 'import csv']));
    DocsServer::tool(McpSearchDocsTool::class, ['query' => 'import csv'])->assertOk();

    expect(DocSearchGap::query()->count())->toBe(0);
});

it('records a site search beacon cut to 100 characters', function (): void {
    $this->post(route('docs.search-gaps'), [
        'query' => "  Über\t ".str_repeat('Ü', 120),
        'locale' => 'fr',
    ])->assertNoContent();

    expect(docSearchGaps())->toBe([['über '.str_repeat('ü', 95), 'site', 'fr']]);
});

it('keeps no query that is too short or looks like personal data', function (string $query): void {
    $this->post(route('docs.search-gaps'), ['query' => $query, 'locale' => 'en'])->assertNoContent();

    expect(DocSearchGap::query()->count())->toBe(0);
})->with([
    'one character' => ' x ',
    'email address' => 'reset password for Jane.Doe@example.com',
    'phone number' => 'call +1 (555) 123-4567',
    'email cut at the limit' => str_repeat('a', 95).' jane@example.com',
    'email with a long domain ending' => 'invite ops@relaticle.agency',
]);

it('keeps a query that names a package version', function (string $query): void {
    $this->post(route('docs.search-gaps'), ['query' => $query, 'locale' => 'en'])->assertNoContent();

    expect(DocSearchGap::query()->pluck('query')->all())->toBe([$query]);
})->with([
    'npm install' => 'npm i foo@1.2.3',
    'scoped package' => '@scalar/api-reference@1.86.1',
]);

it('still answers a search that missed when the gap cannot be written', function (): void {
    Exceptions::fake();
    Schema::rename('doc_search_gaps', 'doc_search_gaps_unavailable');

    $rela = json_decode(resolve(SearchDocsTool::class)->handle(new Request(['query' => 'zxqv wibblefrotz'])), true);

    DocsServer::tool(McpSearchDocsTool::class, ['query' => 'zxqv wibblefrotz'])
        ->assertOk()
        ->assertStructuredContent(['results' => []]);

    expect($rela['results'])->toBe([])
        ->and($rela['note'])->toContain('not covered');

    Exceptions::assertReported(QueryException::class);
});

it('rejects a beacon without a query or with an unknown locale', function (array $payload): void {
    $this->postJson(route('docs.search-gaps'), $payload)->assertUnprocessable();

    expect(DocSearchGap::query()->count())->toBe(0);
})->with([
    'missing query' => [['locale' => 'en']],
    'unknown locale' => [['query' => 'zxqv wibblefrotz', 'locale' => 'xx']],
    'long query' => [['query' => str_repeat('a', 501), 'locale' => 'en']],
]);

it('stores no ip, user or session', function (): void {
    expect(Schema::getColumnListing('doc_search_gaps'))
        ->toEqualCanonicalizing(['id', 'query', 'source', 'locale', 'created_at']);
});

it('prunes gaps after 90 days', function (): void {
    $this->travelTo(now()->subDays(91));
    $this->post(route('docs.search-gaps'), ['query' => 'old gap', 'locale' => 'en'])->assertNoContent();

    $this->travelBack();
    $this->travelTo(now()->subDays(89));
    $this->post(route('docs.search-gaps'), ['query' => 'recent gap', 'locale' => 'en'])->assertNoContent();

    $this->travelBack();
    $this->artisan('model:prune', ['--model' => [DocSearchGap::class]])->assertSuccessful();

    expect(DocSearchGap::query()->pluck('query')->all())->toBe(['recent gap']);
});

it('throttles beacons', function (): void {
    $payload = ['query' => 'zxqv wibblefrotz', 'locale' => 'en'];

    foreach (range(1, 10) as $attempt) {
        $this->post(route('docs.search-gaps'), $payload)->assertNoContent();
    }

    $this->post(route('docs.search-gaps'), $payload)->assertTooManyRequests();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->post(route('docs.search-gaps'), $payload)
        ->assertNoContent();

    expect(DocSearchGap::query()->count())->toBe(11);
});

it('caps beacons from one visitor at 200 a day', function (): void {
    $this->travelTo('2026-12-04 08:00:00');
    $payload = ['query' => 'zxqv wibblefrotz', 'locale' => 'en'];

    foreach (range(0, 19) as $minute) {
        $this->travelTo(now()->setTime(8, $minute));

        foreach (range(1, 10) as $attempt) {
            $this->post(route('docs.search-gaps'), $payload)->assertNoContent();
        }
    }

    $this->travelTo(now()->setTime(8, 30));
    $this->post(route('docs.search-gaps'), $payload)->assertTooManyRequests();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->post(route('docs.search-gaps'), $payload)
        ->assertNoContent();

    expect(DocSearchGap::query()->count())->toBe(201);
});
