<?php

declare(strict_types=1);

namespace App\Actions\Views;

use App\Models\Favorite;
use App\Models\SavedView;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class DeleteSavedView
{
    public function execute(User $user, SavedView $view): bool
    {
        abort_unless($user->can('delete', $view), 403);

        return DB::transaction(function () use ($view): bool {
            Favorite::query()->withoutGlobalScopes()->forRecord($view)->delete();

            return SavedView::query()
                ->withoutGlobalScope(WorkspaceScope::class)
                ->whereKey($view->getKey())
                ->delete() === 1;
        });
    }
}
