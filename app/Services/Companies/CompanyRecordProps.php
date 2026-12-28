<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\CompanyField;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Components\PhoneValue;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\CompanyResource\RelationManagers\EmailsRelationManager;
use App\Filament\Resources\CompanyResource\RelationManagers\NotesRelationManager;
use App\Filament\Resources\CompanyResource\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\CompanyResource\RelationManagers\TasksRelationManager;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Favorite;
use App\Models\Note;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Records\RecordActivity;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\IconPath;
use App\Support\RecentRecords;
use App\Support\Words;
use Filament\Resources\RelationManagers\RelationManager;
use Laravel\Pennant\Feature;
use Relaticle\ActivityLog\Timeline\TimelineEntry;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\ComposeRecordRecipientResolver;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Support\ComposerPageTo;
use Relaticle\Enrichment\AutofillRuns;

/**
 * @phpstan-import-type OpenTask from RecordOverview
 * @phpstan-import-type DrawnEntry from RecordActivity
 */
final readonly class CompanyRecordProps
{
    private const array RELATED = [
        PeopleRelationManager::class => CrmEntity::People,
        TasksRelationManager::class => CrmEntity::Task,
        NotesRelationManager::class => CrmEntity::Note,
    ];

    public function __construct(
        private WorkspaceCustomAttributes $attributes,
        private EmailVisibilityService $visibility,
        private RecordActivity $activity,
        private AutofillRuns $autofill,
        private RelatedTables $relatedTables,
        private RecentRecords $recent,
        private ComposeRecordRecipientResolver $recipients,
        private CompaniesTableProps $tableProps,
    ) {}

    /**
     * Search offers the company again, and a new email starts from it.
     */
    public function arrive(Company $company): void
    {
        $this->recent->remember($company->workspace_id, $company->getMorphClass(), (string) $company->getKey());
        ComposerPageTo::remember($this->recipients->toAddressesFor($company)[0] ?? null, $company);
    }

    /**
     * @return array{id: string, name: string, kind: string, image: ?string, deleted: bool, url: string, phoneLine: ?string}
     */
    public function company(Company $company, Workspace $workspace): array
    {
        $domains = $this->attributes->forEntity($workspace, $company->getMorphClass())
            ->first(static fn (CustomAttribute $attribute): bool => $attribute->code === CompanyField::DOMAINS->value && $attribute->active);

        return [
            'id' => (string) $company->getKey(),
            'name' => $company->name,
            'kind' => CrmEntity::Company->label(),
            'image' => $company->getFilamentAvatarUrl(),
            'deleted' => $company->trashed(),
            'url' => CompanyResource::getUrl('view', [$company]),
            'phoneLine' => $domains instanceof CustomAttribute ? PhoneValue::of($company, $domains) : null,
        ];
    }

    /**
     * @return array<string, bool>
     */
    public function can(User $user, Workspace $workspace, Company $company): array
    {
        return [
            'update' => $user->can('update', $company),
            'delete' => ! $company->trashed() && $user->can('delete', $company),
            'restore' => $company->trashed() && $user->can('restore', $company),
            'createNote' => $user->can('create', Note::class),
            'createTask' => $user->can('create', Task::class),
            'linkMeetings' => $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::RecordsUpdate),
            'autofill' => $user->can('update', $company) && $this->autofill->attributes($workspace, $company->getMorphClass())->isNotEmpty(),
        ];
    }

    /**
     * @return array{settingsUrl: ?string}|null null when this company takes no email
     */
    public function compose(User $user, Workspace $workspace, Company $company): ?array
    {
        if (! Feature::active(EmailIntegration::class) || $this->visibility->hidesRecordMailbox($company)) {
            return null;
        }

        return ['settingsUrl' => ConnectedAccount::hasConnectedFor($user, $workspace) ? null : EmailAccountsPage::getUrl()];
    }

    /**
     * @return array{isStarred: bool, folder: ?string, folders: list<array{id: string, name: string}>}
     */
    public function favorite(User $user, Company $company): array
    {
        $favorite = Favorite::ownedFor($user, $company);
        $folders = Favorite::query()->ownedBy($user, $company->workspace_id)->folders()->orderBy('position')->orderBy('id')->get();

        return [
            'isStarred' => $favorite instanceof Favorite,
            'folder' => $favorite?->parent_id,
            'folders' => array_values($folders->map(static fn (Favorite $folder): array => ['id' => (string) $folder->getKey(), 'name' => (string) $folder->name])->all()),
        ];
    }

    /**
     * @return array<int, class-string<RelationManager>>
     */
    public function managers(Company $company): array
    {
        /** @var list<class-string<RelationManager>> $managers */
        $managers = CompanyResource::getRelations();

        return array_filter($managers, static fn (string $manager): bool => $manager::canViewForRecord($company, ViewCompany::class));
    }

    /**
     * @return list<array{key: string, name: string, label: string, icon: string, badge: ?string, table: array<string, mixed>|null}>
     */
    public function tabs(User $user, Workspace $workspace, Company $company): array
    {
        $managers = $this->managers($company);

        return array_map(fn (int $key, string $manager): array => [
            'key' => (string) $key,
            'name' => $manager::getRelationshipName(),
            'label' => $manager::getTitle($company, ViewCompany::class),
            'icon' => $this->icon($manager::getIcon($company, ViewCompany::class)),
            'badge' => $manager::isBadgeLazyLoaded($company, ViewCompany::class) ? null : $manager::getBadge($company, ViewCompany::class),
            'table' => isset(self::RELATED[$manager]) ? $this->relatedTables->describe($user, $workspace, $company, self::RELATED[$manager]) : null,
        ], array_keys($managers), $managers);
    }

    /**
     * @return array<int, ?string>
     */
    public function lateBadges(Company $company): array
    {
        return collect($this->managers($company))
            ->filter(static fn (string $manager): bool => $manager::isBadgeLazyLoaded($company, ViewCompany::class))
            ->map(static fn (string $manager): ?string => $manager::getBadge($company, ViewCompany::class))
            ->all();
    }

    /**
     * @return array{id: string, title: string, due: ?array{label: string, tone: string}, assignee: ?string, canTick: bool}|null
     */
    public function nextTask(Company $company): ?array
    {
        /** @var OpenTask|null $task */
        $task = RecordOverview::openTasks($company)['items']->first();

        return $task === null ? null : [
            'id' => $task['id'],
            'title' => $task['title'],
            'due' => $task['due'] === null ? null : RecordOverview::due($task['due']),
            'assignee' => $task['assignee']?->name,
            'canTick' => $task['canUpdate'],
        ];
    }

    /**
     * @return list<DrawnEntry>
     */
    public function latestActivity(Company $company): array
    {
        return $this->activity->draw(RecordOverview::latestActivity($company)->whereInstanceOf(TimelineEntry::class));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function related(Company $company): array
    {
        $managers = $this->managers($company);
        $tab = static fn (string $manager): ?array => in_array($manager, $managers, true)
            ? ['key' => (string) array_search($manager, $managers, true), 'manager' => $manager]
            : null;

        $sections = RecordOverview::relatedSections($company, [
            'activity' => null,
            'notes' => $tab(NotesRelationManager::class),
            'tasks' => $tab(TasksRelationManager::class),
            'emails' => $tab(EmailsRelationManager::class),
        ], ViewCompany::class);

        return array_values(array_map(fn (array $section): array => [
            ...$section,
            'emptyIcon' => isset($section['emptyIcon']) ? IconPath::for($section['emptyIcon']) : null,
            'create' => match ($section['create'] ?? null) {
                'createNote' => CrmEntity::Note,
                'createTask' => CrmEntity::Task,
                default => null,
            },
            'items' => array_map(fn (array $item): array => [
                ...$item,
                'icon' => IconPath::for($item['icon']),
                'author' => $this->person($item['author']),
                'assignee' => $this->person($item['assignee']),
                'open' => match ($item['open'][0] ?? null) {
                    RecordOverview::EDIT_NOTE_ACTION => ['entity' => CrmEntity::Note, 'record' => $item['open'][1]['note']],
                    RecordOverview::EDIT_TASK_ACTION => ['entity' => CrmEntity::Task, 'record' => $item['open'][1]['task']],
                    default => null,
                },
            ], $section['items']),
        ], $sections));
    }

    /**
     * @return array<string, mixed>
     */
    public function words(): array
    {
        return [
            'record' => Words::of('filament/record-page'),
            'favorites' => Words::of('favorites.actions'),
            'communication' => __('filament/communication-intelligence.heading'),
            'autofill' => Words::of('enrichment::enrichment.autofill'),
            'confidence' => Words::of('custom-attributes::custom-attributes.confidence'),
            'history' => Words::of('custom-attributes::custom-attributes.history'),
            'value_menu' => Words::of('custom-attributes::custom-attributes.value_menu'),
            'phone' => Words::of('filament/panel.phone'),
            'views' => Words::of('filament/panel.tables.views'),
            'bulk_bar' => Words::of('filament/panel.tables.bulk_bar'),
            'load_failed' => Words::of('filament/panel.tables.load_failed'),
            'emails' => Words::of('filament/pages/email-inbox'),
            'record_emails' => Words::of('filament/pages/record-emails'),
            'access_requests' => Words::of('filament/pages/email-access-requests.actions'),
            'mailbox' => Words::of('filament/pages/email-accounts.not_connected.record'),
            'composer' => Words::of('filament/emails/composer.actions'),
            'meeting' => Words::of('filament/resources/meeting'),
            'meetings' => Words::of('filament/relation-managers/meetings'),
            'ui' => [...$this->tableProps->interfaceStrings(), ...$this->interfaceStrings()],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function interfaceStrings(): array
    {
        return ['records' => CompanyResource::getTitleCasePluralModelLabel(), ...array_map(trans()->string(...), [
            'name' => 'filament/panel.tables.views.name',
            'edit' => 'filament-actions::edit.single.label',
            'actions' => 'filament-actions::group.trigger.label',
            'delete_record' => 'filament/panel.actions.delete_record',
            'restore' => 'filament-actions::restore.single.label',
            'restore_title' => 'filament-actions::restore.single.modal.heading',
            'delete_title' => 'filament-actions::delete.single.modal.heading',
            'compose' => 'filament/concerns/email-compose.actions.compose_email.label',
            'autofill' => 'enrichment::enrichment.autofill.run',
            'expand' => 'filament::components/section.actions.expand.label',
            'collapse' => 'filament::components/section.actions.collapse.label',
            'tabs' => 'filament::components/tabs.label',
            'view' => 'filament-actions::view.single.label',
            'attach' => 'filament-actions::attach.single.label',
            'attach_another' => 'filament-actions::attach.single.modal.actions.attach_another.label',
            'attach_record' => 'filament-actions::attach.single.modal.fields.record_id.label',
            'attach_choose' => 'filament-forms::components.select.placeholder',
            'detach' => 'filament-actions::detach.single.label',
            'detach_title' => 'filament-actions::detach.single.modal.heading',
            'detach_selected' => 'filament-actions::detach.multiple.label',
            'delete_selected' => 'filament-actions::delete.multiple.label',
            'search' => 'filament-tables::table.fields.search.label',
            'filter' => 'filament-tables::table.actions.filter.label',
            'all' => 'filament::components/pagination.fields.records_per_page.options.all',
            'select_all' => 'filament-tables::table.selection_indicator.actions.select_all.label',
            'deselect_all' => 'filament-tables::table.selection_indicator.actions.deselect_all.label',
            'copy_task_url' => 'filament/resources/task.actions.copy_url',
            'copy_task_id' => 'filament/resources/task.actions.copy_id',
            'complete_task' => 'filament/pages/dashboard.tasks.complete',
            'task_completed' => 'filament/pages/dashboard.tasks.completed',
            'undo' => 'filament/pages/boards.view_settings.undo',
            'no_activity' => 'activity-log::messages.empty_state',
            'more_activity' => 'activity-log::messages.scroll_to_load_more',
            'show_full' => 'workspaces.activity.full_change.show',
            'hide_full' => 'workspaces.activity.full_change.hide',
            'before' => 'workspaces.activity.full_change.before',
            'after' => 'workspaces.activity.full_change.after',
        ]), 'no_meetings' => __('filament-tables::table.empty.heading', ['model' => __('filament/relation-managers/meetings.plural_label')])];
    }

    private function icon(mixed $icon): string
    {
        return IconPath::for(is_string($icon) ? $icon : CrmEntity::Company->icon());
    }

    /**
     * @return array{name: string, image: ?string}|null
     */
    private function person(?User $user): ?array
    {
        return $user instanceof User ? ['name' => $user->name, 'image' => $user->getFilamentAvatarUrl()] : null;
    }
}
