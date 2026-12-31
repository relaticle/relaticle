<?php

declare(strict_types=1);

namespace App\Livewire\App\RecordOverview;

use App\Filament\Components\Infolists\RecordOverview;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Web\Records\Presenters\RecordSummary;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Relaticle\ActivityLog\Renderers\RendererRegistry;

#[Lazy(bundle: true)]
final class ActivityPreview extends Component
{
    #[Locked]
    public Company|People|Opportunity $record;

    /**
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        return [RecordOverview::REFRESH_EVENT => '$refresh'];
    }

    public function placeholder(): string
    {
        return view('filament.app.record-overview-skeleton', ['rows' => 3])->render();
    }

    public function render(): View
    {
        return view('livewire.app.record-overview.activity-preview', [
            'entries' => resolve(RecordSummary::class)->latestActivity($this->record),
            'registry' => resolve(RendererRegistry::class),
        ]);
    }
}
