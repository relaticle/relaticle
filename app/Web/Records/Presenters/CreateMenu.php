<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;

/**
 * What the "+" of the phone makes. A record is made on its own list.
 */
final readonly class CreateMenu
{
    public function __construct(private CanonicalRecordUrl $urls) {}

    /**
     * @return list<array{label: string, icon: string, url: string}>
     */
    public function for(User $user, Workspace $workspace): array
    {
        return array_values(array_map(
            fn (CrmEntity $entity): array => [
                'label' => $entity->label(),
                'icon' => $entity->iconPath(),
                'url' => $this->urls->recordsUrl($entity, $workspace, ['action' => 'create']),
            ],
            array_filter(
                [CrmEntity::People, CrmEntity::Company, CrmEntity::Opportunity, CrmEntity::Task, CrmEntity::Note],
                static fn (CrmEntity $entity): bool => $user->can('create', $entity->model()),
            ),
        ));
    }
}
