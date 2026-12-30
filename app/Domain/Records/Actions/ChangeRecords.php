<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Actions\Company\DeleteCompany;
use App\Domain\Companies\Actions\ForceDeleteCompany;
use App\Domain\Companies\Actions\RestoreCompany;
use App\Domain\Records\Enums\RecordChange;
use App\Domain\Records\Queries\RecordsQuery;
use App\Enums\CrmEntity;
use App\Models\Company;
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
        private RestoreCompany $restoreCompany,
        private ForceDeleteCompany $forceDeleteCompany,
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
                    'record' => $record->name,
                    'conflict' => $this->conflicts->for($record, static fn (Model $holder): ?string => $holder->getAttribute($entity->titleColumn())),
                ]);
            }
        }

        return $refusals;
    }

    private function change(User $user, Company $record, RecordChange $change): void
    {
        match ($change) {
            RecordChange::Delete => $this->deleteCompany->execute($user, $record),
            RecordChange::Restore => $this->restoreCompany->execute($user, $record),
            RecordChange::ForceDelete => $this->forceDeleteCompany->execute($user, $record),
        };
    }
}
