<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Relaticle\Cloud\Docs\Models\DocFeedback;
use Relaticle\Cloud\Docs\Models\DocSearchGap;

final readonly class DocsSignalsQuery
{
    public const int TOP_GAPS = 50;

    private const int COMMENTS_PER_PAGE = 3;

    /** @return list<array{path: string, no: int, yes: int, comments: list<string>}> */
    public function helpfulness(CarbonImmutable $since): array
    {
        $rows = DocFeedback::query()->toBase()
            ->select('path')
            ->selectRaw('count(*) filter (where not helpful) as no_votes')
            ->selectRaw('count(*) filter (where helpful) as yes_votes')
            ->selectRaw('to_json((array_agg(comment order by created_at desc, id desc) filter (where not helpful and comment is not null))[1:'.self::COMMENTS_PER_PAGE.']) as comments')
            ->where('created_at', '>=', $since)
            ->groupBy('path')
            ->orderByDesc('no_votes')
            ->orderBy('path')
            ->get();

        return array_values($rows->map(fn (object $row): array => [
            'path' => (string) $row->path,
            'no' => (int) $row->no_votes,
            'yes' => (int) $row->yes_votes,
            'comments' => $this->comments($row->comments),
        ])->all());
    }

    /** @return list<array{path: string, html: int, markdown: int, total: int}> */
    public function agentHits(CarbonImmutable $since): array
    {
        $rows = DB::table('doc_agent_hits')
            ->select('path')
            ->selectRaw("coalesce(sum(hits) filter (where format = 'html'), 0) as html")
            ->selectRaw("coalesce(sum(hits) filter (where format = 'markdown'), 0) as markdown")
            ->selectRaw('sum(hits) as total')
            ->where('day', '>=', $since->toDateString())
            ->groupBy('path')
            ->orderByDesc('total')
            ->orderBy('path')
            ->get();

        return array_values($rows->map(fn (object $row): array => [
            'path' => (string) $row->path,
            'html' => (int) $row->html,
            'markdown' => (int) $row->markdown,
            'total' => (int) $row->total,
        ])->all());
    }

    /** @return list<array{query: string, sources: array<string, int>, total: int}> */
    public function gaps(CarbonImmutable $since): array
    {
        $query = DocSearchGap::query()->toBase()->select('query');

        foreach (DocSearchGap::SOURCES as $source) {
            $query->selectRaw('count(*) filter (where source = ?) as "'.$source.'"', [$source]);
        }

        $rows = $query->selectRaw('count(*) as total')
            ->where('created_at', '>=', $since)
            ->groupBy('query')
            ->orderByDesc('total')
            ->orderBy('query')
            ->limit(self::TOP_GAPS)
            ->get();

        return array_values($rows->map(fn (object $row): array => [
            'query' => (string) $row->query,
            'sources' => array_map(fn (string $source): int => (int) $row->{$source}, array_combine(DocSearchGap::SOURCES, DocSearchGap::SOURCES)),
            'total' => (int) $row->total,
        ])->all());
    }

    /** @return array{searches: int, queries: int} */
    public function gapTotals(CarbonImmutable $since): array
    {
        $totals = DocSearchGap::query()->toBase()
            ->selectRaw('count(*) as searches, count(distinct query) as queries')
            ->where('created_at', '>=', $since)
            ->first();

        return ['searches' => (int) ($totals->searches ?? 0), 'queries' => (int) ($totals->queries ?? 0)];
    }

    /** @return list<string> */
    private function comments(?string $json): array
    {
        $comments = $json === null ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return is_array($comments) ? array_values(array_filter($comments, is_string(...))) : [];
    }
}
