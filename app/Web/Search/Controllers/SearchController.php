<?php

declare(strict_types=1);

namespace App\Web\Search\Controllers;

use App\Web\Search\ViewModels\SearchPageViewModel;
use App\Web\Search\ViewModels\SearchViewModel;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class SearchController
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = $request->string('q')->trim()->limit(SearchPageViewModel::LONGEST_QUERY, '')->toString();

        return response()->json(new SearchViewModel($query === '' ? null : Filament::getGlobalSearchProvider()->getResults($query)));
    }
}
