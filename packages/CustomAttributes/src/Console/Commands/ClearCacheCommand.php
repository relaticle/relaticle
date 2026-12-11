<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Relaticle\CustomAttributes\EntitySystem\EntityManager;

#[Description('Clear the cached custom attributes entity registry')]
#[Signature('custom-attributes:clear-cache')]
final class ClearCacheCommand extends Command
{
    public function handle(EntityManager $entityManager): int
    {
        $entityManager->clearCache();

        $this->components->info('Custom attributes entity cache cleared.');

        return self::SUCCESS;
    }
}
