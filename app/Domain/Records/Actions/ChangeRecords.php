<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Actions\Company\DeleteCompany;
use App\Actions\Note\DeleteNote;
use App\Actions\Opportunity\DeleteOpportunity;
use App\Actions\People\DeletePeople;
use App\Actions\Task\DeleteTask;
use App\Domain\Records\Enums\RecordChange;
use App\Domain\Records\Queries\RecordsQuery;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributes\RestoreConflictMessage;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomAttributeValueTaken;

/**
 * Deletes or restores the records a member selected.
 */
final readonly class ChangeRecords
{
    public function __construct(
        private RecordsQuery $records,
        private DeleteCompany $deleteCompany,
        private DeletePeople $deletePeople,
        private DeleteOpportunity $deleteOpportunity,
        private DeleteTask $deleteTask,
        private DeleteNote $deleteNote,
        private RestoreRecord $restore,
        private ForceDeleteRecord $forceDelete,
        private RestoreConflictMessage $conflicts,
    ) {}

    /**
     * @param  array<array-key, mixed>  $ids
     * @return list<string> one line for each record that could not be restored
     */
    public function execute(User $user, Workspace $workspace, CrmEntity $entity, RecordChange $change, array $ids): array
    {
        $refusals = [];

        foreach ($this->records->findMany($workspace, $entity, $ids) as $record) {
            try {
                $this->change($user, $record, $change);
            } catch (UniqueCustomAttributeValueTaken) {
                $refusals[] = __('filament/panel.restore_blocked.bulk_line', [
                    'record' => $record->getAttribute($entity->titleColumn()),
                    'conflict' => $this->conflicts->for($record, static fn (Model $holder): ?string => $holder->getAttribute($entity->titleColumn())),
                ]);
            }
        }

        return $refusals;
    }

    private function change(User $user, Company|People|Opportunity|Task|Note $record, RecordChange $change): void
    {
        match ($change) {
            RecordChange::Delete => $this->delete($user, $record),
            RecordChange::Restore => $this->restore->execute($user, $record),
            RecordChange::ForceDelete => $this->forceDelete->execute($user, $record),
        };
    }

    private function delete(User $user, Company|People|Opportunity|Task|Note $record): void
    {
        match (true) {
            $record instanceof Company => $this->deleteCompany->execute($user, $record),
            $record instanceof People => $this->deletePeople->execute($user, $record),
            $record instanceof Opportunity => $this->deleteOpportunity->execute($user, $record),
            $record instanceof Task => $this->deleteTask->execute($user, $record),
            $record instanceof Note => $this->deleteNote->execute($user, $record),
        };
    }
}
