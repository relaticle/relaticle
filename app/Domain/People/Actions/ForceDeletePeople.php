<?php

declare(strict_types=1);

namespace App\Domain\People\Actions;

use App\Models\People;
use App\Models\User;

final readonly class ForceDeletePeople
{
    public function execute(User $user, People $person): void
    {
        abort_unless($user->can('forceDelete', $person), 403);

        $person->forceDelete();
    }
}
