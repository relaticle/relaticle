<?php

declare(strict_types=1);

namespace App\Livewire\App\Workspaces;

use App\Filament\Actions\LeaveWorkspaceAction;
use App\Livewire\BaseLivewireComponent;
use App\Models\Workspace;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\View\View;
use Livewire\Attributes\Locked;

final class LeaveWorkspace extends BaseLivewireComponent
{
    #[Locked]
    public Workspace $workspace;

    public function mount(Workspace $workspace): void
    {
        $this->workspace = $workspace;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make(__('workspaces.sections.leave_workspace.title'))
                    ->description(__('workspaces.sections.leave_workspace.description'))
                    ->aside()
                    ->visible(fn (): bool => $this->authUser()->canLeaveWorkspace($this->workspace))
                    ->schema([
                        Actions::make([
                            LeaveWorkspaceAction::make()
                                ->label(__('workspaces.actions.leave_this_workspace')),
                        ]),
                    ]),
            ]);
    }

    public function render(): View
    {
        return view('livewire.app.workspaces.leave-workspace');
    }
}
