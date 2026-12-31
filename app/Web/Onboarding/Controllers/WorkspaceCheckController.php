<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Web\Onboarding\Requests\WorkspaceRequest;
use Illuminate\Http\JsonResponse;

/**
 * Lets nobody on to the next question with a name or a handle that is refused at the end.
 */
final readonly class WorkspaceCheckController
{
    public function __invoke(WorkspaceRequest $request): JsonResponse
    {
        return response()->json();
    }
}
