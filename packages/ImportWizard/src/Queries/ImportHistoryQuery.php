<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Queries;

use App\Models\Workspace;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Relaticle\ImportWizard\Data\HistorySelection;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;

/**
 * The imports of a workspace that run or ran.
 */
final readonly class ImportHistoryQuery
{
    /** @return LengthAwarePaginator<int, Import> */
    public function paginate(Workspace $workspace, HistorySelection $selection): LengthAwarePaginator
    {
        return Import::query()
            ->forWorkspace($workspace->getKey())
            ->whereIn('status', ImportStatus::started())
            ->when($selection->search !== '', static fn (Builder $query) => $query->whereLike('file_name', '%'.LikePattern::escape($selection->search).'%'))
            ->when($selection->type instanceof ImportEntityType, static fn (Builder $query) => $query->where('entity_type', $selection->type))
            ->when($selection->status instanceof ImportStatus, static fn (Builder $query) => $query->where('status', $selection->status))
            ->with('user')
            ->withExists('failedRows')
            ->orderBy('created_at', $selection->direction->value)
            ->orderBy('id', $selection->direction->value)
            ->paginate($selection->perPage, page: $selection->page);
    }
}
