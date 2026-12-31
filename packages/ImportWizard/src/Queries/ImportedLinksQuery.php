<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Queries;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Store\ImportStore;
use stdClass;

/**
 * The records the rows of a file link to, counted once each: existing ones by their ID, new ones by their name.
 */
final readonly class ImportedLinksQuery
{
    private const int PER_PAGE = 25;

    private const string SAME_RECORD = "CASE
        WHEN json_extract(je.value, '$.action') = 'update' THEN json_extract(je.value, '$.id')
        ELSE json_extract(je.value, '$.name')
    END";

    /**
     * @param  Collection<int, ColumnData>  $columns
     * @return list<array{key: string, label: string, icon: string, count: int}>
     */
    public function tabs(ImportStore $store, Collection $columns): array
    {
        return array_values($columns
            ->filter(static fn (ColumnData $column): bool => $column->isEntityLinkMapping())
            ->unique(static fn (ColumnData $column): string => (string) $column->entityLink)
            ->map(fn (ColumnData $column): array => [
                'key' => (string) $column->entityLink,
                'label' => $column->getLabel(),
                'icon' => $column->getIcon(),
                'count' => $this->count($store, (string) $column->entityLink),
            ])
            ->all());
    }

    /** @return LengthAwarePaginator<int, array{action: string, name: string, id: string|null, count: int}> */
    public function paginate(ImportStore $store, string $link, int $page): LengthAwarePaginator
    {
        $sameRecord = self::SAME_RECORD;

        $rows = $store->connection()->select("
            SELECT
                json_extract(je.value, '$.action') as action,
                COALESCE(json_extract(je.value, '$.name'), 'Record #' || json_extract(je.value, '$.id')) as name,
                json_extract(je.value, '$.id') as id,
                COUNT(*) as count
            FROM import_rows, json_each(import_rows.relationships) AS je
            WHERE json_extract(je.value, '$.relationship') = ?
            GROUP BY action, {$sameRecord}
            ORDER BY count DESC
            LIMIT ? OFFSET ?
        ", [$link, self::PER_PAGE, ($page - 1) * self::PER_PAGE]);

        return new LengthAwarePaginator(
            array_values(array_map(static fn (stdClass $row): array => [
                'action' => $row->action === 'update' ? 'link' : 'create',
                'name' => (string) $row->name,
                'id' => $row->id === null ? null : (string) $row->id,
                'count' => (int) $row->count,
            ], $rows)),
            $this->count($store, $link),
            self::PER_PAGE,
            $page,
        );
    }

    /** @return array{link: int, create: int} */
    public function stats(ImportStore $store, string $link): array
    {
        $sameRecord = self::SAME_RECORD;

        $counts = collect($store->connection()->select("
            SELECT action, COUNT(*) as count FROM (
                SELECT json_extract(je.value, '$.action') as action
                FROM import_rows, json_each(import_rows.relationships) AS je
                WHERE json_extract(je.value, '$.relationship') = ?
                GROUP BY action, {$sameRecord}
            )
            GROUP BY action
        ", [$link]))->pluck('count', 'action');

        return ['link' => (int) $counts->get('update', 0), 'create' => (int) $counts->get('create', 0)];
    }

    private function count(ImportStore $store, string $link): int
    {
        $sameRecord = self::SAME_RECORD;

        return (int) $store->connection()->selectOne("
            SELECT COUNT(*) as total FROM (
                SELECT 1
                FROM import_rows, json_each(import_rows.relationships) AS je
                WHERE json_extract(je.value, '$.relationship') = ?
                GROUP BY json_extract(je.value, '$.action'), {$sameRecord}
            ) sub
        ", [$link])->total;
    }
}
