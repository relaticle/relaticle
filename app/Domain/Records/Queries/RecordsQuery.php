<?php

declare(strict_types=1);

namespace App\Domain\Records\Queries;

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The records of a workspace that has a list of them, deleted ones included.
 */
final readonly class RecordsQuery
{
    /**
     * A record that has a page of its own. Tasks and notes open in a form.
     */
    public function find(Workspace $workspace, CrmEntity $entity, string $id): Company|People|Opportunity
    {
        $record = $this->in($workspace, $entity)->findOrFail($id);
        abort_if($record instanceof Task || $record instanceof Note, 404);

        return $record;
    }

    public function findWithValues(Workspace $workspace, CrmEntity $entity, string $id): Company|People|Opportunity
    {
        return $this->find($workspace, $entity, $id)->load(self::relations($entity));
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return Collection<int, Company>|Collection<int, People>|Collection<int, Opportunity>|Collection<int, Task>|Collection<int, Note>
     */
    public function findMany(Workspace $workspace, CrmEntity $entity, array $ids): Collection
    {
        return $this->in($workspace, $entity)->findMany($ids);
    }

    /**
     * What a row and a page read besides the record itself.
     *
     * @return list<string>
     */
    public static function relations(CrmEntity $entity): array
    {
        return match ($entity) {
            CrmEntity::Company => ['accountOwner', 'media', 'domainValue', 'customAttributeValues.customAttribute.options'],
            CrmEntity::People => ['media', 'company.media', 'company.domainValue', 'customAttributeValues.customAttribute.options'],
            CrmEntity::Opportunity => ['company.media', 'company.domainValue', 'contact.media', 'customAttributeValues.customAttribute.options'],
            CrmEntity::Task => ['assignees', 'companies.media', 'companies.domainValue', 'people.media', 'opportunities', 'customAttributeValues.customAttribute.options'],
            CrmEntity::Note => ['companies.media', 'companies.domainValue', 'people.media', 'opportunities', 'customAttributeValues.customAttribute.options'],
        };
    }

    /**
     * @return Builder<Company>|Builder<People>|Builder<Opportunity>|Builder<Task>|Builder<Note>
     */
    private function in(Workspace $workspace, CrmEntity $entity): Builder
    {
        $query = match ($entity) {
            CrmEntity::Company => Company::withTrashed(),
            CrmEntity::People => People::withTrashed(),
            CrmEntity::Opportunity => Opportunity::withTrashed(),
            CrmEntity::Task => Task::withTrashed(),
            CrmEntity::Note => Note::withTrashed(),
        };

        return $query->whereBelongsTo($workspace);
    }
}
