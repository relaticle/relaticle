<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Company\CreateCompany;
use App\Actions\Company\UpdateCompany;
use App\Actions\Note\CreateNote;
use App\Actions\Note\UpdateNote;
use App\Actions\People\CreatePeople;
use App\Actions\People\UpdatePeople;
use App\Actions\Task\CreateTask;
use App\Actions\Task\UpdateTask;
use App\Enums\CrmEntity;
use App\Http\Requests\RecordFormRequest;
use App\Models\Company;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use App\Services\Records\RecordForm;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Relaticle\Enrichment\EnrichedEdit;

final readonly class RecordFormController
{
    public function __construct(private CompaniesTable $table, private RecordForm $form) {}

    public function create(#[RouteParameter('entity')] string $entity, #[CurrentUser] User $user): JsonResponse
    {
        $type = CrmEntity::from($entity);
        Gate::authorize('create', $type->model());

        return response()->json($this->form->open($type, $this->table->workspace(), $user, null, FilamentTimezone::get()));
    }

    public function edit(#[RouteParameter('entity')] string $entity, #[RouteParameter('record')] string $record, #[CurrentUser] User $user): JsonResponse
    {
        $type = CrmEntity::from($entity);
        $opened = $this->record($type, $record);
        Gate::authorize('update', $opened);

        return response()->json($this->form->open($type, $this->table->workspace(), $user, $opened, FilamentTimezone::get()));
    }

    public function store(RecordFormRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $values = $request->values();

        $record = match ($request->entity()) {
            CrmEntity::Company => resolve(CreateCompany::class)->execute($user, $values),
            CrmEntity::People => resolve(CreatePeople::class)->execute($user, $values),
            CrmEntity::Task => resolve(CreateTask::class)->execute($user, $values),
            CrmEntity::Note => resolve(CreateNote::class)->execute($user, $values),
            CrmEntity::Opportunity => abort(404),
        };

        return response()->json(['id' => $record->getKey()], 201);
    }

    public function update(RecordFormRequest $request, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, EnrichedEdit $enriched): JsonResponse
    {
        $values = $request->values();
        $opened = $this->record($request->entity(), $record);

        DB::transaction(fn (): Model => match (true) {
            $opened instanceof Company => resolve(UpdateCompany::class)->execute($user, $opened, $enriched->resolve($opened, $values, $request->array('originals'))),
            $opened instanceof People => resolve(UpdatePeople::class)->execute($user, $opened, $enriched->resolve($opened, $values, $request->array('originals'))),
            $opened instanceof Task => resolve(UpdateTask::class)->execute($user, $opened, $values),
            $opened instanceof Note => resolve(UpdateNote::class)->execute($user, $opened, $values),
            default => abort(404),
        });

        return response()->json(['id' => $opened->getKey()]);
    }

    private function record(CrmEntity $type, string $id): Model
    {
        return $type->model()::query()->whereBelongsTo($this->table->workspace())->with('customAttributeValues.customAttribute.options')->findOrFail($id);
    }
}
