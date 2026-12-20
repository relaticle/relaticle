<?php

declare(strict_types=1);

namespace App\Queries\Companies;

use App\Queries\Concerns\ListsEntity;
use App\Queries\Contracts\EntityQuery;
use App\Queries\Sorts\VisibleLastEmailSort;

final readonly class CompaniesQuery implements EntityQuery
{
    use ListsEntity;

    public static function fields(): array
    {
        return ['id', 'name', 'creator_id', 'account_owner_id', 'created_at', 'updated_at'];
    }

    /** @return array<string, class-string<VisibleLastEmailSort>> */
    protected static function customSorts(): array
    {
        return ['last_email_at' => VisibleLastEmailSort::class];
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
