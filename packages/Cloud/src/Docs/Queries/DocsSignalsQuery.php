<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Relaticle\Cloud\Docs\Models\DocFeedback;
use Relaticle\Cloud\Docs\Models\DocSearchGap;

final readonly class DocsSignalsQuery
{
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

    /** @return list<array{query: string, source: string, searches: int}> */
    public function gaps(CarbonImmutable $since): array
    {
        $rows = DocSearchGap::query()->toBase()
            ->select(['query', 'source'])
            ->selectRaw('count(*) as searches')
            ->where('created_at', '>=', $since)
            ->groupBy(['query', 'source'])
            ->orderByDesc('searches')
            ->orderBy('query')
            ->orderBy('source')
            ->get();

        return array_values($rows->map(fn (object $row): array => [
            'query' => (string) $row->query,
            'source' => (string) $row->source,
            'searches' => (int) $row->searches,
        ])->all());
    }

    /** @return list<string> */
    private function comments(?string $json): array
    {
        $comments = $json === null ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return is_array($comments) ? array_values(array_filter($comments, is_string(...))) : [];
    }
}
