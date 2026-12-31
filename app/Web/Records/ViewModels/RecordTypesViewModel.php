<?php

declare(strict_types=1);

namespace App\Web\Records\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Enums\CrmEntity;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Records\Presenters\CreateMenu;
use App\Web\Search\Presenters\RecordRows;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Number;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Filament\Pages\EmailInboxPage;

final readonly class RecordTypesViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private CanonicalRecordUrl $urls,
        private CreateMenu $createMenu,
        private RecordRows $rows,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'types' => $this->types(...),
            'creatable' => fn (): array => $this->createMenu->for($this->user, $this->workspace),
            'lastOpened' => fn (): array => $this->rows->lastOpened($this->user, $this->workspace),
            'strings' => ['phone' => Words::of('filament/panel.phone')],
        ];
    }

    /**
     * Tasks have a tab of their own.
     *
     * @return list<array{label: string, icon: string, url: string, count: ?string}>
     */
    private function types(): array
    {
        $types = array_values(array_map(fn (CrmEntity $entity): array => [
            'label' => __("{$entity->words()}.navigation_label"),
            'icon' => $entity->iconPath(),
            'url' => $this->urls->recordsUrl($entity, $this->workspace),
            'count' => (string) Number::format($entity->model()::query()->count()),
        ], array_filter(
            [CrmEntity::Company, CrmEntity::People, CrmEntity::Opportunity, CrmEntity::Note],
            fn (CrmEntity $entity): bool => $this->user->can('viewAny', $entity->model()),
        )));

        return Feature::active(EmailIntegration::class)
            ? [...$types, ['label' => __('filament/pages/email-inbox.navigation_label'), 'icon' => IconPath::for('lucide-mail'), 'url' => EmailInboxPage::getUrl(), 'count' => null]]
            : $types;
    }
}
