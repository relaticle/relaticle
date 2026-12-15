<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

/**
 * What a turn looked at: each tool that ran and answered, without proposals, which keep their own receipts.
 */
final readonly class ToolTrace
{
    /**
     * @param  list<array<string, mixed>>  $toolResults
     * @return list<array{name: string, count: ?int}>
     */
    public static function of(array $toolResults): array
    {
        $trace = [];

        foreach ($toolResults as $toolResult) {
            $name = (string) ($toolResult['name'] ?? '');
            $inner = json_decode((string) ($toolResult['result'] ?? ''), true);

            if ($name === '' || ($toolResult['failed'] ?? false) === true || ($toolResult['denied'] ?? false) === true) {
                continue;
            }

            if (is_array($inner) && (isset($inner['error']) || ($inner['type'] ?? null) === PendingActionEnvelope::TYPE)) {
                continue;
            }

            $count = is_array($inner) && is_int($inner['total'] ?? null) ? $inner['total'] : null;

            // A tool run twice has no single count to show.
            $trace[$name] = ['name' => $name, 'count' => array_key_exists($name, $trace) ? null : $count];
        }

        return array_values($trace);
    }
}
