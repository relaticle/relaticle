<?php

declare(strict_types=1);

namespace App\Web\Search\ViewModels;

use App\Enums\CrmEntity;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SearchViewModel implements Arrayable
{
    /**
     * @param  list<array{type: CrmEntity, records: Collection<int, Model>}>  $found
     */
    public function __construct(private array $found, private Workspace $workspace, private CanonicalRecordUrl $urls) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $count = array_sum(array_map(static fn (array $group): int => $group['records']->count(), $this->found));

        return [
            'groups' => array_map(fn (array $group): array => [
                'label' => __("{$group['type']->words()}.plural_label"),
                'results' => array_values($group['records']->map(fn (Model $record): array => $this->result($group['type'], $record))->all()),
            ], $this->found),
            'message' => $count === 0
                ? __('filament-panels::global-search.no_results_message')
                : trans_choice('filament-panels::global-search.results_count', $count, ['count' => $count]),
        ];
    }

    /**
     * @return array{name: string, image: ?string, icon: ?string, isRound: bool, url: string}
     */
    private function result(CrmEntity $type, Model $record): array
    {
        $hasPicture = $record instanceof HasAvatar;

        return [
            'name' => (string) $record->getAttribute($type->titleColumn()),
            'image' => $hasPicture ? $record->getFilamentAvatarUrl() : null,
            'icon' => $hasPicture ? $type->iconPath() : null,
            'isRound' => $hasPicture && $type !== CrmEntity::Company,
            'url' => $this->urls->build($type, (string) $record->getKey(), $this->workspace),
        ];
    }
}
