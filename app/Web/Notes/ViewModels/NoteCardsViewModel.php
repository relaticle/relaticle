<?php

declare(strict_types=1);

namespace App\Web\Notes\ViewModels;

use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Data\RecordViews;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Web\Frame\Support\SlowProp;
use App\Web\Notes\Presenters\NoteCards;
use App\Web\Notes\Support\RequestedNotes;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCollectionProps;
use App\Web\Records\Presenters\RecordTableProps;
use App\Web\Records\Presenters\RecordViewEntries;
use Illuminate\Support\Arr;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class NoteCardsViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        private User $user,
        private Workspace $workspace,
        private OpenedTable $opened,
        private string $search,
        private int $page,
        private NoteCards $cards,
        private RecordTableProps $table,
        private RecordCollectionProps $collection,
        private RecordViewEntries $views,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $filters = $this->opened->state->filters;

        return [
            ...$this->collection->of(RecordPage::Notes, $this->user, $this->workspace),
            // A card shows no columns, so nothing on this page makes a new one.
            'attributeTypes' => [],
            'fields' => [],
            'groups' => [],
            'bulk' => [],
            'table' => fn (): array => $this->table->table(CrmEntity::Note, $this->user, $this->workspace, $this->opened),
            'views' => fn (): array => $this->views->of(CrmEntity::Note, $this->workspace, $this->opened->views, RecordViews::CARDS, $this->user->effectiveTimezone()),
            'search' => $this->search,
            'sources' => array_map(static fn (CreationSource $source): array => ['id' => $source->value, 'label' => $source->getLabel()], CreationSource::recordSources()),
            'sizes' => RequestedNotes::PAGE_SIZES,
            // Without its own filters an export would take the ones the member left on the list.
            'exportQuery' => Arr::query(['filters' => $filters, 'sort' => 'created_at:desc']),
            'cards' => SlowProp::of($context, fn (): array => $this->cards->of($this->user, $this->workspace, $this->opened, $this->page)),
            'strings' => $this->strings(...),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        return [
            ...$this->collection->strings(RecordPage::Notes),
            'cards' => [
                'search' => Words::of('filament-tables::table.fields.search'),
                'filters' => Words::of('filament-tables::table.filters'),
                'open_filters' => __('filament-tables::table.actions.filter.label'),
            ],
        ];
    }
}
