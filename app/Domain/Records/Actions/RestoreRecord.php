<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomAttributeValueTaken;

final readonly class RestoreRecord
{
    /**
     * @throws UniqueCustomAttributeValueTaken when another record took a value this one held
     */
    public function execute(User $user, Company|People|Opportunity|Task|Note $record): void
    {
        abort_unless($user->can('restore', $record), 403);

        $record->restore();
    }
}
