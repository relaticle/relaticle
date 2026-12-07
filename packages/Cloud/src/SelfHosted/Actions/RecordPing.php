<?php

declare(strict_types=1);

namespace Relaticle\Cloud\SelfHosted\Actions;

use Relaticle\Cloud\SelfHosted\Models\SelfHostedPing;

final readonly class RecordPing
{
    public function execute(string $instanceId, string $version): void
    {
        SelfHostedPing::query()->upsert(
            [['instance_id' => $instanceId, 'date' => today()->toDateString(), 'version' => $version]],
            ['instance_id', 'date'],
            ['version'],
        );
    }
}
