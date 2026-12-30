<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Actions\Note\AttachNoteRelationships;
use App\Actions\Note\DeleteNote;
use App\Actions\Note\DetachNoteRelationships;
use App\Actions\People\DeletePeople;
use App\Actions\Task\AttachTaskRelationships;
use App\Actions\Task\DeleteTask;
use App\Actions\Task\DetachTaskRelationships;
use App\Domain\Records\Enums\RelatedRecordChange;
use App\Domain\Records\Queries\RelatedRecordsQuery;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Attaches, detaches or deletes the records in a table on another record's page, all or none.
 */
final readonly class ChangeRelatedRecords
{
    public function __construct(
        private RelatedRecordsQuery $related,
        private AttachTaskRelationships $attachTask,
        private AttachNoteRelationships $attachNote,
        private DetachTaskRelationships $detachTask,
        private DetachNoteRelationships $detachNote,
        private DeletePeople $deletePeople,
        private DeleteTask $deleteTask,
        private DeleteNote $deleteNote,
    ) {}

    /**
     * @param  list<string>  $ids
     */
    public function execute(User $user, Workspace $workspace, Company|People|Opportunity $owner, CrmEntity $entity, RelatedRecordChange $change, array $ids): void
    {
        if ($change === RelatedRecordChange::Attach) {
            Gate::forUser($user)->authorize('update', $owner);
            $found = $entity->model()::query()->whereBelongsTo($workspace)->findOrFail($ids);
        } else {
            $found = $this->related->find($user, $owner, $entity, $ids);
        }

        $link = [CrmEntity::from($owner->getMorphClass())->value.'_ids' => [$owner->getKey()]];

        DB::transaction(function () use ($user, $change, $found, $link): void {
            foreach ($found as $record) {
                match ($change) {
                    RelatedRecordChange::Attach => $this->attach($user, $record, $link),
                    RelatedRecordChange::Detach => $this->detach($user, $record, $link),
                    RelatedRecordChange::Delete => $this->delete($user, $record),
                };
            }
        });
    }

    /**
     * @param  array<string, list<string>>  $link
     */
    private function attach(User $user, Model $record, array $link): void
    {
        match (true) {
            $record instanceof Task => $this->attachTask->execute($user, $record, $link),
            $record instanceof Note => $this->attachNote->execute($user, $record, $link),
            default => abort(404),
        };
    }

    /**
     * @param  array<string, list<string>>  $link
     */
    private function detach(User $user, Model $record, array $link): void
    {
        match (true) {
            $record instanceof Task => $this->detachTask->execute($user, $record, $link),
            $record instanceof Note => $this->detachNote->execute($user, $record, $link),
            default => abort(404),
        };
    }

    private function delete(User $user, Model $record): void
    {
        match (true) {
            $record instanceof People => $this->deletePeople->execute($user, $record),
            $record instanceof Task => $this->deleteTask->execute($user, $record),
            $record instanceof Note => $this->deleteNote->execute($user, $record),
            default => abort(404),
        };
    }
}
