<?php

declare(strict_types=1);

namespace App\Domain\Companies\Actions;

use App\Models\Company;
use App\Models\User;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomAttributeValueTaken;

final readonly class RestoreCompany
{
    /**
     * @throws UniqueCustomAttributeValueTaken when another record took a value this one held
     */
    public function execute(User $user, Company $company): void
    {
        abort_unless($user->can('restore', $company), 403);

        $company->restore();
    }
}
