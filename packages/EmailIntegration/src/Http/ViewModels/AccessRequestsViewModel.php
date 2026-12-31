<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\EmailIntegration\Data\AccessRequestListState;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccessRequestsPage;
use Relaticle\EmailIntegration\Http\Presenters\AccessRequestRows;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;

final readonly class AccessRequestsViewModel implements ProvidesInertiaProperties
{
    public function __construct(private User $user, private Workspace $workspace, private AccessRequestListState $state, private EmailSettingsFrame $frame, private AccessRequestRows $rows) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            ...$this->frame->of($context->request),
            'url' => EmailAccessRequestsPage::getUrl(),
            'asked' => [
                'isSent' => $this->state->isSent,
                'search' => $this->state->search,
                'status' => $this->state->status,
                'sort' => $this->state->sort === null ? null : ['column' => 'created_at', 'direction' => $this->state->sort],
                'perPage' => $this->state->perPage,
            ],
            // One request a notification leads to stands alone, without the tools of the list.
            'allSentUrl' => $this->state->only === null ? null : EmailAccessRequestsPage::sentUrl($this->workspace),
            'sizes' => RecordTable::PAGE_SIZES,
            'statuses' => fn (): array => array_map(static fn (EmailAccessRequestStatus $status): array => ['id' => $status->value, 'label' => $status->getLabel()], EmailAccessRequestStatus::cases()),
            'list' => fn (): array => $this->rows->of($this->user, $this->state),
            'strings' => $this->strings(...),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        $words = $this->frame->words();

        return [
            ...$words,
            'requests' => Words::of('filament/pages/email-access-requests'),
            'retry' => __('filament/notifications/email-access-responded.retry'),
            'no_results' => __('filament/pages/email-inbox.list_empty.no_results'),
            'clear_search' => __('filament/pages/email-inbox.search.clear'),
            'load_failed' => Words::of('filament/panel.tables.load_failed'),
            'filtering' => [
                'search' => Words::of('filament-tables::table.fields.search'),
                'filters' => Words::of('filament-tables::table.filters'),
                'open' => __('filament-tables::table.actions.filter.label'),
            ],
            'ui' => [
                ...$words['ui'],
                ...array_map(trans()->string(...), [
                    'actions' => 'filament-actions::group.trigger.label',
                    'go_to_page' => 'filament::components/pagination.actions.go_to_page.label',
                    'next' => 'filament::components/pagination.actions.next.label',
                    'pagination' => 'filament::components/pagination.label',
                    'per_page' => 'filament::components/pagination.fields.records_per_page.label',
                    'previous' => 'filament::components/pagination.actions.previous.label',
                    'search' => 'filament-tables::table.fields.search.label',
                ]),
            ],
        ];
    }
}
