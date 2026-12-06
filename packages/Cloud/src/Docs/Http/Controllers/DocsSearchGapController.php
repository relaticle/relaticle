<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use Illuminate\Http\Response;
use Relaticle\Cloud\Docs\Actions\RecordDocsSearchGap;
use Relaticle\Cloud\Docs\Http\Requests\DocsSearchGapRequest;

final readonly class DocsSearchGapController
{
    public function __invoke(DocsSearchGapRequest $request, RecordDocsSearchGap $recordGap): Response
    {
        $recordGap->execute(
            $request->string('query')->toString(),
            'site',
            $request->string('locale')->toString(),
        );

        return response()->noContent();
    }
}
