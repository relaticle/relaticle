<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Support\RecordChips;
use Relaticle\CustomAttributes\QueryBuilders\EntitySearchQuery;

/**
 * The records and members a form's picker offers.
 *
 * @phpstan-type RecordOption array{id: string, label: string, image: ?string, icon: ?string, circular: bool, url?: ?string, title?: ?string, hint?: ?string, group?: string}
 */
final readonly class RecordOptions
{
    private const int LIMIT = 50;

    private const int LIMIT_PER_GROUP = 10;

    public function __construct(
        private RecordChips $chips,
        private EntitySearchQuery $search,
    ) {}

    /**
     * @param  list<CrmEntity>  $types
     * @param  ?string  $unlinkedCompany  a company the offered records are not linked to yet
     * @return list<RecordOption>
     */
    public function search(array $types, string $search, ?string $unlinkedCompany = null): array
    {
        $isGrouped = count($types) > 1;
        $options = [];

        foreach ($types as $type) {
            $entity = $this->entity($type);
            $query = $entity->newQuery();

            if ($unlinkedCompany !== null) {
                $query->whereDoesntHave('companies', static fn (Builder $companies): Builder => $companies->whereKey($unlinkedCompany));
            }

            if ($search !== '') {
                $query = $this->search->apply($query, $search, $entity->getSearchAttributes() ?: [$type->titleColumn()], $entity->getResourceClass());
            }

            $records = $query->latest('updated_at')->orderByDesc('id')->limit($isGrouped ? self::LIMIT_PER_GROUP : self::LIMIT)->get();
            $options = [...$options, ...$this->options($type, $records, $isGrouped)];
        }

        return $options;
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, string>  $provenance  record id => where its link came from
     * @return list<RecordOption>
     */
    public function found(CrmEntity $type, array $ids, array $provenance = []): array
    {
        $order = array_flip($ids);

        return $ids === [] ? [] : $this->options($type, $this->entity($type)->newQuery()->whereKey($ids)->get()
            ->sortBy(static fn (Model $record): int => $order[$record->getKey()] ?? count($order))->values(), isGrouped: false, provenance: $provenance);
    }

    /**
     * The records an attribute links to, each with where its link came from.
     *
     * @param  list<string>  $ids
     * @return list<RecordOption>
     */
    public function linkedBy(CustomAttribute $attribute, Model $record, CrmEntity $type, array $ids): array
    {
        $record->loadMissing(['outgoingLinks.createdBy', 'incomingLinks.createdBy']);

        return $this->found($type, $ids, $this->chips->provenance($record, $attribute));
    }

    /**
     * @param  list<CrmEntity>  $types
     * @return list<RecordOption>
     */
    public function linked(Task|Note $record, array $types): array
    {
        return array_merge(...array_map(fn (CrmEntity $type): array => $this->options($type, $record->{$type->relationName()}()->get(), isGrouped: true), $types));
    }

    /**
     * @return list<RecordOption>
     */
    public function members(Workspace $workspace, User $viewer): array
    {
        return array_values(User::query()->memberOf($workspace)->orderBy('name')->get()
            ->sortByDesc(static fn (User $member): bool => $member->is($viewer))
            ->map(static fn (User $member): array => [
                'id' => (string) $member->getKey(),
                'label' => $member->is($viewer) ? __('filament/panel.selects.member_self', ['name' => $member->name]) : $member->name,
                'image' => $member->getFilamentAvatarUrl(),
                'icon' => null,
                'circular' => true,
            ])
            ->all());
    }

    /**
     * A grouped option names its type in the id, because one picker then holds several types.
     *
     * @param  EloquentCollection<int, Model>  $records
     * @param  array<string, string>  $provenance
     * @return list<RecordOption>
     */
    private function options(CrmEntity $type, EloquentCollection $records, bool $isGrouped, array $provenance = []): array
    {
        $entity = $this->entity($type);
        $records = $this->chips->withAvatarRelations($entity, $records);
        $companies = $type === CrmEntity::People ? $records->loadMissing('company')->mapWithKeys(static fn (Model $person): array => [$person->getKey() => data_get($person, 'company.name')])->all() : [];

        return array_map(static fn (array $chip): array => [
            'id' => $isGrouped ? "{$type->value}:{$chip['id']}" : $chip['id'],
            'label' => $chip['name'],
            'image' => $chip['avatarUrl'],
            'icon' => $chip['icon'] === null ? null : IconPath::for($chip['icon']),
            'circular' => $chip['avatarShape'] === 'rounded-full',
            'url' => $chip['url'],
            'title' => $chip['provenance'],
            'hint' => $companies[$chip['id']] ?? null,
            ...$isGrouped ? ['group' => __("filament/components/linked-records.groups.{$type->relationName()}")] : [],
        ], array_values($this->chips->chips($entity, $records->all(), $records->modelKeys(), $provenance)));
    }

    private function entity(CrmEntity $type): EntityConfigurationData
    {
        $entity = Entities::getEntity($type->value);
        abort_unless($entity instanceof EntityConfigurationData, 404);

        return $entity;
    }
}
