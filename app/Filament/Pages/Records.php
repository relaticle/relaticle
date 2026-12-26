<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\CrmEntity;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Models\User;
use App\Queries\Crm\RecentRecordsQuery;
use App\Support\RecentRecords;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Relaticle\EmailIntegration\Filament\Pages\EmailInboxPage;
use Relaticle\Sequences\Filament\Pages\Sequences;

final class Records extends Page
{
    protected static string|null|BackedEnum $navigationIcon = 'lucide-layers';

    protected static ?string $slug = 'records';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.records';

    public static function getNavigationLabel(): string
    {
        return __('filament/panel.phone.records');
    }

    public function getTitle(): string
    {
        return self::getNavigationLabel();
    }

    public function getHeadingEnd(): View
    {
        return view('filament.app.phone-create-menu');
    }

    /**
     * @return list<array{label: string, icon: string, url: string, entity: ?CrmEntity}>
     */
    public static function destinations(): array
    {
        $destinations = [];

        foreach ([
            [CrmEntity::Company, CompanyResource::class],
            [CrmEntity::People, PeopleResource::class],
            [CrmEntity::Opportunity, OpportunityResource::class],
            [CrmEntity::Note, NoteResource::class],
        ] as [$entity, $resource]) {
            if ($resource::canAccess()) {
                $destinations[] = ['label' => $resource::getNavigationLabel(), 'icon' => $entity->icon(), 'url' => $resource::getUrl(), 'entity' => $entity];
            }
        }

        if (EmailInboxPage::canAccess()) {
            $destinations[] = ['label' => EmailInboxPage::getNavigationLabel(), 'icon' => 'lucide-mail', 'url' => EmailInboxPage::getUrl(), 'entity' => null];
        }

        if (Sequences::canAccess()) {
            $destinations[] = ['label' => Sequences::getNavigationLabel(), 'icon' => 'lucide-send-horizontal', 'url' => Sequences::getUrl(), 'entity' => null];
        }

        return $destinations;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'destinations' => array_map(static fn (array $destination): array => [
                ...$destination,
                'count' => $destination['entity']?->model()::query()->count(),
            ], self::destinations()),
            'recentRecords' => $this->recentRecords(),
        ];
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
