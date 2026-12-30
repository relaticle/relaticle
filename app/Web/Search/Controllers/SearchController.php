<?php

declare(strict_types=1);

namespace App\Web\Search\Controllers;

use App\Filament\Components\RecordChip;
use App\Support\PlainText;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class SearchController
{
    private const int LONGEST = 1000;

    public function __invoke(Request $request): JsonResponse
    {
        $query = $request->string('q')->trim()->limit(self::LONGEST, '')->toString();
        $found = $query === '' ? null : Filament::getGlobalSearchProvider()->getResults($query);

        $groups = collect($found?->getCategories())
            ->map(fn (iterable $results, string $label): array => ['label' => $label, 'results' => array_values(collect($results)->map($this->result(...))->all())])
            ->reject(static fn (array $group): bool => $group['results'] === [])
            ->values();

        $count = $groups->sum(static fn (array $group): int => count($group['results']));

        return response()->json([
            'groups' => $groups,
            'message' => $groups->isNotEmpty()
                ? trans_choice('filament-panels::global-search.results_count', $count, ['count' => $count])
                : __('filament-panels::global-search.no_results_message'),
        ]);
    }

    /**
     * @return array{name: string, image: ?string, icon: ?string, isRound: bool, url: string}
     */
    private function result(GlobalSearchResult $result): array
    {
        $title = $result->title;

        return [
            'name' => $title instanceof RecordChip ? $title->name : PlainText::of($title),
            'image' => $title instanceof RecordChip ? $title->imageUrl : null,
            'icon' => $title instanceof RecordChip ? $title->iconPath : null,
            'isRound' => $title instanceof RecordChip && $title->circular,
            'url' => $result->url,
        ];
    }
}
