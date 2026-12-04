<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use Illuminate\Http\Response;
use Relaticle\Cloud\Docs\Actions\RecordDocFeedback;
use Relaticle\Cloud\Docs\Http\Requests\DocFeedbackRequest;

final readonly class DocFeedbackController
{
    public function __invoke(DocFeedbackRequest $request, RecordDocFeedback $recordFeedback): Response
    {
        $recordFeedback->execute(
            $request->string('path')->toString(),
            $request->string('locale')->toString(),
            $request->boolean('helpful'),
            $request->filled('comment') ? $request->string('comment')->toString() : null,
        );

        return response()->noContent();
    }
}
