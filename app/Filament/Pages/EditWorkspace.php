<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use App\Livewire\App\Workspaces\DeleteWorkspace;
use App\Livewire\App\Workspaces\LeaveWorkspace;
use App\Livewire\App\Workspaces\UpdateWorkspaceLogo;
use App\Livewire\App\Workspaces\UpdateWorkspaceName;
use App\Livewire\App\Workspaces\WorkspaceAssistantSettings;
use App\Models\Workspace;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

final class EditWorkspace extends EditTenantProfile
{
    use HasWorkspaceSettingsNavigation;

    protected string $view = 'filament.pages.edit-workspace';

    protected static ?string $slug = 'workspace';

    protected static ?int $navigationSort = 2;

    public function form(Schema $schema): Schema
    {
        /** @var Workspace $tenant */
        $tenant = $this->tenant;

        $canManage = Gate::check('update', $tenant);

        return $schema->components([
            Livewire::make(UpdateWorkspaceName::class)
                ->visible($canManage)
                ->data(['workspace' => $tenant]),
            Livewire::make(UpdateWorkspaceLogo::class)
                ->visible($canManage)
                ->data(['workspace' => $tenant]),
            Livewire::make(WorkspaceAssistantSettings::class)
                ->visible($canManage)
                ->data(['workspace' => $tenant]),
            Livewire::make(DeleteWorkspace::class)
                ->visible(fn (): bool => $tenant->isPersonalWorkspace() === false)
                ->data(['workspace' => $tenant]),
            Livewire::make(LeaveWorkspace::class)
                ->data(['workspace' => $tenant]),
        ]);
    }

    // Every member opens General, where Leave sits. Only managers see the editing
    // sections, and each of their actions authorizes `update` again on save.
    public static function canView(Model $tenant): bool
    {
        return auth()->user()?->can('view', $tenant) === true;
    }

    public static function getLabel(): string
    {
        return __('workspaces.edit_workspace');
    }
}
