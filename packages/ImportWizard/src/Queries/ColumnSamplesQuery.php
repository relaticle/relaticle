<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Queries;

use Relaticle\ImportWizard\Store\ImportRow;
use Relaticle\ImportWizard\Store\ImportStore;

/**
 * The first values of every column, as the mapping shows them.
 */
final readonly class ColumnSamplesQuery
{
    private const int ROWS = 50;

    /**
     * @param  list<string>  $headers
     * @return array<array-key, list<string>>
     */
    public function get(ImportStore $store, array $headers): array
    {
        $rows = $store->query()->limit(self::ROWS)->get();
        $samples = [];

        foreach ($headers as $header) {
            $samples[$header] = array_values($rows->map(static fn (ImportRow $row): string => (string) ($row->raw_data[$header] ?? ''))->all());
        }

        return $samples;
    }
}
