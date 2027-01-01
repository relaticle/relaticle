<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Actions\Company\CreateCompany;
use App\Actions\Note\CreateNote;
use App\Actions\Opportunity\CreateOpportunity;
use App\Actions\People\CreatePeople;
use App\Actions\Task\CreateTask;
use App\Domain\Records\Data\RecordInput;
use App\Enums\CrmEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Creates a record of any type through the action that owns that type.
 */
final readonly class CreateRecord
{
    public function __construct(
        private CreateCompany $company,
        private CreatePeople $people,
        private CreateOpportunity $opportunity,
        private CreateTask $task,
        private CreateNote $note,
    ) {}

    public function execute(User $user, RecordInput $input): Model
    {
        return match ($input->entity) {
            CrmEntity::Company => $this->company->execute($user, $input->values),
            CrmEntity::People => $this->people->execute($user, $input->values),
            CrmEntity::Task => $this->task->execute($user, $input->values),
            CrmEntity::Note => $this->note->execute($user, $input->values),
            CrmEntity::Opportunity => $this->opportunity->execute($user, $input->values),
        };
    }
}
