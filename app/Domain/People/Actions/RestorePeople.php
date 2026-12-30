<?php

declare(strict_types=1);

namespace App\Domain\People\Actions;

use App\Models\People;
use App\Models\User;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomAttributeValueTaken;

final readonly class RestorePeople
{
    /**
     * @throws UniqueCustomAttributeValueTaken when another record took a value this one held
     */
    public function execute(User $user, People $person): void
    {
        abort_unless($user->can('restore', $person), 403);

        $person->restore();
    }
}
