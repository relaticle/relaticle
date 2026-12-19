<?php

declare(strict_types=1);

namespace Relaticle\OnboardSeed\ModelSeeders;

use App\Enums\CustomAttributes\PeopleField as PeopleCustomAttribute;
use App\Models\Company;
use App\Models\People;
use App\Models\Workspace;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Relaticle\OnboardSeed\Support\BaseModelSeeder;
use Relaticle\OnboardSeed\Support\FixtureRegistry;

final class PeopleSeeder extends BaseModelSeeder
{
    protected string $modelClass = People::class;

    protected string $entityType = 'people';

    protected array $fieldCodes = [
        PeopleCustomAttribute::EMAILS->value,
        PeopleCustomAttribute::PHONE_NUMBER->value,
        PeopleCustomAttribute::JOB_TITLE->value,
        PeopleCustomAttribute::LINKEDIN->value,
    ];

    protected function createEntitiesFromFixtures(Workspace $workspace, Authenticatable $user): void
    {
        $fixtures = $this->loadEntityFixtures();

        foreach ($fixtures as $key => $data) {
            $companyKey = $data['company'] ?? null;

            if (! $companyKey) {
                Log::warning("Missing company reference for person: {$key}");

                continue;
            }

            $company = FixtureRegistry::get('companies', $companyKey);

            if (! $company instanceof Company) {
                Log::warning("Company not found for person: {$key}, company key: {$companyKey}");

                continue;
            }

            $this->createPersonFromFixture($company, $workspace, $user, $key, $data);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function createPersonFromFixture(Company $company, Workspace $workspace, Authenticatable $user, string $key, array $data): People
    {
        $attributes = [
            'name' => $data['name'],
            'company_id' => $company->id,
        ];

        $customAttributes = $data['custom_attributes'] ?? [];

        /** @var People */
        return $this->registerEntityFromFixture($key, $attributes, $customAttributes, $workspace, $user);
    }
}
