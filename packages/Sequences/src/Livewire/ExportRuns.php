<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\ExportAction;
use Filament\Facades\Filament;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Size;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Relaticle\Sequences\Filament\Exports\RunExporter;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\SequenceReportQuery;

final class ExportRuns extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Locked]
    public string $sequenceId;

    /** @var array<string, string> the filters and the search of the Recipients list beside the button */
    #[Reactive]
    public array $filters = [];

    #[Reactive]
    public string $search = '';

    public function exportAction(): ExportAction
    {
        return ExportAction::make()
            ->label(__('sequences::insights.export'))
            ->modalHeading(__('sequences::insights.export_heading'))
            ->exporter(RunExporter::class)
            ->color('gray')
            ->size(Size::Small)
            ->authorize(function (): bool {
                $user = $this->user();

                return $user->hasWorkspaceCapability($user->currentWorkspace->id, WorkspaceCapability::DataExport);
            })
            ->modifyQueryUsing(fn (SequenceReportQuery $reports): Builder => RunExporter::modifyQuery($reports->listed($this->user(), $this->sequenceId, $this->filters, $this->search)));
    }

    public function render(): View
    {
        return view('sequences::livewire.export-runs');
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant())
            && $user->can('view', Sequence::query()->findOrFail($this->sequenceId)), 403);

        return $user;
    }
}
