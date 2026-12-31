<?php

declare(strict_types=1);

namespace App\Web\Boards\ViewModels;

use App\Domain\Boards\Data\BoardReach;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Data\RecordViews;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Presenters\BoardCards;
use App\Web\Boards\Presenters\BoardProps;
use App\Web\Frame\Support\SlowProp;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCollectionProps;
use App\Web\Records\Presenters\RecordTableProps;
use App\Web\Records\Presenters\RecordViewEntries;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class BoardViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        private RecordPage $records,
        private User $user,
        private Workspace $workspace,
        private OpenedBoard $board,
        private OpenedTable $table,
        private BoardReach $reach,
        private BoardProps $props,
        private BoardCards $cards,
        private RecordTableProps $tableProps,
        private RecordCollectionProps $collection,
        private RecordViewEntries $views,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $entity = $this->records->entity();
        $active = (string) ($this->board->view?->getKey() ?? RecordViews::BOARD);

        return [
            ...$this->collection->of($this->records, $this->user, $this->workspace),
            'table' => fn (): array => $this->tableProps->table($entity, $this->user, $this->workspace, $this->table),
            'fields' => fn (): array => $this->tableProps->fields($entity, $this->user, $this->workspace, $this->table),
            'groups' => [],
            'bulk' => [],
            'views' => fn (): array => $this->views->of($entity, $this->workspace, $this->table->views, $active, $this->user->effectiveTimezone()),
            'board' => fn (): array => $this->props->board($this->board, $this->user, $this->workspace),
            'cards' => SlowProp::of($context, fn (): array => $this->cards->of($this->board, $this->user, $this->workspace, $this->reach)),
            'strings' => fn (): array => [...$this->collection->strings($this->records), ...$this->props->strings()],
        ];
    }
}
