<?php

declare(strict_types=1);

namespace App\Actions\Company;

use App\Data\SeenValue;
use App\Models\Company;
use App\Models\User;
use App\Support\CustomAttributeMerger;
use App\Support\TenantFkValidator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class UpdateCompany
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, Company $company, array $data, ?SeenValue $seen = null): Company
    {
        abort_unless($user->can('update', $company), 403);

        TenantFkValidator::assertUserInWorkspace($user, $data, ['account_owner_id']);

        return DB::transaction(function () use ($company, $data, $seen): Company {
            $company->refreshForUpdate();
            $seen?->assertHeldBy($company);

            $company->update(CustomAttributeMerger::merge($company, Arr::only($data, ['name', 'account_owner_id', 'custom_attributes'])));

            return $company->refresh()->load('customAttributeValues.customAttribute.options');
        });
    }
}
