<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Metrics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final readonly class UsageLine
{
    public static function describe(Model $record): string
    {
        $records = (int) $record->getAttribute('own_records');
        $activeDays = (int) $record->getAttribute('active_days_30');
        $credits = (int) $record->getAttribute('credits_used');
        $teammates = max(0, (int) $record->getAttribute('users_count'));
        $sources = explode(',', (string) $record->getAttribute('sources'));

        $parts = [number_format($records).' '.Str::plural('record', $records).(in_array('import', $sources, true) ? ' (imported)' : '')];

        if ($records === 0) {
            $messages = (int) $record->getAttribute('chat_messages');
            $chatDays = (int) $record->getAttribute('chat_days');
            $parts[] = number_format($messages).' chat '.Str::plural('message', $messages)." on {$chatDays} ".Str::plural('day', $chatDays);
        }

        $parts[] = number_format($activeDays).' active '.Str::plural('day', $activeDays);

        if ($credits > 0) {
            $parts[] = number_format($credits).' chat '.Str::plural('credit', $credits).' used';
        }

        if ($teammates > 0) {
            $parts[] = "{$teammates} ".Str::plural('teammate', $teammates);
        }

        if (in_array('api', $sources, true)) {
            $parts[] = 'uses API';
        }

        $mcpClients = (string) $record->getAttribute('mcp_clients');

        if ($mcpClients !== '') {
            $parts[] = "MCP via {$mcpClients}";
        } elseif (in_array('mcp', $sources, true)) {
            $parts[] = 'uses MCP';
        }

        return implode(', ', $parts);
    }
}
