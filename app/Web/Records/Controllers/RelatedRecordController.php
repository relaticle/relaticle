<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Note\AttachNoteRelationships;
use App\Actions\Note\DeleteNote;
use App\Actions\Note\DetachNoteRelationships;
use App\Actions\People\DeletePeople;
use App\Actions\Task\AttachTaskRelationships;
use App\Actions\Task\DeleteTask;
use App\Actions\Task\DetachTaskRelationships;
use App\Domain\Records\Queries\RelatedRecordsQuery;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RelatedTables;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class RelatedRecordController
{
    public const array CHANGES = ['attach', 'detach', 'delete'];

    public function __construct(
        private RecordTable $table,
        private RelatedTables $related,
        private RelatedRecordsQuery $records,
    ) {}

    public function index(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('entity')] string $entity, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:1000'], 'sort' => ['nullable', 'string'], 'ids' => ['boolean']]);

        $asked = [$records, $user, $this->table->workspace(), $this->table->record($records, $record), CrmEntity::from($entity), $request->string('search')->toString()];

        return response()->json($request->boolean('ids') ? $this->related->ids(...$asked) : $this->related->rows(
            ...$asked,
            sort: $request->input('sort'),
            perPage: $request->integer('perPage'),
            page: max(1, $request->integer('page', 1)),
        ));
    }

    public function update(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('entity')] string $entity, #[RouteParameter('change')] string $change, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:'.RecordTable::MAX_SELECTED], 'ids.*' => ['string']]);

        $type = CrmEntity::from($entity);
        $owner = $this->table->record($records, $record);
        $ids = array_values($request->array('ids'));

        if ($change === 'attach') {
            Gate::authorize('update', $owner);
            $found = $type->model()::query()->whereBelongsTo($this->table->workspace())->findOrFail($ids);
        } else {
            $found = $this->records->find($records, $user, $owner, $type, $ids);
        }

        DB::transaction(function () use ($records, $user, $owner, $change, $found): void {
            foreach ($found as $linked) {
                match ($change) {
                    'attach' => $this->attach($records, $user, $owner, $linked),
                    'detach' => $this->detach($records, $user, $owner, $linked),
                    default => $this->delete($user, $linked),
                };
            }
        });

        return response()->json([
            'status' => 'success',
            'title' => __(match ($change) {
                'attach' => 'filament-actions::attach.single.notifications.attached.title',
                'detach' => 'filament-actions::detach.single.notifications.detached.title',
                default => 'filament-actions::delete.single.notifications.deleted.title',
            }),
        ]);
    }

    private function attach(RecordPage $records, User $user, Company $owner, mixed $linked): void
    {
        match (true) {
            $linked instanceof Task => resolve(AttachTaskRelationships::class)->execute($user, $linked, ["{$records->entity()->value}_ids" => [$owner->getKey()]]),
            $linked instanceof Note => resolve(AttachNoteRelationships::class)->execute($user, $linked, ["{$records->entity()->value}_ids" => [$owner->getKey()]]),
            default => abort(404),
        };
    }

    private function detach(RecordPage $records, User $user, Company $owner, mixed $linked): void
    {
        match (true) {
            $linked instanceof Task => resolve(DetachTaskRelationships::class)->execute($user, $linked, ["{$records->entity()->value}_ids" => [$owner->getKey()]]),
            $linked instanceof Note => resolve(DetachNoteRelationships::class)->execute($user, $linked, ["{$records->entity()->value}_ids" => [$owner->getKey()]]),
            default => abort(404),
        };
    }

    private function delete(User $user, mixed $linked): void
    {
        match (true) {
            $linked instanceof People => resolve(DeletePeople::class)->execute($user, $linked),
            $linked instanceof Task => resolve(DeleteTask::class)->execute($user, $linked),
            $linked instanceof Note => resolve(DeleteNote::class)->execute($user, $linked),
            default => abort(404),
        };
    }
}
