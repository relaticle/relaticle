<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Workspace;

final readonly class ReactCompanies
{
    public function resolve(Workspace $workspace): bool
    {
        return in_array($workspace->getKey(), config()->array('relaticle.features.react_companies'), true);
    }
}
