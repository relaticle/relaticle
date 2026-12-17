<?php

declare(strict_types=1);

namespace App\Livewire\App\RecordOverview;

use App\Filament\Components\Infolists\RecordOverview;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use Filament\Resources\Pages\Page;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Lazy(bundle: true)]
final class RelatedPreview extends Component
{
    #[Locked]
    public Company|People|Opportunity $record;

    /** @var array<'activity'|'notes'|'tasks'|'emails', array{key: string, manager: class-string<RelationManager>}|null> */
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
     * @param  array{tabs?: array<'activity'|'notes'|'tasks'|'emails', array{key: string, manager: class-string<RelationManager>}|null>}  $params
     */
    public function placeholder(array $params = []): string
    {
        return view('filament.app.record-overview-related', [
            'sections' => RecordOverview::loadingSections($params['tabs'] ?? []),
        ])->render();
    }

    public function render(): View
    {
        return view('filament.app.record-overview-related', [
            'sections' => RecordOverview::relatedSections($this->record, $this->tabs, $this->pageClass),
        ]);
    }
}
