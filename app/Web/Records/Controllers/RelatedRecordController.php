<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\ChangeRelatedRecords;
use App\Domain\Records\Enums\RelatedRecordChange;
use App\Domain\Records\Queries\RecordsQuery;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RelatedTables;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RelatedRecordController
{
    public function __construct(private RecordsQuery $query) {}

    public function index(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('entity')] CrmEntity $entity, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RelatedTables $related): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:1000'], 'sort' => ['nullable', 'string'], 'ids' => ['boolean']]);

        $owner = $this->query->find($workspace, $records->entity(), $record);
        $search = $request->string('search')->toString();

        return response()->json($request->boolean('ids')
            ? $related->ids($user, $workspace, $owner, $entity, $search)
            : $related->rows($user, $workspace, $owner, $entity, $search, $request->input('sort'), $request->integer('perPage'), max(1, $request->integer('page', 1))));
    }

    public function update(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('entity')] CrmEntity $entity, #[RouteParameter('change')] RelatedRecordChange $change, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ChangeRelatedRecords $changeRelated): JsonResponse
    {
        abort_unless($change === RelatedRecordChange::Delete || $records->linksExisting(), 404);
        $request->validate(['ids' => ['required', 'array', 'max:'.RecordTable::MAX_SELECTED], 'ids.*' => ['string']]);

        $changeRelated->execute($user, $workspace, $this->query->find($workspace, $records->entity(), $record), $entity, $change, array_values($request->array('ids')));

        return response()->json([
            'status' => 'success',
            'title' => __(match ($change) {
                RelatedRecordChange::Attach => 'filament-actions::attach.single.notifications.attached.title',
                RelatedRecordChange::Detach => 'filament-actions::detach.single.notifications.detached.title',
                RelatedRecordChange::Delete => 'filament-actions::delete.single.notifications.deleted.title',
            }),
        ]);
    }
}
