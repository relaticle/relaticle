<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Actions\Company\UpdateCompany;
use App\Actions\Note\UpdateNote;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Actions\Task\UpdateTask;
use App\Domain\Records\Data\RecordInput;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\EnrichedEdit;

/**
 * Updates a record of any type through the action that owns that type.
 */
final readonly class UpdateRecord
{
    public function __construct(
        private UpdateCompany $company,
        private UpdatePeople $people,
        private UpdateOpportunity $opportunity,
        private UpdateTask $task,
        private UpdateNote $note,
        private EnrichedEdit $enriched,
    ) {}

    public function execute(User $user, Model $record, RecordInput $input): Model
    {
        return DB::transaction(fn (): Model => match (true) {
            $record instanceof Company => $this->company->execute($user, $record, $this->enriched->resolve($record, $input->values, $input->originals)),
            $record instanceof People => $this->people->execute($user, $record, $this->enriched->resolve($record, $input->values, $input->originals)),
            $record instanceof Opportunity => $this->opportunity->execute($user, $record, $input->values),
            $record instanceof Task => $this->task->execute($user, $record, $input->values),
            $record instanceof Note => $this->note->execute($user, $record, $input->values),
            default => abort(404),
        });
    }
}
