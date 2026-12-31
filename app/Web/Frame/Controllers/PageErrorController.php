<?php

declare(strict_types=1);

namespace App\Web\Frame\Controllers;

use App\Web\Frame\Requests\PageErrorRequest;
use Illuminate\Http\Response;
use Sentry\State\Scope;

use function Sentry\withScope;

final readonly class PageErrorController
{
    public function store(PageErrorRequest $request): Response
    {
        $error = $request->error();

        withScope(function (Scope $scope) use ($error): void {
            // Every one is thrown from this line, so Sentry would keep them all as one issue.
            $scope->setFingerprint([$error::class, $error->page, $error->getMessage()]);

            report($error);
        });

        return response()->noContent();
    }
}
