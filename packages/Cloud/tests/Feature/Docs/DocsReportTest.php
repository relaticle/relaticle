<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Relaticle\Cloud\Docs\Console\DocsReportCommand;
use Relaticle\Cloud\Docs\Models\DocFeedback;
use Relaticle\Cloud\Docs\Models\DocSearchGap;
use Relaticle\Cloud\Docs\Queries\DocsSignalsQuery;

mutates(DocsReportCommand::class, DocsSignalsQuery::class);

/** @return list<list<list<string>>> */
function docsReportTables(string $output): array
{
    $tables = [];
    $rows = null;

    foreach (explode("\n", $output) as $line) {
        $line = trim($line);

        if (str_starts_with($line, '+')) {
            continue;
        }

        if (str_starts_with($line, '|')) {
            $rows[] = array_map(trim(...), explode('|', trim($line, '|')));
        } elseif ($rows !== null) {
            $tables[] = array_slice($rows, 1);
            $rows = null;
        }
    }

    return $tables;
}

/** @param  array<string, mixed>  $options */
function runDocsReport(array $options = []): array
{
    expect(Artisan::call('docs:report', $options))->toBe(Command::SUCCESS);

    return docsReportTables(Artisan::output());
}

function seedDocFeedback(string $path, bool $helpful, string $at, ?string $comment = null): void
{
    DocFeedback::query()->insert(['path' => $path, 'locale' => 'en', 'helpful' => $helpful, 'comment' => $comment, 'created_at' => $at]);
}

function seedDocAgentHits(string $day, string $path, string $format, int $hits, string $agent = 'gptbot'): void
{
    DB::table('doc_agent_hits')->insert(['day' => $day, 'path' => $path, 'agent' => $agent, 'format' => $format, 'hits' => $hits]);
}

function seedDocSearchGaps(string $query, string $source, int $times, string $at): void
{
    foreach (range(1, $times) as $ignored) {
        DocSearchGap::query()->insert(['query' => $query, 'source' => $source, 'locale' => 'en', 'created_at' => $at]);
    }
}

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
});

it('lists pages by no votes with their yes votes and three latest comments', function (): void {
    seedDocFeedback('help/import/csv', false, '2026-11-01 09:00:00', 'oldest');
    seedDocFeedback('help/import/csv', false, '2026-11-02 09:00:00', 'second');
    seedDocFeedback('help/import/csv', false, '2026-11-03 09:00:00', str_repeat('a', 80));
    seedDocFeedback('help/import/csv', false, '2026-11-04 09:00:00', 'newest');
    seedDocFeedback('help/import/csv', true, '2026-11-05 09:00:00');
    seedDocFeedback('docs/mcp/overview', false, '2026-11-06 09:00:00');
    seedDocFeedback('docs/mcp/overview', true, '2026-11-06 10:00:00');
    seedDocFeedback('docs/mcp/overview', true, '2026-11-06 11:00:00');
    seedDocFeedback('help/billing/plans', false, '2026-11-07 09:00:00');
    seedDocFeedback('help/billing/plans', false, '2026-10-13 09:59:59', 'outside');
    seedDocFeedback('help/tasks/create', false, '2026-10-01 09:00:00', 'outside');

    expect(runDocsReport()[0])->toBe([
        ['help/import/csv', '4', '1', 'newest / '.str_repeat('a', 60).'... / second'],
        ['docs/mcp/overview', '1', '2', ''],
        ['help/billing/plans', '1', '0', ''],
    ]);
});

it('lists agent fetches per path split by html and markdown', function (): void {
    seedDocAgentHits('2026-11-10', 'help/import/csv', 'html', 3);
    seedDocAgentHits('2026-11-11', 'help/import/csv', 'markdown', 5, 'claudebot');
    seedDocAgentHits('2026-10-14', 'llms.txt', 'markdown', 8);
    seedDocAgentHits('2026-11-12', 'de/help/import/csv', 'html', 4);
    seedDocAgentHits('2026-11-12', 'developers/api', 'html', 4);
    seedDocAgentHits('2026-10-13', 'help', 'html', 50);

    expect(runDocsReport()[1])->toBe([
        ['help/import/csv', '3', '5', '8'],
        ['llms.txt', '0', '8', '8'],
        ['de/help/import/csv', '4', '0', '4'],
        ['developers/api', '4', '0', '4'],
    ]);
});

it('lists the 50 most frequent searches that found nothing with their source', function (): void {
    seedDocSearchGaps('webhooks', 'site', 3, '2026-11-10 09:00:00');
    seedDocSearchGaps('webhooks', 'rela', 2, '2026-11-10 09:00:00');
    seedDocSearchGaps('zapier', 'mcp', 3, '2026-11-11 09:00:00');
    seedDocSearchGaps('sso', 'site', 9, '2026-10-12 09:00:00');

    foreach (range(1, 50) as $number) {
        seedDocSearchGaps(sprintf('query %02d', $number), 'site', 1, '2026-11-12 09:00:00');
    }

    $gaps = runDocsReport()[2];

    expect($gaps)->toHaveCount(50)
        ->and(array_slice($gaps, 0, 4))->toBe([
            ['webhooks', 'site', '3'],
            ['zapier', 'mcp', '3'],
            ['webhooks', 'rela', '2'],
            ['query 01', 'site', '1'],
        ])
        ->and(end($gaps))->toBe(['query 47', 'site', '1']);
});

it('reads only the days asked for', function (): void {
    seedDocFeedback('help/import/csv', false, '2026-11-12 23:00:00');
    seedDocFeedback('help/billing/plans', false, '2026-11-11 23:59:59');
    seedDocAgentHits('2026-11-12', 'help/import/csv', 'html', 2);
    seedDocAgentHits('2026-11-11', 'help/billing/plans', 'html', 2);
    seedDocSearchGaps('webhooks', 'site', 1, '2026-11-12 00:00:00');
    seedDocSearchGaps('zapier', 'site', 1, '2026-11-11 12:00:00');

    expect(runDocsReport(['--days' => 1]))->toBe([
        [['help/import/csv', '1', '0', '']],
        [['help/import/csv', '2', '0', '2']],
        [['webhooks', 'site', '1']],
    ]);
});

it('refuses a window outside 1 to 365 days', function (string $days): void {
    $this->artisan('docs:report', ['--days' => $days])->assertExitCode(Command::INVALID);
})->with(['0', '366', '-3', '1.5', 'thirty']);
