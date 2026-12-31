<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Workspace;

final readonly class ReactPages
{
    /** Turns on the pages that stand outside a workspace, such as the login. */
    public const string OUTSIDE_WORKSPACE = 'guests';

    public function resolve(?Workspace $workspace): bool
    {
        return in_array($workspace?->getKey() ?? self::OUTSIDE_WORKSPACE, config()->array('relaticle.features.react_pages'), true);
    }
}
