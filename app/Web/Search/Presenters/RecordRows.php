<?php

declare(strict_types=1);

namespace App\Web\Search\Presenters;

use App\Domain\Records\Queries\FoundRecordsQuery;
use App\Enums\CrmEntity;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Crm\RecentRecordsQuery;
use App\Support\CanonicalRecordUrl;
use App\Support\RecentRecords;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Records of every type as one kind of row.
 *
 * @phpstan-type RecordRow array{name: string, image: ?string, icon: string, isRound: bool, end: ?string, url: string}
 */
final readonly class RecordRows
{
    public function __construct(
        private RecentRecordsQuery $records,
        private FoundRecordsQuery $matches,
        private RecentRecords $opened,
        private CanonicalRecordUrl $urls,
    ) {}

    /**
     * @return list<RecordRow>
     */
    public function lastOpened(User $user, Workspace $workspace): array
    {
        return $this->rows($this->records->get($user, $this->opened->references($workspace->getKey())), $workspace, isGrouped: false);
    }

    /**
     * @return list<array{label: string, rows: list<RecordRow>}>
     */
    public function found(User $user, Workspace $workspace, string $query): array
    {
        return array_map(fn (array $group): array => [
            'label' => Str::ucfirst(__("{$group['type']->words()}.plural_label")),
            'rows' => $this->rows($group['records']->toBase(), $workspace, isGrouped: true),
        ], $this->matches->get($user, $workspace, $query));
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return list<RecordRow>
     */
    private function rows(Collection $records, Workspace $workspace, bool $isGrouped): array
    {
        return array_values($records->map(function (Model $record) use ($workspace, $isGrouped): array {
            $entity = CrmEntity::from($record->getMorphClass());
            $company = $record instanceof People || $record instanceof Opportunity ? $record->company?->name : null;

            return [
                'name' => (string) $record->getAttribute($entity->titleColumn()),
                'image' => $record instanceof HasAvatar ? $record->getFilamentAvatarUrl() : null,
                'icon' => $entity->iconPath(),
                'isRound' => $entity !== CrmEntity::Company,
                'end' => $company ?? ($isGrouped ? null : $entity->label()),
                'url' => $this->urls->build($entity, (string) $record->getKey(), $workspace),
            ];
        })->all());
    }
}
