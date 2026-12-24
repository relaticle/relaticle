<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Session\Session;

final readonly class RecentRecords
{
    private const int LIMIT = 8;

    public function __construct(private Session $session) {}

    public function remember(string $workspaceId, string $type, string $id): void
    {
        $reference = ['type' => $type, 'id' => $id];

        $others = array_filter($this->references($workspaceId), static fn (array $other): bool => $other !== $reference);

        $this->session->put($this->key($workspaceId), array_slice([$reference, ...$others], 0, self::LIMIT));
    }

    /**
     * @return list<array{type: string, id: string}>
     */
    public function references(string $workspaceId): array
    {
        return array_values($this->session->get($this->key($workspaceId), []));
    }

    private function key(string $workspaceId): string
    {
        return "recent-records.{$workspaceId}";
    }
}
