<?php

declare(strict_types=1);

namespace App\Web\Records\Support;

use App\Enums\SavedViewType;
use App\Models\SavedView;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;

/**
 * The page a saved view opens on: the list or the board.
 */
final readonly class SavedViewAddress
{
    public function __construct(private CanonicalRecordUrl $urls) {}

    public function of(SavedView $view, Workspace $workspace): string
    {
        $query = ['view' => $view->getKey()];

        return $view->type === SavedViewType::Board
            ? $this->urls->boardPageUrl($view->entity, $workspace, $query)
            : $this->urls->listPageUrl($view->entity, $workspace, $query);
    }
}
