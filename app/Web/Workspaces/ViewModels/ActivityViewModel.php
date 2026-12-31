<?php

declare(strict_types=1);

namespace App\Web\Workspaces\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Domain\Workspaces\Queries\AuditTrailQuery;
use App\Domain\Workspaces\Support\AuditedRecords;
use App\Domain\Workspaces\Support\AuditLabels;
use App\Enums\CreationSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLog\ActivityValue;
use App\Support\PageLinks;
use App\Support\Words;
use App\Web\Settings\Presenters\ListWords;
use App\Web\Settings\Presenters\SettingsMenu;
use App\Web\Workspaces\Presenters\ActivityRow;
use App\Web\Workspaces\Requests\ActivityRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class ActivityViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private ActivityRequest $request,
        private SettingsMenu $menu,
        private AuditTrailQuery $trail,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $part = $this->request->part();

        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'asked' => [
                'search' => $part->search,
                'perPage' => $part->perPage,
                'sort' => $this->request->sort(),
                'filters' => $this->request->asked(),
            ],
            'sizes' => ActivityRequest::PAGE_SIZES,
            'list' => $this->rows(...),
            'choices' => fn (): array => [
                'event' => $this->options(AuditLabels::events()),
                'type' => $this->options(AuditLabels::types()),
                'causer' => $this->options($this->workspace->allUsers()->sortBy('name')->pluck('name', 'id')->all()),
                'source' => $this->options(array_column(array_map(static fn (CreationSource $source): array => [$source->value, $source->getLabel()], CreationSource::cases()), 1, 0)),
            ],
            'strings' => fn (): array => [
                ...ListWords::all(),
                'title' => __('workspaces.tabs.activity'),
                'activity' => Words::of('workspaces.activity'),
                'form' => ['clear' => __('custom-attributes::custom-attributes.values.clear_selection'), 'no_results' => __('filament-forms::components.select.no_search_results_message')],
                'none' => ActivityValue::EMPTY,
                'more' => __('filament-tables::table.columns.text.more_list_items'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rows(): array
    {
        $zone = $this->user->effectiveTimezone();
        $part = $this->request->part();
        $page = $this->trail->paginate($this->workspace, $this->request->toFilters($zone), $part->page, $part->perPage);
        $row = new ActivityRow($this->workspace, AuditedRecords::of($page->items()), $zone);

        return ['data' => array_map($row->of(...), $page->items()), ...PageLinks::of($page)];
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{id: string, label: string}>
     */
    private function options(array $labels): array
    {
        return array_map(static fn (string $id, string $label): array => ['id' => $id, 'label' => $label], array_keys($labels), array_values($labels));
    }
}
