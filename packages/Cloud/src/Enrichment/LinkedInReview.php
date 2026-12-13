<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment;

use App\Models\People;
use App\Models\User;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Relaticle\Cloud\Enrichment\Data\LinkedInSuggestion;
use Relaticle\Cloud\Enrichment\Data\LookupInputs;

final readonly class LinkedInReview
{
    /** @param list<LinkedInSuggestion> $suggestions */
    private function __construct(
        public string $id,
        public string $fingerprint,
        public array $suggestions,
    ) {}

    public static function lock(People $person): Lock
    {
        /** @var DatabaseStore $store */
        $store = Cache::store('database')->getStore();

        return $store->lock("linkedin:{$person->workspace_id}:{$person->id}", 60);
    }

    /** @param list<LinkedInSuggestion> $suggestions */
    public static function start(User $user, People $person, LookupInputs $inputs, array $suggestions = []): self
    {
        $review = new self((string) Str::uuid(), $inputs->fingerprint(), $suggestions);
        // The database cache leaves abandoned reviews on disk until the next read.
        Cache::store('redis')->put(self::key($user, $person), $review, now()->addMinutes(10));

        return $review;
    }

    public static function get(User $user, People $person, string $id): ?self
    {
        $review = Cache::store('redis')->get(self::key($user, $person));

        return $review instanceof self && $review->id === $id ? $review : null;
    }

    public static function discard(User $user, People $person, string $id): void
    {
        if (self::get($user, $person, $id) instanceof LinkedInReview) {
            Cache::store('redis')->forget(self::key($user, $person));
        }
    }

    private static function key(User $user, People $person): string
    {
        return "linkedin:review:{$person->workspace_id}:{$person->id}:{$user->id}";
    }
}
