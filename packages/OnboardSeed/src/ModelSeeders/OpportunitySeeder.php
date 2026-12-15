<?php

declare(strict_types=1);

namespace Relaticle\OnboardSeed\ModelSeeders;

use App\Enums\CustomAttributes\OpportunityField as OpportunityCustomAttribute;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Workspace;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Relaticle\OnboardSeed\Support\BaseModelSeeder;
use Relaticle\OnboardSeed\Support\FixtureRegistry;

final class OpportunitySeeder extends BaseModelSeeder
{
    protected string $modelClass = Opportunity::class;

    protected string $entityType = 'opportunities';

    protected array $fieldCodes = [
        OpportunityCustomAttribute::AMOUNT->value,
        OpportunityCustomAttribute::CLOSE_DATE->value,
        OpportunityCustomAttribute::STAGE->value,
    ];

    protected function createEntitiesFromFixtures(Workspace $workspace, Authenticatable $user): void
    {
        $fixtures = $this->loadEntityFixtures();

        foreach ($fixtures as $key => $data) {
            $companyKey = $data['company'] ?? null;

            if (! $companyKey) {
                Log::warning("Missing company reference for opportunity: {$key}");

                continue;
            }

            $company = FixtureRegistry::get('companies', $companyKey);

            if (! $company instanceof Company) {
                Log::warning("Company not found for opportunity: {$key}, company key: {$companyKey}");

                continue;
            }

            $this->createOpportunityFromFixture($workspace, $user, $company, $key, $data);
        }
    }

    /**
     * Create an opportunity from fixture data
     *
     * @param  array<string, mixed>  $data
     */
    private function createOpportunityFromFixture(
        Workspace $workspace,
        Authenticatable $user,
        Company $company,
        string $key,
        array $data
    ): Opportunity {
        $attributes = [
            'name' => $data['name'],
            'company_id' => $company->id,
        ];

        $customAttributes = $data['custom_attributes'] ?? [];

        // Define field mappings for custom processing
        $fieldMappings = [
            OpportunityCustomAttribute::CLOSE_DATE->value => fn (mixed $value): mixed => is_string($value) ? $this->evaluateTemplateExpression($value) : $value,
            OpportunityCustomAttribute::STAGE->value => 'option',
        ];

        // Process custom attributes using utility method
        $processedFields = $this->processCustomAttributeValues($customAttributes, $fieldMappings);

        /** @var Opportunity */
        return $this->registerEntityFromFixture($key, $attributes, $processedFields, $workspace, $user);
    }
}
