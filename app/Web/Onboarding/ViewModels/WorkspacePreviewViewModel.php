<?php

declare(strict_types=1);

namespace App\Web\Onboarding\ViewModels;

use App\Models\User;
use App\Models\Workspace;
use App\Web\Onboarding\Presenters\CrmPreview;
use Illuminate\Contracts\Support\Arrayable;

/**
 * What the form of a new workspace shows for the names typed so far.
 *
 * @implements Arrayable<string, string>
 */
final readonly class WorkspacePreviewViewModel implements Arrayable
{
    public function __construct(private User $user, private string $name, private string $userName) {}

    /**
     * @return array{handle: string, workspaceAvatarUrl: string, userAvatarUrl: string, greeting: string}
     */
    public function toArray(): array
    {
        return [
            'handle' => Workspace::availableSlugFor($this->name),
            ...CrmPreview::names(
                $this->user,
                $this->name ?: __('filament/pages/workspaces.create_workspace.preview.company_placeholder'),
                $this->userName ?: $this->user->name,
            ),
        ];
    }
}
