<?php

declare(strict_types=1);

namespace App\Attributes;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Attribute;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Container\ContextualAttribute;

/**
 * The workspace of the request, or a 404 when none is bound.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class ActiveWorkspace implements ContextualAttribute
{
    public static function resolve(self $attribute, Container $container): Workspace
    {
        $workspace = $container->make(CurrentWorkspace::class)->get();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }
}
