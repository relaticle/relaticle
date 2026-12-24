<?php

declare(strict_types=1);

namespace App\Actions\Company;

use App\Exceptions\StaleRecordException;
use App\Models\Company;
use App\Models\User;
use App\Support\CustomAttributeMerger;
use App\Support\TenantFkValidator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class UpdateCompany
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, Company $company, array $data, ?CarbonImmutable $expectedUpdatedAt = null): Company
    {
        abort_unless($user->can('update', $company), 403);

        TenantFkValidator::assertUserInWorkspace($user, $data, ['account_owner_id']);

        throw_if($expectedUpdatedAt instanceof CarbonImmutable && ! $company->updated_at->equalTo($expectedUpdatedAt), StaleRecordException::class);

        $attributes = Arr::only($data, ['name', 'account_owner_id', 'custom_attributes']);

        $attributes = CustomAttributeMerger::merge($company, $attributes);

        return DB::transaction(function () use ($company, $attributes): Company {
            $company->update($attributes);

            return $company->refresh()->load('customAttributeValues.customAttribute.options');
        });
    }
}
