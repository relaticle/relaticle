<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use Closure;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\RenderContext;

/**
 * A part of a page that takes longer to read. It follows the page, or comes along when the page is read ahead of its click.
 */
final readonly class SlowProp
{
    public static function of(RenderContext $context, Closure $read, string $group = 'default'): Closure|DeferProp
    {
        return $context->request->prefetch() ? $read : Inertia::defer($read, $group);
    }
}
