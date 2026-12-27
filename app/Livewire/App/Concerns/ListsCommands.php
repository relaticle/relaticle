<?php

declare(strict_types=1);

namespace App\Livewire\App\Concerns;

use App\Actions\Favorites\AddFavoriteRecord;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Data\QuickActionData;
use App\Enums\CrmEntity;
use App\Enums\SupportFormType;
use App\Features\EmailIntegration;
use App\Filament\Clusters\Settings;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Records;
use App\Filament\Resources\TaskResource;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\SavedView;
use App\Support\CanonicalRecordUrl;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Enums\Platform;
use Laravel\Pennant\Feature;
use Livewire\Attributes\Renderless;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

trait ListsCommands
{
    /**
     * @return list<QuickActionData>
     */
    public function commands(): array
    {
        $record = $this->pageRecord();
        $commands = [
            ...$record !== null ? $this->recordCommands($record) : [],
            ...$this->meetingCommands(),
            ...$this->listPageCommands(),
            ...$this->createCommands((string) __('filament/command-menu.groups.create'), CrmEntity::Task, CrmEntity::Note, CrmEntity::Company, CrmEntity::People, CrmEntity::Opportunity),
            ...$this->goToCommands(),
            ...$this->otherCommands(),
            ...$this->helpCommands(),
        ];

        return array_values(collect($commands)->unique('id')->all());
    }

    #[Renderless]
    public function setFavorite(bool $isFavorite, ?string $viewId = null): void
    {
        $record = $this->favoriteSubject($viewId);
        abort_if($record === null, 404);

        $isFavorite
            ? resolve(AddFavoriteRecord::class)->execute($this->authUser(), $record)
            : resolve(RemoveFavoriteRecord::class)->execute($this->authUser(), $record);

        $this->dispatch('refresh-favorites');
        $this->dispatch('favorites-updated');
    }

    #[Renderless]
    public function isFavorite(?string $viewId = null): bool
    {
        $record = $this->favoriteSubject($viewId);

        return $record !== null && Favorite::ownedFor($this->authUser(), $record) instanceof Favorite;
    }

    private function favoriteSubject(?string $viewId): Company|People|Opportunity|SavedView|null
    {
        return $viewId === null
            ? $this->pageRecord()
            : SavedView::query()->whereBelongsTo($this->authUser())->find($viewId);
    }

    abstract protected function pageRecord(): Company|People|Opportunity|null;

    abstract protected function hasCalendar(): bool;

    /**
     * @return list<QuickActionData>
     */
    private function recordCommands(Company|People|Opportunity $record): array
    {
        /** @var CrmEntity $entity */
        $entity = CrmEntity::tryFromModel($record);
        $group = $record->name;
        $isFavorite = Favorite::ownedFor($this->authUser(), $record) instanceof Favorite;

        return [
            ...$this->createCommands($group, CrmEntity::Task, CrmEntity::Note),
            ...$this->composeCommand($group),
            new QuickActionData('copy-link', $group, __('filament/command-menu.commands.copy_link'), 'lucide-link', [
                'do' => 'copyLink',
                'url' => (string) resolve(CanonicalRecordUrl::class)->build($entity, (string) $record->getKey(), $record->workspace),
            ]),
            new QuickActionData('favorite', $group, $isFavorite ? __('favorites.actions.remove') : __('favorites.actions.add'), 'lucide-star', ['do' => 'favorite', 'isFavorite' => $isFavorite]),
        ];
    }

    /**
     * The window shows these only where the page has the button they press.
     *
     * @return list<QuickActionData>
     */
    private function listPageCommands(): array
    {
        $press = fn (string $target): array => ['do' => 'press', 'target' => $target];

        return [
            new QuickActionData('favorite-view', '', __('favorites.actions.add'), 'lucide-star', ['do' => 'favorite', 'isFavorite' => false], scope: 'view'),
            $this->askCommand('ask-view', '', scope: 'view'),
            new QuickActionData('send-email', '', __('filament/actions/mass-send.label'), 'lucide-send', $press('[data-mass-send]'), scope: 'view'),
            new QuickActionData('create-view', '', __('filament/panel.tables.views.create_heading'), 'lucide-table-2', $press('[data-create-view]'), scope: 'page'),
            new QuickActionData('add-column', '', __('filament/panel.tables.views.add_column'), 'lucide-columns-3', ['do' => 'goTo', 'step' => 'column'], scope: 'page'),
        ];
    }

    /**
     * @param  'view'|'page'|null  $scope
     */
    private function askCommand(string $id, string $group, ?string $scope = null): QuickActionData
    {
        return new QuickActionData($id, $group, __('filament/command-menu.commands.ask', ['name' => config('chat.assistant_name')]), 'lucide-messages-square', $this->dispatchTo('chat:open-panel'), [Platform::detect() === Platform::Mac ? '⌘J' : 'Ctrl J'], $scope);
    }

    /**
     * @return list<QuickActionData>
     */
    private function meetingCommands(): array
    {
        return $this->hasCalendar()
            ? [new QuickActionData('meetings', __('filament/command-menu.groups.upcoming'), __('filament/command-menu.commands.view_meetings'), 'lucide-calendar-days', $this->visit(Dashboard::getUrl().'#meetings'))]
            : [];
    }

    /**
     * @return list<QuickActionData>
     */
    private function createCommands(string $group, CrmEntity ...$entities): array
    {
        $keys = [CrmEntity::Task->value => ['T'], CrmEntity::Note->value => ['N']];

        return array_map(
            fn (CrmEntity $entity): QuickActionData => new QuickActionData("create-{$entity->value}", $group, __("filament/command-menu.create.{$entity->value}"), $entity->icon(), [
                'do' => 'form',
                'name' => 'create'.ucfirst($entity->value),
                'takesRecord' => ! in_array($entity, CrmEntity::linkable(), true),
                'asksForRecord' => $entity === CrmEntity::Note,
            ], $keys[$entity->value] ?? []),
            array_values(array_filter($entities, fn (CrmEntity $entity): bool => $this->authUser()->can('create', $entity->model()))),
        );
    }

    /**
     * @return list<QuickActionData>
     */
    private function goToCommands(): array
    {
        $group = (string) __('filament/command-menu.groups.go');
        $commands = [new QuickActionData('go-home', $group, Dashboard::getNavigationLabel(), 'lucide-house', $this->visit(Dashboard::getUrl()))];

        foreach (Records::destinations() as $destination) {
            if ($destination['entity'] === CrmEntity::Note && TaskResource::canAccess()) {
                $commands[] = new QuickActionData('go-tasks', $group, TaskResource::getNavigationLabel(), CrmEntity::Task->icon(), $this->visit(TaskResource::getUrl()));
            }

            $commands[] = new QuickActionData('go-'.($destination['entity']?->relationName() ?? 'emails'), $group, $destination['label'], $destination['icon'], $this->visit($destination['url']));
        }

        return [
            ...$commands,
            new QuickActionData('settings', $group, Settings::getNavigationLabel(), 'lucide-settings', $this->visit(url(Settings::getUrl()))),
        ];
    }

    /**
     * @return list<QuickActionData>
     */
    private function otherCommands(): array
    {
        $user = $this->authUser();
        $group = (string) __('filament/command-menu.groups.other');

        return [
            new QuickActionData('search', $group, __('filament/panel.phone.search_records'), 'lucide-search', ['do' => 'search'], ['/']),
            $this->askCommand('ask', $group),
            ...$this->composeCommand($group),
            ...$user->can('manageMembers', $user->currentWorkspace)
                ? [new QuickActionData('invite', $group, __('filament/command-menu.commands.invite'), 'lucide-user-plus', $this->dispatchTo('open-invite-workspace-members'))]
                : [],
        ];
    }

    /**
     * @return list<QuickActionData>
     */
    private function composeCommand(string $group): array
    {
        if (! Feature::active(EmailIntegration::class)) {
            return [];
        }

        $canWrite = ConnectedAccount::hasConnectedFor($this->authUser(), $this->authUser()->currentWorkspace);

        return [new QuickActionData('compose', $group, __('filament/command-menu.commands.compose'), 'lucide-square-pen', $canWrite ? $this->dispatchTo('composer:open') : $this->visit(EmailAccountsPage::getUrl()), $canWrite ? ['C'] : [])];
    }

    /**
     * @return list<QuickActionData>
     */
    private function helpCommands(): array
    {
        $group = (string) __('filament/command-menu.groups.help');
        $urls = collect(Filament::getUserMenuItems())
            ->mapWithKeys(fn (Action $item): array => [(string) $item->getName() => $item->getUrl()]);
        $commands = [new QuickActionData('help-center', $group, __('filament/command-menu.commands.help_center'), 'lucide-circle-question-mark', $this->visit(DocUrl::area(DocUrl::HELP), newTab: true))];

        foreach (SupportFormType::cases() as $type) {
            $url = $urls->get("support_{$type->value}");

            if ($url !== null) {
                $commands[] = new QuickActionData('support-'.str_replace('_', '-', $type->value), $group, $type->label(), $type->icon(), $this->visit($url, newTab: true));
            }
        }

        return $commands;
    }

    /**
     * @return array{do: 'visit', url: string, newTab: bool}
     */
    private function visit(string $url, bool $newTab = false): array
    {
        return ['do' => 'visit', 'url' => $url, 'newTab' => $newTab];
    }

    /**
     * @return array{do: 'dispatch', event: string}
     */
    private function dispatchTo(string $event): array
    {
        return ['do' => 'dispatch', 'event' => $event];
    }
}
