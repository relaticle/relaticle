<?php

declare(strict_types=1);

namespace App\Queries\Companies;

use App\Models\User;
use App\Queries\Concerns\ListsEntity;
use App\Queries\Contracts\EntityQuery;
use App\Queries\Sorts\VisibleLastEmailSort;
use Spatie\QueryBuilder\AllowedSort;

final readonly class CompaniesQuery implements EntityQuery
{
    use ListsEntity;

    public static function fields(): array
    {
        return ['id', 'name', 'creator_id', 'account_owner_id', 'created_at', 'updated_at'];
    }

    /** @return list<string> */
    protected static function customSortNames(): array
    {
        return ['last_email_at'];
    }

    /** @return list<AllowedSort> */
    protected static function customSorts(User $user): array
    {
        return [AllowedSort::custom('last_email_at', new VisibleLastEmailSort($user))];
    }

    public static function includes(): array
    {
        return [
            'creator',
            'accountOwner',
            'people',
            'opportunities',
            'peopleCount',
            'opportunitiesCount',
            'tasksCount',
            'notesCount',
        ];
    }
}
