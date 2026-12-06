<?php

declare(strict_types=1);

namespace Relaticle\Cloud\SelfHosted\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Relaticle\Cloud\Marketing\Services\GitHubService;
use Relaticle\Cloud\SelfHosted\Actions\RecordPing;
use Relaticle\Cloud\SelfHosted\Http\Requests\UpdateCheckRequest;

final readonly class UpdateCheckController
{
    public function __invoke(UpdateCheckRequest $request, RecordPing $recordPing, GitHubService $gitHub): JsonResponse
    {
        $recordPing->execute($request->string('instance_id')->lower()->value(), $request->string('version')->value());

        return response()->json([
            'latest_version' => $gitHub->getLatestReleaseVersion(),
            'minimum_safe_version' => config('self_hosted.minimum_safe_version') ?: null,
        ]);
    }
}
