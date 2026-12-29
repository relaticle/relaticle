<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Support;

use App\Models\CustomAttribute;
use App\Models\People;
use App\Support\EmailAddress;
use Illuminate\Contracts\Database\Query\Builder;
use Relaticle\CustomAttributes\Models\CustomAttribute as BaseCustomAttribute;

final readonly class PersonEmailMatcher
{
    public function firstMatching(string $emailAddress, string $workspaceId): ?People
    {
        $canonical = EmailAddress::canonicalize($emailAddress);
        $emailField = $this->emailField($workspaceId);

        if (! $emailField instanceof BaseCustomAttribute || $canonical === '') {
            return null;
        }

        return People::query()
            ->where('workspace_id', $workspaceId)
            ->whereHas('customAttributeValues', fn (Builder $valueQuery): Builder => $valueQuery
                ->withoutGlobalScopes()
                ->where('custom_attribute_id', $emailField->getKey())
                ->where('tenant_id', $workspaceId)
                ->whereRaw(
                    'exists (select 1 from json_array_elements_text(custom_attribute_values.json_value) as t(address) where lower(t.address) = ?)',
                    [$canonical],
                ))
            ->first();
    }

    public function emailField(string $workspaceId): ?BaseCustomAttribute
    {
        return once(fn (): ?BaseCustomAttribute => CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('code', 'emails')
            ->where('entity_type', 'people')
            ->where('tenant_id', $workspaceId)
            ->first());
    }
}
