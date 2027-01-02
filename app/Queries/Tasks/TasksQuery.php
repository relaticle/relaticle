<?php

declare(strict_types=1);

namespace App\Queries\Tasks;

use App\Queries\Concerns\ListsEntity;
use App\Queries\Contracts\EntityQuery;

final readonly class TasksQuery implements EntityQuery
{
    use ListsEntity;

    /** @return list<string> */
    protected static function scopes(): array
    {
        return ['listed'];
    }

    public static function fields(): array
    {
        return ['id', 'title', 'creator_id', 'created_at', 'updated_at'];
    }

    public static function includes(): array
    {
        return [
            'creator',
            'assignees',
            'companies',
            'people',
            'opportunities',
            'assigneesCount',
            'companiesCount',
            'peopleCount',
            'opportunitiesCount',
        ];
    }
}
