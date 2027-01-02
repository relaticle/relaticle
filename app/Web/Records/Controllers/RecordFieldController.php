<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\ChangeRecordField;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Requests\RecordFieldRequest;
use App\Web\Records\ViewModels\RecordFieldViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class RecordFieldController
{
    public function __construct(private RecordsQuery $query) {}

    public function edit(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('field')] string $field, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordForm $form): JsonResponse
    {
        $found = $this->query->findWithValues($workspace, $records->entity(), $record);
        Gate::authorize('update', $found);
        throw_if($found->trashed(), ValidationException::withMessages(['record' => __('filament/record-page.inline_edit.deleted')]));

        $editable = $form->editable($records, $workspace, $field) ?? abort(404);

        return response()->json(new RecordFieldViewModel($records, $found, $editable, $user, $workspace, $form));
    }

    public function update(RecordFieldRequest $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ChangeRecordField $change): JsonResponse
    {
        $found = $this->query->findWithValues($workspace, $records->entity(), $record);

        return response()->json(['seen' => $change->execute($user, $found, $request->value(), $request->seen())->fingerprint]);
    }
}
