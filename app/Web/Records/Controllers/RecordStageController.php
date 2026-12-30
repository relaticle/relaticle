<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\UpdateRecord;
use App\Domain\Records\Data\RecordInput;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\BoardColumnFieldsQuery;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class RecordStageController
{
    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordsQuery $query, BoardColumnFieldsQuery $columnFields, UpdateRecord $update): JsonResponse
    {
        $entity = $records->entity();
        $code = $entity->boardFieldCode();
        $stages = $columnFields->optionIds($user, $workspace, $entity, $code) ?? abort(404);
        $request->validate(['stage' => ['required', 'string', Rule::in($stages)]]);

        $update->execute($user, $query->find($workspace, $entity, $record), new RecordInput($entity, ['custom_attributes' => [$code => $request->string('stage')->toString()]]));

        return response()->json([]);
    }
}
