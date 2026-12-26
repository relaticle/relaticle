<?php

declare(strict_types=1);

namespace App\Actions\Company;

use App\Enums\CustomAttributes\CompanyField;
use App\Models\Company;
use App\Models\User;
use App\Support\Database\AdvisoryLock;
use App\Support\TenantFkValidator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class CreateCompany
{
    public function __construct(private AdvisoryLock $advisoryLock) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, array $data): Company
    {
        abort_unless($user->can('create', Company::class), 403);

        TenantFkValidator::assertUserInWorkspace($user, $data, ['account_owner_id']);

        $attributes = Arr::only($data, ['name', 'account_owner_id', 'custom_attributes']);

        $create = function () use ($attributes): Company {
            $company = Company::query()->create($attributes);

            $this->assertUniqueValuesFree($company);

            return $company;
        };

        $company = Arr::has($attributes, 'custom_attributes.'.CompanyField::DOMAINS->value)
            ? $this->advisoryLock->transactional("create-company-domains:{$user->currentWorkspace->getKey()}", $create)
            : DB::transaction($create);

        return $company->load('customAttributeValues.customAttribute.options');
    }

    private function assertUniqueValuesFree(Company $company): void
    {
        $taken = $company->takenUniqueCustomAttributeValues()->first();

        if ($taken === null) {
            return;
        }

        throw ValidationException::withMessages([
            "custom_attributes.{$taken['customAttribute']->code}" => __('custom-attributes::custom-attributes.validation.unique_value', ['value' => $taken['value']]),
        ]);
    }
}
