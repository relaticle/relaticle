<?php

declare(strict_types=1);

namespace App\Data;

use App\Queries\ViewerZone;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final readonly class ListQuery
{
    public const int MAX_PAGE = 1_000_000;

    public const int DEFAULT_PER_PAGE = 15;

    public const int REST_MAX_PER_PAGE = 100;

    public const int REST_MAX_BODY_KILOBYTES = 256;

    /**
     * @param  array<int|string, mixed>|string|null  $include
     * @param  array<int|string, mixed>|string|null  $fields
     */
    public function __construct(
        public mixed $filter = null,
        public ?string $sort = null,
        public array|string|null $include = null,
        public array|string|null $fields = null,
        public int $perPage = self::DEFAULT_PER_PAGE,
        public ?int $page = null,
        public bool $cursor = false,
        public ?ViewerZone $viewerZone = null,
    ) {}

    public function toRequest(): Request
    {
        return new Request(Arr::whereNotNull([
            'filter' => $this->filter,
            'sort' => $this->sort === null ? null : collect(explode(',', $this->sort))
                ->unique(fn (string $key): string => ltrim(trim($key), '-'))
                ->implode(','),
            'include' => $this->include,
            'fields' => $this->fields,
        ]));
    }
}
