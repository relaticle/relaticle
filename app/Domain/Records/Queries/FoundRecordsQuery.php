<?php

declare(strict_types=1);

namespace App\Domain\Records\Queries;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The records of a workspace whose name holds every word of a search, grouped by type.
 */
final readonly class FoundRecordsQuery
{
    private const int PER_TYPE = 50;

    /** A pasted text is matched as it stands, because each word adds a condition. */
    private const int MOST_WORDS = 50;

    private const array ORDER = [CrmEntity::Company, CrmEntity::Note, CrmEntity::Opportunity, CrmEntity::People, CrmEntity::Task];

    /**
     * @return list<array{type: CrmEntity, records: Collection<int, Model>}>
     */
    public function get(User $user, Workspace $workspace, string $search): array
    {
        $words = $this->words($search);
        $found = [];

        if ($words === []) {
            return $found;
        }

        foreach (self::ORDER as $type) {
            if (! $user->can('viewAny', $type->model())) {
                continue;
            }

            $records = $this->matching($type, $workspace, $words)->get();

            if ($records->isNotEmpty()) {
                $found[] = ['type' => $type, 'records' => $records];
            }
        }

        return $found;
    }

    /**
     * Words between quotes stay together.
     *
     * @return list<string>
     */
    private function words(string $search): array
    {
        $words = array_values(array_filter(str_getcsv((string) preg_replace('/\s+/u', ' ', $search), separator: ' ', escape: '\\'), filled(...)));

        return count($words) > self::MOST_WORDS ? [$search] : $words;
    }

    /**
     * @param  list<string>  $words
     * @return Builder<covariant Model>
     */
    private function matching(CrmEntity $type, Workspace $workspace, array $words): Builder
    {
        $query = $type->model()::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->whereBelongsTo($workspace)
            ->with(match ($type) {
                CrmEntity::Company => ['media', 'domainValue'],
                CrmEntity::People => ['media', 'company'],
                CrmEntity::Opportunity => ['company'],
                CrmEntity::Task, CrmEntity::Note => [],
            });

        foreach ($words as $word) {
            $query->where($type->titleColumn(), 'ilike', '%'.LikePattern::escape($word).'%');
        }

        return $query->orderBy($query->getModel()->getKeyName())->limit(self::PER_TYPE);
    }
}
