<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Note\AttachNoteRelationships;
use App\Actions\Note\DeleteNote;
use App\Actions\Note\DetachNoteRelationships;
use App\Actions\People\DeletePeople;
use App\Actions\Task\AttachTaskRelationships;
use App\Actions\Task\DeleteTask;
use App\Actions\Task\DetachTaskRelationships;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Queries\Companies\RelatedRecordsQuery;
use App\Services\Companies\CompaniesTable;
use App\Services\Companies\RelatedTables;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class CompanyRelatedRecordsController
{
    public const array CHANGES = ['attach', 'detach', 'delete'];

    public function __construct(
        private CompaniesTable $table,
        private RelatedTables $related,
        private RelatedRecordsQuery $records,
    ) {}

    public function index(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('entity')] string $entity, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:1000'], 'sort' => ['nullable', 'string'], 'ids' => ['boolean']]);

        $asked = [$user, $this->table->workspace(), $this->company($company), CrmEntity::from($entity), $request->string('search')->toString()];

        return response()->json($request->boolean('ids') ? $this->related->ids(...$asked) : $this->related->rows(
            ...$asked,
            sort: $request->input('sort'),
            perPage: $request->integer('perPage'),
            page: max(1, $request->integer('page', 1)),
        ));
    }

    public function update(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('entity')] string $entity, #[RouteParameter('change')] string $change, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:'.CompaniesTable::MAX_SELECTED], 'ids.*' => ['string']]);

        $type = CrmEntity::from($entity);
        $owner = $this->company($company);
        $ids = array_values($request->array('ids'));

        if ($change === 'attach') {
            Gate::authorize('update', $owner);
            $records = $type->model()::query()->whereBelongsTo($this->table->workspace())->findOrFail($ids);
        } else {
            $records = $this->records->find($user, $owner, $type, $ids);
        }

        DB::transaction(function () use ($user, $owner, $change, $records): void {
            foreach ($records as $record) {
                match ($change) {
                    'attach' => $this->attach($user, $owner, $record),
                    'detach' => $this->detach($user, $owner, $record),
                    default => $this->delete($user, $record),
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

    private function attach(User $user, Company $company, mixed $record): void
    {
        match (true) {
            $record instanceof Task => resolve(AttachTaskRelationships::class)->execute($user, $record, ['company_ids' => [$company->getKey()]]),
            $record instanceof Note => resolve(AttachNoteRelationships::class)->execute($user, $record, ['company_ids' => [$company->getKey()]]),
            default => abort(404),
        };
    }

    private function detach(User $user, Company $company, mixed $record): void
    {
        match (true) {
            $record instanceof Task => resolve(DetachTaskRelationships::class)->execute($user, $record, ['company_ids' => [$company->getKey()]]),
            $record instanceof Note => resolve(DetachNoteRelationships::class)->execute($user, $record, ['company_ids' => [$company->getKey()]]),
            default => abort(404),
        };
    }

    private function delete(User $user, mixed $record): void
    {
        match (true) {
            $record instanceof People => resolve(DeletePeople::class)->execute($user, $record),
            $record instanceof Task => resolve(DeleteTask::class)->execute($user, $record),
            $record instanceof Note => resolve(DeleteNote::class)->execute($user, $record),
            default => abort(404),
        };
    }

    private function company(string $id): Company
    {
        return Company::withTrashed()->whereBelongsTo($this->table->workspace())->findOrFail($id);
    }
}
