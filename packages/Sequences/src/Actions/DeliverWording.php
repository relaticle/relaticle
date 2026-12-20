<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use Illuminate\Support\Facades\Cache;
use Relaticle\Sequences\Data\WordingRequest;

final readonly class DeliverWording
{
    // Called by the adapter that generated the text. A request nobody waits for any more is dropped.
    public function execute(WordingRequest $request, ?string $text): void
    {
        if (! $request->awaited()) {
            return;
        }
        $text = $text === null ? null : trim($text);
        Cache::put($request->cacheKey(), [...$request->names(), 'state' => filled($text) ? 'ready' : 'failed', 'text' => $text],
            now()->addMinutes(WordingRequest::TTL_MINUTES));
    }
}
