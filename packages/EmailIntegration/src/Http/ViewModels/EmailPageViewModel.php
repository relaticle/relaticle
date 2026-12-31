<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Domain\Records\Support\RecordTable;
use App\Enums\PhoneTab;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Support\Words;
use Inertia\Inertia;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\EmailIntegration\Data\EmailListState;
use Relaticle\EmailIntegration\Enums\EmailPageTab;
use Relaticle\EmailIntegration\Enums\OutboxTab;
use Relaticle\EmailIntegration\Filament\Pages\EmailInboxPage;
use Relaticle\EmailIntegration\Http\Presenters\EmailListRows;
use Relaticle\EmailIntegration\Http\Requests\EmailPageRequest;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;
use Relaticle\EmailIntegration\Queries\EmailTemplatesQuery;
use Relaticle\EmailIntegration\Services\ComposerClient;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;
use Relaticle\EmailIntegration\Services\MailboxLinks;

final readonly class EmailPageViewModel implements ProvidesInertiaProperties
{
    /** A badge has room for two figures. */
    private const int MOST_COUNTED = 99;

    public function __construct(
        private User $user,
        private Workspace $workspace,
        private EmailPageTab $tab,
        private EmailListState $state,
        private EmailListRows $rows,
        private ComposedEmailsQuery $emails,
        private EmailTemplatesQuery $templates,
        private MailboxLinks $links,
        private ComposerClient $composer,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $url = EmailInboxPage::getUrl();
        $page = ['icon' => IconPath::for('lucide-mail'), 'urls' => ['page' => $url, 'back' => PhoneTab::Records->url()], 'strings' => $this->strings(...)];

        if (! ConnectedAccount::hasConnectedFor($this->user, $this->workspace)) {
            return [...$page, 'connect' => $this->links->of($this->workspace, $url)];
        }

        return [
            ...$page,
            'connect' => null,
            'tabs' => $this->tabs(...),
            'asked' => [
                'tab' => $this->tab,
                'search' => $this->state->search,
                'sort' => $this->state->sort,
                'status' => $this->state->status,
                'perPage' => $this->state->perPage,
            ],
            'sizes' => EmailPageRequest::PAGE_SIZES,
            'statuses' => array_map(static fn (OutboxTab $status): array => ['id' => $status->value, 'label' => $status->getLabel()], OutboxTab::cases()),
            'variables' => EmailTemplateRenderService::MERGE_TAGS,
            'list' => fn (): array => $this->rows->of($this->user, $this->tab, $this->state),
            'ids' => Inertia::optional($this->ids(...)),
        ];
    }

    /**
     * @return list<array{name: EmailPageTab, label: string, select: string, icon: string, count: string}>
     */
    private function tabs(): array
    {
        return array_map(function (EmailPageTab $tab): array {
            $count = match ($tab) {
                EmailPageTab::DRAFTS => $this->emails->countDrafts($this->user),
                EmailPageTab::OUTBOX => $this->emails->countWaiting($this->user),
                EmailPageTab::TEMPLATES => $this->templates->count($this->user),
            };

            return [
                'name' => $tab,
                'label' => $tab->getLabel(),
                'select' => $tab->selectLabel(),
                'icon' => IconPath::for($tab->getIcon()),
                'count' => $count > self::MOST_COUNTED ? self::MOST_COUNTED.'+' : (string) $count,
            ];
        }, EmailPageTab::cases());
    }

    /**
     * Every row "Select all" ticks, also those of the pages the member did not open.
     *
     * @return list<string>
     */
    private function ids(): array
    {
        return match ($this->tab) {
            EmailPageTab::DRAFTS => $this->emails->draftIds($this->user, $this->state, RecordTable::MAX_SELECTED),
            EmailPageTab::OUTBOX => $this->emails->outboxIds($this->user, $this->state, RecordTable::MAX_SELECTED),
            EmailPageTab::TEMPLATES => $this->templates->ids($this->user, $this->state, RecordTable::MAX_SELECTED),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        return [
            'emails' => Words::of('filament/pages/email-inbox'),
            'outbox' => Words::of('filament/pages/email-outbox'),
            'template' => Words::of('filament/resources/email-template'),
            'mailbox' => Words::of('filament/pages/email-accounts.not_connected.inbox'),
            'compose' => Words::of('filament/concerns/email-compose.actions.compose'),
            'phone' => Words::of('filament/panel.phone'),
            'views' => ['back' => __('filament/panel.tables.views.back')],
            'bulk_bar' => Words::of('filament/panel.tables.bulk_bar'),
            'load_failed' => Words::of('filament/panel.tables.load_failed'),
            'filtering' => [
                'search' => Words::of('filament-tables::table.fields.search'),
                'filters' => Words::of('filament-tables::table.filters'),
                'open' => __('filament-tables::table.actions.filter.label'),
            ],
            'form' => [...$this->composer->textWords(), 'clear' => __('custom-attributes::custom-attributes.values.clear_selection')],
            'ui' => $this->interfaceStrings(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function interfaceStrings(): array
    {
        return array_map(trans()->string(...), [
            'actions' => 'filament-actions::group.trigger.label',
            'are_you_sure' => 'filament-actions::modal.confirmation',
            'cancel' => 'filament-actions::modal.actions.cancel.label',
            'close' => 'filament::components/modal.actions.close.label',
            'confirm' => 'filament-actions::modal.actions.confirm.label',
            'create' => 'filament-actions::create.single.modal.actions.create.label',
            'create_another' => 'filament-actions::create.single.modal.actions.create_another.label',
            'delete' => 'filament-actions::delete.single.modal.actions.delete.label',
            'delete_selected' => 'filament-actions::delete.multiple.label',
            'delete_title' => 'filament-actions::delete.single.modal.heading',
            'deselect_all' => 'filament-tables::table.selection_indicator.actions.deselect_all.label',
            'go_to_page' => 'filament::components/pagination.actions.go_to_page.label',
            'name' => 'filament/panel.tables.views.name',
            'next' => 'filament::components/pagination.actions.next.label',
            'no' => 'filament-infolists::components.entries.icon.false',
            'pagination' => 'filament::components/pagination.label',
            'per_page' => 'filament::components/pagination.fields.records_per_page.label',
            'previous' => 'filament::components/pagination.actions.previous.label',
            'save' => 'filament-actions::edit.single.modal.actions.save.label',
            'search' => 'filament-tables::table.fields.search.label',
            'select_all' => 'filament-tables::table.selection_indicator.actions.select_all.label',
            'select_page' => 'filament-tables::table.fields.bulk_select_page.label',
            'select_record' => 'filament-tables::table.fields.bulk_select_record.label',
            'yes' => 'filament-infolists::components.entries.icon.true',
        ]);
    }
}
