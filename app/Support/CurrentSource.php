<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\CreationSource;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Date;

final readonly class CurrentSource
{
    private const string KEY = 'current_source';

    private const string HAPPENED_AT = 'current_source_happened_at';

    private const string HISTORY = 'current_source_history';

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function during(CreationSource $source, Closure $callback, ?CarbonInterface $happenedAt = null, bool $history = false): mixed
    {
        $hidden = [self::KEY => $source->value];
        // The date belongs to its source: a nested call for the same source keeps it, any other source drops it.
        if ($happenedAt instanceof CarbonInterface || $history || $source !== self::get()) {
            $hidden += [self::HAPPENED_AT => $happenedAt?->toIso8601String(), self::HISTORY => $history];
        }

        return Context::scope($callback, hidden: $hidden);
    }

    public static function happenedAt(): ?CarbonImmutable
    {
        $value = Context::getHidden(self::HAPPENED_AT);

        return is_string($value) ? Date::parse($value)->utc() : null;
    }

    // Set for a write that repeats something from before its source was connected to the workspace.
    public static function isHistory(): bool
    {
        return Context::getHidden(self::HISTORY) === true;
    }

    public static function isBound(): bool
    {
        return Context::hasHidden(self::KEY);
    }

    public static function bind(CreationSource $source): void
    {
        Context::addHidden(self::KEY, $source->value);
    }

    public static function forget(): void
    {
        Context::forgetHidden(self::KEY);
    }

    public static function get(): CreationSource
    {
        $value = Context::getHidden(self::KEY);

        if (! is_string($value)) {
            return CreationSource::WEB;
        }

        return CreationSource::tryFrom($value) ?? CreationSource::WEB;
    }
}
