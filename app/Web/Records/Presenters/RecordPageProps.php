<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Enums\CrmEntity;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Favorite;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\CustomAttributes\PhoneValue;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Enums\RecordTab;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\ActivityLog\Timeline\TimelineEntry;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\ComposeRecordRecipientResolver;
use Relaticle\EmailIntegration\Services\EmailPresenter;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\Enrichment\AutofillRuns;

/**
 * @phpstan-import-type OpenTask from RecordSummary
 * @phpstan-import-type DrawnEntry from RecordActivity
 */
final readonly class RecordPageProps
{
    public function __construct(
        private WorkspaceCustomAttributes $attributes,
        private EmailVisibilityService $visibility,
        private RecordActivity $activity,
        private AutofillRuns $autofill,
        private RelatedTables $relatedTables,
        private ComposeRecordRecipientResolver $recipients,
        private RecordTableProps $tableProps,
        private RecordTabs $tabs,
        private RecordSummary $summary,
        private CanonicalRecordUrl $urls,
        private EmailPresenter $emails,
        private RecordForm $form,
        private CountryPhoneService $phones,
    ) {}

    /**
     * What a new email on this page starts with.
     *
     * @return array{to: list<string>, linkRecordType: class-string<Company|People|Opportunity>, linkRecordId: string}
     */
    public function emailStart(Company|People|Opportunity $record): array
    {
        return [
            'to' => $this->recipients->toAddressesFor($record),
            'linkRecordType' => $record::class,
            'linkRecordId' => (string) $record->getKey(),
        ];
    }

    /**
     * @return array{id: string, entity: CrmEntity, name: string, kind: string, shape: string, image: ?string, deleted: bool, url: string, phoneLine: ?string, call: ?string}
     */
    public function record(RecordPage $records, Company|People|Opportunity $record, Workspace $workspace): array
    {
        $number = Str::before((string) $this->fact($record, $workspace, $records->phoneNumber()), ',');

        return [
            'id' => (string) $record->getKey(),
            'entity' => $records->entity(),
            'name' => $record->name,
            'kind' => $records->entity()->label(),
            'shape' => $records->shape(),
            'image' => $record instanceof HasAvatar ? $record->getFilamentAvatarUrl() : null,
            'deleted' => $record->trashed(),
            'url' => $this->urls->build($records->entity(), (string) $record->getKey(), $workspace),
            'phoneLine' => implode(' · ', array_filter(array_map(fn (string $name): ?string => $this->fact($record, $workspace, $name), $records->phoneLine()))) ?: null,
            'call' => $number === '' ? null : 'tel:'.$this->phones->dialNumber($number),
        ];
    }

    /**
     * The value of a column in one short line.
     */
    private function fact(Company|People|Opportunity $record, Workspace $workspace, ?string $name): ?string
    {
        if ($name === null || ! Str::startsWith($name, 'custom_attributes.')) {
            return $name === null ? null : data_get($record, $name);
        }

        $attribute = $this->attributes->forEntity($workspace, $record->getMorphClass())
            ->first(static fn (CustomAttribute $attribute): bool => $attribute->getFieldName() === $name && $attribute->active);

        return $attribute instanceof CustomAttribute ? PhoneValue::of($record, $attribute) : null;
    }

    /**
     * @return array<string, bool>
     */
    public function can(User $user, Workspace $workspace, Company|People|Opportunity $record): array
    {
        $canUpdate = ! $record->trashed() && $user->can('update', $record);

        return [
            'update' => $canUpdate,
            'delete' => ! $record->trashed() && $user->can('delete', $record),
            'restore' => $record->trashed() && $user->can('restore', $record),
            'createNote' => $user->can('create', Note::class),
            'createTask' => $user->can('create', Task::class),
            'linkMeetings' => $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::RecordsUpdate),
            'autofill' => $canUpdate && $this->autofill->attributes($workspace, $record->getMorphClass())->isNotEmpty(),
        ];
    }

    /**
     * Why the member may only read this record, or null when they may edit it.
     */
    public function lock(User $user, Company|People|Opportunity $record): ?string
    {
        if ($record->trashed()) {
            return __('filament/record-page.inline_edit.deleted');
        }

        return Gate::forUser($user)->inspect('update', $record)->message();
    }

    /**
     * @return array{settingsUrl: ?string}|null null when this record takes no email
     */
    public function compose(User $user, Workspace $workspace, Company|People|Opportunity $record): ?array
    {
        if (! Feature::active(EmailIntegration::class) || $this->visibility->hidesRecordMailbox($record)) {
            return null;
        }

        return ['settingsUrl' => ConnectedAccount::hasConnectedFor($user, $workspace) ? null : route('app.workspace.email')];
    }

    /**
     * @return array{isStarred: bool, folder: ?string, folders: list<array{id: string, name: string}>}
     */
    public function favorite(User $user, Company|People|Opportunity $record): array
    {
        $favorite = Favorite::ownedFor($user, $record);
        $folders = Favorite::query()->ownedBy($user, $record->workspace_id)->folders()->orderBy('position')->orderBy('id')->get();

        return [
            'isStarred' => $favorite instanceof Favorite,
            'folder' => $favorite?->parent_id,
            'folders' => array_values($folders->map(static fn (Favorite $folder): array => ['id' => (string) $folder->getKey(), 'name' => (string) $folder->name])->all()),
        ];
    }

    /**
     * @return list<array{key: string, name: string, label: string, icon: string, badge: ?string, table: array<string, mixed>|null}>
     */
    public function tabs(RecordPage $records, User $user, Workspace $workspace, Company|People|Opportunity $record): array
    {
        $tabs = $this->tabs->open($records, $user);

        return array_map(fn (int $key, RecordTab $tab): array => [
            'key' => (string) $key,
            'name' => $tab->value,
            'label' => $tab->label(),
            'icon' => IconPath::for($tab->icon()),
            'badge' => $tab === RecordTab::Emails ? null : $this->tabs->badge($user, $record, $tab),
            'table' => $tab->entity() instanceof CrmEntity ? $this->relatedTables->describe($records, $user, $workspace, $record, $tab->entity()) : null,
        ], array_keys($tabs), $tabs);
    }

    /**
     * Counting the emails a member may see is slow, so that number arrives after the page.
     *
     * @return array<int, ?string>
     */
    public function lateBadges(RecordPage $records, User $user, Company|People|Opportunity $record): array
    {
        return collect($this->tabs->open($records, $user))
            ->filter(static fn (RecordTab $tab): bool => $tab === RecordTab::Emails)
            ->map(fn (RecordTab $tab): ?string => $this->tabs->badge($user, $record, $tab))
            ->all();
    }

    /**
     * @return array{id: string, title: string, due: ?array{label: string, tone: string}, assignee: ?string, canTick: bool}|null
     */
    public function nextTask(Company|People|Opportunity $record, string $zone): ?array
    {
        /** @var OpenTask|null $task */
        $task = $this->summary->openTasks($record)['items']->first();

        return $task === null ? null : [
            'id' => $task['id'],
            'title' => $task['title'],
            'due' => $task['due'] === null ? null : $this->summary->due($task['due'], $zone),
            'assignee' => $task['assignee']?->name,
            'canTick' => $task['canUpdate'],
        ];
    }

    /**
     * @return list<DrawnEntry>
     */
    public function latestActivity(Company|People|Opportunity $record): array
    {
        return $this->activity->draw($this->summary->latestActivity($record)->whereInstanceOf(TimelineEntry::class));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function related(RecordPage $records, User $user, Company|People|Opportunity $record, string $zone): array
    {
        $tabs = collect($this->tabs->open($records, $user))
            ->filter(static fn (RecordTab $tab): bool => in_array($tab, [RecordTab::Notes, RecordTab::Tasks, RecordTab::Emails], true))
            ->mapWithKeys(fn (RecordTab $tab, int $key): array => [$tab->value => ['key' => (string) $key, 'count' => $this->tabs->badge($user, $record, $tab)]])
            ->all();

        return array_values(array_map(fn (array $section): array => [
            ...$section,
            'emptyIcon' => isset($section['emptyIcon']) ? IconPath::for($section['emptyIcon']) : null,
            'create' => $section['create'] ?? null,
            'items' => array_map(fn (array $item): array => [
                ...$item,
                'icon' => IconPath::for($item['icon']),
                'author' => $this->person($item['author']),
                'assignee' => $this->person($item['assignee']),
                'open' => $item['open'] ?? null,
            ], $section['items']),
        ], $this->summary->sections($record, $tabs, $zone)));
    }

    /**
     * @return array<string, mixed>
     */
    public function words(RecordPage $records): array
    {
        return [
            'record' => Words::of('filament/record-page'),
            'move_to' => Words::of('filament/pages/boards.move_to'),
            'favorites' => Words::of('favorites.actions'),
            'communication' => __('filament/communication-intelligence.heading'),
            'autofill' => Words::of('enrichment::enrichment.autofill'),
            'confidence' => Words::of('custom-attributes::custom-attributes.confidence'),
            'history' => Words::of('custom-attributes::custom-attributes.history'),
            'value_menu' => Words::of('custom-attributes::custom-attributes.value_menu'),
            'phone' => Words::of('filament/panel.phone'),
            'views' => Words::of('filament/panel.tables.views'),
            'bulk_bar' => Words::of('filament/panel.tables.bulk_bar'),
            ...$this->emails->words(),
            'mailbox' => Words::of('filament/pages/email-accounts.not_connected.record'),
            'meeting' => Words::of('filament/resources/meeting'),
            'meetings' => Words::of('filament/relation-managers/meetings'),
            'form' => $this->form->interfaceStrings(),
            'ui' => [...$this->tableProps->interfaceStrings($records->entity()), ...$this->interfaceStrings($records)],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function interfaceStrings(RecordPage $records): array
    {
        return [...array_map(trans()->string(...), [
            'records' => "{$records->entity()->words()}.navigation_label",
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
            'no_activity' => 'activity-log::messages.empty_state',
            'more_activity' => 'activity-log::messages.scroll_to_load_more',
            'show_full' => 'workspaces.activity.full_change.show',
            'hide_full' => 'workspaces.activity.full_change.hide',
            'before' => 'workspaces.activity.full_change.before',
            'after' => 'workspaces.activity.full_change.after',
        ]),
            'attach_required' => __('validation.required', ['attribute' => Str::lcfirst(__('filament-actions::attach.single.modal.fields.record_id.label'))]),
            'no_meetings' => __('filament-tables::table.empty.heading', ['model' => __('filament/relation-managers/meetings.plural_label')]),
        ];
    }

    /**
     * @return array{name: string, image: ?string}|null
     */
    private function person(?User $user): ?array
    {
        return $user instanceof User ? ['name' => $user->name, 'image' => $user->getFilamentAvatarUrl()] : null;
    }
}
