<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Relaticle\Cloud\Docs\Models\DocFeedback;
use Relaticle\Cloud\Docs\Models\DocSearchGap;
use Relaticle\Cloud\Docs\Queries\DocsSignalsQuery;

#[Description('Report docs helpfulness votes, AI agent fetches and searches that found nothing. Read-only.')]
#[Signature('docs:report {--days=30 : Window length in whole days, 1 to 365}')]
final class DocsReportCommand extends Command
{
    private const int MAX_DAYS = 365;

    private const int COMMENT_LENGTH = 60;

    public function handle(DocsSignalsQuery $signals): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_DAYS]]);

        if ($days === false) {
            $this->components->error(sprintf('The --days option must be a whole number from 1 to %d.', self::MAX_DAYS));

            return self::INVALID;
        }

        $since = today('UTC')->subDays($days - 1);

        $this->components->info(sprintf('Docs signals for %d %s, from %s to now.', $days, Str::plural('day', $days), $since->format('Y-m-d H:i T')));
        $this->line(sprintf(
            'Votes are kept %d days and unanswered searches %d days, so a longer window shows no older ones. Agent fetches are kept in full.',
            DocFeedback::RETENTION_DAYS,
            DocSearchGap::RETENTION_DAYS,
        ));

        $this->helpfulnessTable($signals->helpfulness($since));
        $this->agentHitsTable($signals->agentHits($since));
        $this->gapsTable($signals->gaps($since), $signals->gapTotals($since));

        return self::SUCCESS;
    }

    /** @param  list<array{path: string, no: int, yes: int, comments: list<string>}>  $pages */
    private function helpfulnessTable(array $pages): void
    {
        $this->newLine();
        $this->line(sprintf(
            'Helpfulness, all languages merged: %d votes on %d pages, %d No and %d Yes.',
            array_sum(array_column($pages, 'no')) + array_sum(array_column($pages, 'yes')),
            count($pages),
            array_sum(array_column($pages, 'no')),
            array_sum(array_column($pages, 'yes')),
        ));

        $this->table(['Page', 'No', 'Yes', 'Latest comments on No'], array_map(fn (array $page): array => [
            $page['path'],
            $page['no'],
            $page['yes'],
            implode(' / ', array_map(fn (string $comment): string => Str::limit(Str::squish($comment), self::COMMENT_LENGTH), $page['comments'])),
        ], $pages));
    }

    /** @param  list<array{path: string, html: int, markdown: int, total: int}>  $paths */
    private function agentHitsTable(array $paths): void
    {
        $this->newLine();
        $this->line(sprintf(
            'AI agent fetches: %d on %d paths, %d HTML and %d Markdown.',
            array_sum(array_column($paths, 'total')),
            count($paths),
            array_sum(array_column($paths, 'html')),
            array_sum(array_column($paths, 'markdown')),
        ));

        $this->table(['Path', 'HTML', 'Markdown', 'Total'], array_map(fn (array $path): array => [
            $path['path'],
            $path['html'],
            $path['markdown'],
            $path['total'],
        ], $paths));
    }

    /**
     * @param  list<array{query: string, sources: array<string, int>, total: int}>  $gaps
     * @param  array{searches: int, queries: int}  $totals
     */
    private function gapsTable(array $gaps, array $totals): void
    {
        $this->newLine();
        $this->line(sprintf(
            'Searches that found nothing: %d searches of %d distinct queries, showing the top %d.',
            $totals['searches'],
            $totals['queries'],
            count($gaps),
        ));

        $this->table(['Query', ...DocSearchGap::SOURCES, 'Total'], array_map(fn (array $gap): array => [
            $gap['query'],
            ...array_values($gap['sources']),
            $gap['total'],
        ], $gaps));
    }
}
