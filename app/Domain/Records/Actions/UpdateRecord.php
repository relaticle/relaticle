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
use Illuminate\Validation\ValidationException;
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

    public function execute(User $user, Company|People|Opportunity|Task|Note $record, RecordInput $input): Model
    {
        abort_unless($user->can('update', $record), 403);

        return DB::transaction(function () use ($user, $record, $input): Model {
            $record->refreshForUpdate();

            throw_if($record->trashed(), ValidationException::withMessages(['record' => __('filament/record-page.inline_edit.deleted')]));

            return $this->updated($user, $record, $input);
        });
    }

    private function updated(User $user, Company|People|Opportunity|Task|Note $record, RecordInput $input): Model
    {
        return match (true) {
            $record instanceof Company => $this->company->execute($user, $record, $this->enriched->resolve($record, $input->values, $input->originals)),
            $record instanceof People => $this->people->execute($user, $record, $this->enriched->resolve($record, $input->values, $input->originals)),
            $record instanceof Opportunity => $this->opportunity->execute($user, $record, $input->values),
            $record instanceof Task => $this->task->execute($user, $record, $input->values),
            $record instanceof Note => $this->note->execute($user, $record, $input->values),
        };
    }
}
