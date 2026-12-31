<?php

declare(strict_types=1);

namespace App\Web\Home\Controllers;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

/**
 * The address of the app itself. It leads to the workspace the member used last.
 */
final readonly class EntranceController
{
    public function __invoke(#[CurrentUser] User $user): RedirectResponse
    {
        $workspace = $user->workspaceToOpen();

        return $workspace instanceof Workspace ? to_route('app.home', $workspace) : to_route('app.new');
    }
}
