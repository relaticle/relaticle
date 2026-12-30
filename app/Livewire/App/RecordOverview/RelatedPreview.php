<?php

declare(strict_types=1);

namespace App\Livewire\App\RecordOverview;

use App\Filament\Components\Infolists\RecordOverview;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Web\Records\Presenters\RecordSummary;
use Filament\Resources\Pages\Page;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @phpstan-import-type OverviewTabs from RecordOverview
 */
#[Lazy(bundle: true)]
final class RelatedPreview extends Component
{
    #[Locked]
    public Company|People|Opportunity $record;

    /** @var OverviewTabs */
    #[Locked]
    public array $tabs = [];

    /** @var class-string<Page> */
    #[Locked]
    public string $pageClass;

    /**
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        return [RecordOverview::REFRESH_EVENT => '$refresh'];
    }

    /**
     * @param  array{tabs?: OverviewTabs, record?: Company|People|Opportunity}  $params
     */
    public function placeholder(array $params = []): string
    {
        return view('filament.app.record-overview-related', [
            'sections' => RecordOverview::loadingSections($params['tabs'] ?? [], ! ($params['record'] ?? null) instanceof Opportunity),
        ])->render();
    }

    public function render(RecordSummary $summary): View
    {
        $tabs = array_map(fn (?array $tab): ?array => $tab === null ? null : [
            'key' => $tab['key'],
            'count' => $tab['manager']::getBadge($this->record, $this->pageClass),
        ], Arr::only($this->tabs, ['notes', 'tasks', 'emails']));

        return view('filament.app.record-overview-related', [
            'sections' => $summary->sections($this->record, $tabs, FilamentTimezone::get()),
        ]);
    }
}
