<?php

declare(strict_types=1);

/**
 * @return array<string, array<string, string>>
 */
function parseHelpRoleMatrix(string $markdown): array
{
    if (! preg_match('/\| \| Owner \| Admin \| Member \| Viewer \|\n\|[-|]+\|\n((?:\|.*\|\n?)+)/', $markdown, $tableMatch)) {
        return [];
    }

    $rows = [];

    foreach (explode("\n", trim($tableMatch[1])) as $line) {
        if (! preg_match('/^\|\s*(.+?)\s*\|\s*(Yes|No)\s*\|\s*(Yes|No)\s*\|\s*(Yes|No)\s*\|\s*(Yes|No)\s*\|$/', $line, $row)) {
            continue;
        }

        $rows[$row[1]] = [
            'owner' => $row[2],
            'admin' => $row[3],
            'member' => $row[4],
            'viewer' => $row[5],
        ];
    }

    return $rows;
}
