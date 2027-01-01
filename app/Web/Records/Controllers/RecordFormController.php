<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\CreateRecord;
use App\Domain\Records\Actions\UpdateRecord;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Presenters\RecordOptions;
use App\Web\Records\Requests\RecordFormRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class RecordFormController
{
    public function __construct(private RecordForm $form) {}

    public function create(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('entity')] string $entity, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $type = CrmEntity::from($entity);
        Gate::authorize('create', $type->model());

        return response()->json($this->form->open($records, $type, $workspace, $user, null, $user->effectiveTimezone()));
    }

    public function edit(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('entity')] string $entity, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $type = CrmEntity::from($entity);
        $opened = $this->record($workspace, $type, $record, includesDeleted: true);
        Gate::authorize('view', $opened);

        return response()->json($this->form->open($records, $type, $workspace, $user, $opened, $user->effectiveTimezone()));
    }

    public function store(RecordFormRequest $request, #[CurrentUser] User $user, CreateRecord $create, RecordOptions $options): JsonResponse
    {
        $created = $create->execute($user, $request->toInput());

        return response()->json($options->found($request->entity(), [(string) $created->getKey()])[0], 201);
    }

    public function update(RecordFormRequest $request, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateRecord $update): JsonResponse
    {
        $input = $request->toInput();

        return response()->json(['id' => $update->execute($user, $this->record($workspace, $input->entity, $record), $input)->getKey()]);
    }

    private function record(Workspace $workspace, CrmEntity $type, string $id, bool $includesDeleted = false): Model
    {
        return $type->model()::query()
            ->when($includesDeleted, static fn (Builder $query): Builder => $query->withoutGlobalScope(SoftDeletingScope::class))
            ->whereBelongsTo($workspace)
            ->with('customAttributeValues.customAttribute.options')
            ->findOrFail($id);
    }
}
