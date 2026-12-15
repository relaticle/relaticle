<?php

declare(strict_types=1);

namespace Relaticle\OnboardSeed\ModelSeeders;

use App\Enums\CustomAttributes\CompanyField as CompanyCustomAttribute;
use App\Models\Company;
use App\Models\Workspace;
use Illuminate\Contracts\Auth\Authenticatable;
use Relaticle\OnboardSeed\Support\BaseModelSeeder;

final class CompanySeeder extends BaseModelSeeder
{
    protected string $modelClass = Company::class;

    protected string $entityType = 'companies';

    protected array $fieldCodes = [
        CompanyCustomAttribute::DOMAINS->value,
        CompanyCustomAttribute::ICP->value,
        CompanyCustomAttribute::LINKEDIN->value,
    ];

    protected function createEntitiesFromFixtures(Workspace $workspace, Authenticatable $user): void
    {
        $fixtures = $this->loadEntityFixtures();

        foreach ($fixtures as $key => $data) {
            $this->createCompanyFromFixture($workspace, $user, $key, $data);
        }
    }

    /**
     * Create a company from fixture data
     *
     * @param  array<string, mixed>  $data
     */
    private function createCompanyFromFixture(Workspace $workspace, Authenticatable $user, string $key, array $data): Company
    {
        $attributes = [
            'name' => $data['name'],
            'account_owner_id' => $user->getAuthIdentifier(),
        ];

        $customAttributes = $data['custom_attributes'] ?? [];

        /** @var Company */
        return $this->registerEntityFromFixture($key, $attributes, $customAttributes, $workspace, $user);
    }
}
