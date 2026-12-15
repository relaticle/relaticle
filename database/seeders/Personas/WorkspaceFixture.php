<?php

declare(strict_types=1);

namespace Database\Seeders\Personas;

use App\Models\Workspace;

// Runs after the members exist and on every seed, so an implementation must converge.
interface WorkspaceFixture
{
    /**
     * @return string A short note for the seed table, empty when there is nothing to report.
     */
    public function seed(Workspace $workspace): string;
}
