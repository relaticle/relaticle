<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;

final readonly class ForceDeleteRecord
{
    public function execute(User $user, Company|People|Opportunity|Task|Note $record): void
    {
        abort_unless($user->can('forceDelete', $record), 403);

        $record->forceDelete();
    }
}
