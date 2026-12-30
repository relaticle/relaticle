<?php

declare(strict_types=1);

namespace App\Domain\Companies\Actions;

use App\Models\Company;
use App\Models\User;

final readonly class ForceDeleteCompany
{
    public function execute(User $user, Company $company): void
    {
        abort_unless($user->can('forceDelete', $company), 403);

        $company->forceDelete();
    }
}
