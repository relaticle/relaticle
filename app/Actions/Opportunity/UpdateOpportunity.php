<?php

declare(strict_types=1);

namespace App\Actions\Opportunity;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CustomAttributeMerger;
use App\Support\TenantFkValidator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class UpdateOpportunity
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, Opportunity $opportunity, array $data): Opportunity
    {
        abort_unless($user->can('update', $opportunity), 403);

        // A deleted company or contact stays on the opportunity, so only a new one is checked.
        TenantFkValidator::assertOwned($user, $data, array_filter([
            'company_id' => Company::class,
            'contact_id' => People::class,
        ], static fn (string $column): bool => ($data[$column] ?? null) !== $opportunity->getAttribute($column), ARRAY_FILTER_USE_KEY));

        $attributes = Arr::only($data, ['name', 'company_id', 'contact_id', 'custom_attributes']);

        $attributes = CustomAttributeMerger::merge($opportunity, $attributes);

        return DB::transaction(function () use ($opportunity, $attributes): Opportunity {
            $opportunity->update($attributes);

            return $opportunity->refresh()->load('customAttributeValues.customAttribute.options');
        });
    }
}
