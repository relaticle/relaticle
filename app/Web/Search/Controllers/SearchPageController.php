<?php

declare(strict_types=1);

namespace App\Web\Search\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Search\Presenters\RecordRows;
use App\Web\Search\ViewModels\SearchPageViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class SearchPageController
{
    public function show(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordRows $rows): Response
    {
        return Inertia::render('Search/Show', new SearchPageViewModel(
            $user,
            $workspace,
            $request->string('q')->trim()->limit(SearchPageViewModel::LONGEST_QUERY, '')->toString(),
            $rows,
        ));
    }
}
