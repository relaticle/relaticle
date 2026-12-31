<?php

declare(strict_types=1);

namespace App\Web\Records\ViewModels;

use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Data\RecordViews;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Web\Frame\Support\SlowProp;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCollectionProps;
use App\Web\Records\Presenters\RecordTableProps;
use App\Web\Records\Presenters\RecordViewEntries;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class RecordListViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        private RecordPage $records,
        private User $user,
        private Workspace $workspace,
        private OpenedTable $opened,
        private int $page,
        private RecordTableProps $table,
        private RecordCollectionProps $collection,
        private RecordViewEntries $views,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $entity = $this->records->entity();
        $active = (string) ($this->opened->activeView?->getKey() ?? RecordViews::LIST);

        return [
            ...$this->collection->of($this->records, $this->user, $this->workspace),
            'table' => fn (): array => $this->table->table($entity, $this->user, $this->workspace, $this->opened),
            'fields' => fn (): array => $this->table->fields($entity, $this->user, $this->workspace, $this->opened),
            'groups' => fn (): array => $this->table->groups($entity, $this->workspace),
            'views' => fn (): array => $this->views->of($entity, $this->workspace, $this->opened->views, $active, $this->user->effectiveTimezone()),
            'rows' => SlowProp::of($context, fn (): array => $this->table->rows($entity, $this->user, $this->workspace, $this->opened, $this->page)),
            'bulk' => fn (): array => $this->table->bulkActions($this->records, $this->user, $this->workspace),
            'strings' => $this->strings(...),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        return [
            ...$this->collection->strings($this->records),
            'autofill' => Words::of('enrichment::enrichment.autofill'),
            'confidence' => Words::of('custom-attributes::custom-attributes.confidence'),
            'history' => Words::of('custom-attributes::custom-attributes.history'),
            'value_menu' => Words::of('custom-attributes::custom-attributes.value_menu'),
        ];
    }
}
