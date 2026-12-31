<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Queries\RecordsQuery;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\ViewModels\RecordPreviewViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class RecordPreviewController
{
    public function show(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordsQuery $query, OpenRecordTable $open, RecordTable $table, RecordTableQuery $rows, RecordPageProps $page, RecordPageDetails $details): JsonResponse
    {
        $request->validate(['position' => ['nullable', 'integer', 'min:0']]);
        $entity = $records->entity();
        $found = $query->findWithValues($workspace, $entity, $record);
        Gate::authorize('view', $found);

        $place = null;

        if ($request->filled('position')) {
            $shown = $table->rows($entity, $user, $workspace, $open->execute($user, $workspace, $entity, $request->query->all()), max(1, $request->integer('page', 1)));
            $place = $rows->place($entity, $user, $workspace, $shown, $record, $request->integer('position'));
        }

        return response()->json(new RecordPreviewViewModel($records, $found, $user, $workspace, $place, $page, $details));
    }
}
