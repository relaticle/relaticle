<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Support;

use Illuminate\Support\Collection;

final readonly class ClosestPages
{
    private const int MIN_SCORE = 60;

    // Two characters score 80% against a three-letter slug such as `mcp`.
    private const int MIN_SEGMENT_LENGTH = 3;

    // A segment over 2.34 times a slug's length cannot reach 60%, and slugs stay well under 80 characters.
    private const int MAX_SEGMENT_LENGTH = 200;

    public function __construct(private DocsRepository $docs) {}

    /** @return Collection<int, DocPage> */
    public function __invoke(string $path, int $limit = 3): Collection
    {
        $segment = str($path)->rtrim('/')->afterLast('/')->replaceEnd('.md', '')->lower()->value();

        if (strlen($segment) < self::MIN_SEGMENT_LENGTH || strlen($segment) > self::MAX_SEGMENT_LENGTH) {
            return collect();
        }

        return $this->docs->pages('en')
            ->map(function (DocPage $page) use ($segment): array {
                similar_text($segment, str(DocUrl::page($page))->afterLast('/')->value(), $percent);

                return ['page' => $page, 'score' => $percent];
            })
            ->filter(fn (array $match): bool => $match['score'] >= self::MIN_SCORE)
            ->sortByDesc('score')
            ->take($limit)
            ->map(fn (array $match): DocPage => $match['page'])
            ->values();
    }
}
