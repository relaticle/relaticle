<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class RecordAgentHit
{
    private const int MAX_PATH_LENGTH = 255;

    public function execute(CarbonImmutable $day, string $path, string $agent, string $format): void
    {
        // Only a served page reaches here and none is this long; truncating would merge distinct paths into one row.
        if (mb_strlen($path) > self::MAX_PATH_LENGTH) {
            return;
        }

        DB::table('doc_agent_hits')->upsert(
            ['day' => $day->utc()->toDateString(), 'path' => $path, 'agent' => $agent, 'format' => $format, 'hits' => 1],
            ['day', 'path', 'agent', 'format'],
            ['hits' => DB::raw('doc_agent_hits.hits + 1')],
        );
    }
}
