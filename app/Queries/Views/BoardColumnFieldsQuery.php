<?php

declare(strict_types=1);

namespace App\Queries\Views;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Support\Collection;

final readonly class BoardColumnFieldsQuery
{
    public function __construct(private WorkspaceCustomAttributes $customAttributes) {}

    /**
     * @return Collection<string, CustomAttribute>
     */
    public function get(User $user, Workspace $workspace, CrmEntity $entity): Collection
    {
        $default = $entity->boardFieldCode();

        if ($default === null || ! $user->belongsToWorkspaceId($workspace->getKey())) {
            return new Collection;
        }

        return $this->customAttributes->forEntity($workspace, $entity->value)
            ->filter(static fn (CustomAttribute $field): bool => $field->active
                && ! $field->settings->encrypted
                && CustomAttributeType::tryFrom($field->type)?->makesBoardColumns() === true
                && $field->options->isNotEmpty())
            ->sortBy(static fn (CustomAttribute $field): int => $field->code === $default ? 0 : 1)
            ->keyBy('code');
    }

    /**
     * @return list<string>|null
     */
    public function optionIds(User $user, Workspace $workspace, CrmEntity $entity, ?string $code): ?array
    {
        $field = $code === null ? null : $this->get($user, $workspace, $entity)->get($code);

        return $field instanceof CustomAttribute
            ? array_values($field->options->map(static fn (CustomAttributeOption $option): string => (string) $option->getKey())->all())
            : null;
    }
}
