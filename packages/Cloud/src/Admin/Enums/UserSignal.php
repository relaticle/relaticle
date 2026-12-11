<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Enums;

use App\Models\User;
use Relaticle\Cloud\Admin\Metrics\GoodUsersQuery;

enum UserSignal: string
{
    case ManyRecords = 'many_records';
    case ApiOrMcp = 'api_or_mcp';
    case CameBack = 'came_back';
    case Pays = 'pays';

    /**
     * @return list<self>
     */
    public static function of(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $signal): bool => $signal->holdsFor($user)));
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::ManyRecords => GoodUsersQuery::MANY_RECORDS.'+ records',
            self::ApiOrMcp => 'API or MCP',
            self::CameBack => 'Came back',
            self::Pays => 'Pays',
        };
    }

    private function holdsFor(User $user): bool
    {
        return match ($this) {
            self::ManyRecords => (int) $user->getAttribute('own_records') >= GoodUsersQuery::MANY_RECORDS,
            self::ApiOrMcp => (bool) $user->getAttribute('used_api'),
            self::CameBack => (bool) $user->getAttribute('came_back'),
            self::Pays => (bool) $user->getAttribute('pays'),
        };
    }
}
