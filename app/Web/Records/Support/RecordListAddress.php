<?php

declare(strict_types=1);

namespace App\Web\Records\Support;

use App\Data\TableStateData;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;

/**
 * The address of a list as the member has it open, filters, sort and page included.
 */
final readonly class RecordListAddress
{
    public function __construct(private OpenRecordTable $open, private CanonicalRecordUrl $urls) {}

    public function of(User $user, Workspace $workspace, CrmEntity $entity, int $page = 1): string
    {
        return $this->urls->listPageUrl($entity, $workspace, $this->query($this->open->execute($user, $workspace, $entity)->state, $page));
    }

    /**
     * @return array<string, mixed>
     */
    private function query(TableStateData $state, int $page): array
    {
        $sorts = explode(',', (string) $state->sort, 2);

        return array_filter([
            'filters' => array_filter([
                'conditions' => $state->filters['conditions']['rules'] === [] ? null : $state->filters['conditions'],
                'trashed' => $state->filters['trashed']['value'] === null ? null : $state->filters['trashed'],
            ]),
            'sort' => $sorts[0],
            'then_sort' => $sorts[1] ?? null,
            'grouping' => $state->grouping,
            'page' => $page > 1 ? $page : null,
        ]);
    }
}
