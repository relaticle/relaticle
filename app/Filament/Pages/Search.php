<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\User;
use App\Queries\Crm\RecentRecordsQuery;
use App\Support\CanonicalRecordUrl;
use App\Support\RecentRecords;
use App\Web\Search\Controllers\SearchPageController;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

final class Search extends Page
{
    protected static string|null|BackedEnum $navigationIcon = 'lucide-search';

    protected static ?string $slug = 'search';

    protected static string|array $routeMiddleware = 'react.pages:'.SearchPageController::class.',show';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.search';

    #[Url(as: 'q')]
    public string $search = '';

    public static function getNavigationLabel(): string
    {
        return __('filament/panel.phone.search');
    }

    public function getTitle(): string
    {
        return self::getNavigationLabel();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $isSearching = trim($this->search) !== '';
        $groups = $isSearching ? $this->results() : collect();

        return [
            'isSearching' => $isSearching,
            'groups' => $groups,
            'foundRecords' => $this->foundRecords($groups),
            'recentRecords' => $isSearching ? collect() : $this->recentRecords(),
        ];
    }

    /**
     * @return Collection<string, Collection<int, GlobalSearchResult>>
     */
    private function results(): Collection
    {
        /** @var Collection<string, Collection<int, GlobalSearchResult>> $categories */
        $categories = Filament::getGlobalSearchProvider()->getResults(trim($this->search))?->getCategories() ?? collect();

        return $categories->map(static fn (iterable $results): Collection => collect($results))
            ->filter(static fn (Collection $results): bool => $results->isNotEmpty());
    }

    /**
     * A result carries a name and a link. The record behind it also has a company, which tells two people with one name apart.
     *
     * @param  Collection<string, Collection<int, GlobalSearchResult>>  $groups
     * @return Collection<string, Model>
     */
    private function foundRecords(Collection $groups): Collection
    {
        /** @var User $user */
        $user = Filament::auth()->user();
        $references = $groups->flatten(1)
            ->mapWithKeys(fn (GlobalSearchResult $result): array => [$result->url => resolve(CanonicalRecordUrl::class)->parse($result->url)])
            ->filter()
            ->map(fn (array $reference): array => ['type' => $reference['entity']->value, 'id' => $reference['id']]);
        $records = resolve(RecentRecordsQuery::class)->get($user, array_values($references->all()))
            ->keyBy(fn (Model $record): string => "{$record->getMorphClass()}:{$record->getKey()}");

        return $references
            ->map(fn (array $reference): ?Model => $records->get("{$reference['type']}:{$reference['id']}"))
            ->filter();
    }

    /**
     * @return Collection<int, Model>
     */
    private function recentRecords(): Collection
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return resolve(RecentRecordsQuery::class)->get($user, resolve(RecentRecords::class)->references((string) Filament::getTenant()?->getKey()));
    }
}
