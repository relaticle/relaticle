<?php

declare(strict_types=1);

namespace App\Web\Search\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\FoundRecordsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Search\ViewModels\SearchPageViewModel;
use App\Web\Search\ViewModels\SearchViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class SearchController
{
    public function __invoke(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, FoundRecordsQuery $records, CanonicalRecordUrl $urls): JsonResponse
    {
        $query = $request->string('q')->trim()->limit(SearchPageViewModel::LONGEST_QUERY, '')->toString();

        return response()->json(new SearchViewModel($records->get($user, $workspace, $query), $workspace, $urls));
    }
}
