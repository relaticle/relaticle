<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\CrmEntity;
use App\Models\User;
use App\Queries\Crm\RecentRecordsQuery;
use App\Queries\Crm\SearchRecordsQuery;
use App\Support\RecentRecords;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

final class Search extends Page
{
    private const int RECORDS_PER_GROUP = 10;

    protected static string|null|BackedEnum $navigationIcon = 'lucide-search';

    protected static ?string $slug = 'search';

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

        return [
            'isSearching' => $isSearching,
            'groups' => $isSearching ? $this->results() : [],
            'recentRecords' => $isSearching ? collect() : $this->recentRecords(),
        ];
    }

    /**
     * @return array<string, Collection<int, Model>>
     */
    private function results(): array
    {
        /** @var User $user */
        $user = Filament::auth()->user();
        $groups = [];

        foreach (CrmEntity::cases() as $entity) {
            $records = resolve(SearchRecordsQuery::class)->forEntity($user, $entity, $this->search, self::RECORDS_PER_GROUP)->load($entity->rowRelations());

            if ($records->isNotEmpty()) {
                $groups[(string) Filament::getModelResource($entity->model())::getPluralModelLabel()] = $records;
            }
        }

        return $groups;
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
