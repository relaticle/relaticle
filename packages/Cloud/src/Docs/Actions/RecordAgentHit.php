<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class RecordAgentHit
{
    public function execute(CarbonImmutable $day, string $path, string $agent, string $format): void
    {
        DB::table('doc_agent_hits')->upsert(
            ['day' => $day->utc()->toDateString(), 'path' => $path, 'agent' => $agent, 'format' => $format, 'hits' => 1],
            ['day', 'path', 'agent', 'format'],
            ['hits' => DB::raw('doc_agent_hits.hits + 1')],
        );
    }
}
