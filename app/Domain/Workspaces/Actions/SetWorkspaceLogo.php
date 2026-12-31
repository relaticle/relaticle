<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Actions;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class SetWorkspaceLogo
{
    /** Without a logo the workspace shows its initials. */
    public function execute(User $user, Workspace $workspace, ?UploadedFile $logo): void
    {
        Gate::forUser($user)->authorize('update', $workspace);

        if (! $logo instanceof UploadedFile) {
            $workspace->clearMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);

            return;
        }

        $workspace->addMedia($logo)->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);
    }
}
