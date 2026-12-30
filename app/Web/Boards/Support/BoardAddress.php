<?php

declare(strict_types=1);

namespace App\Web\Boards\Support;

use App\Domain\Boards\Data\OpenedBoard;
use App\Models\SavedView;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;

/**
 * The address of a board as the member has it open. A saved view keeps its own filters, so its id is enough.
 */
final readonly class BoardAddress
{
    public function __construct(private CanonicalRecordUrl $urls) {}

    public function of(OpenedBoard $board, Workspace $workspace): string
    {
        $state = $board->state;

        return $this->urls->boardPageUrl($board->entity, $workspace, $board->view instanceof SavedView ? ['view' => $board->view->getKey()] : array_filter([
            'filters' => $state->filters['conditions']['rules'] === [] ? null : ['conditions' => $state->filters['conditions']],
            'sort' => $state->sort,
            'groupBy' => $state->grouping,
        ]));
    }
}
