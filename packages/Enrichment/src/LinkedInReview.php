<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Relaticle\Enrichment\Data\LinkedInSuggestion;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Enums\EnrichmentKind;

final readonly class LinkedInReview
{
    /** @param list<LinkedInSuggestion> $suggestions */
    private function __construct(
        public string $id,
        public string $recordId,
        public string $fingerprint,
        public CarbonImmutable $expiresAt,
        public string $status = 'pending',
        public array $suggestions = [],
        public ?string $error = null,
        public ?string $selection = null,
    ) {}

    public static function lock(People $person): Lock
    {
        /** @var DatabaseStore $store */
        $store = Cache::store('database')->getStore();

        return $store->lock("linkedin:{$person->workspace_id}:{$person->id}", 60);
    }

    public static function start(User $user, People $person, LookupInputs $inputs): self
    {
        $review = new self((string) Str::uuid(), $person->id, $inputs->fingerprint(), now()->addMinutes(10));
        $review->store($user);
        Cache::store('redis')->put(self::prefix($user).':person:'.$person->id, $review->id, $review->expiresAt);

        return $review;
    }

    public static function active(User $user, People $person): ?self
    {
        $id = Cache::store('redis')->get(self::prefix($user).':person:'.$person->id);

        return is_string($id) ? self::get($user, $person, $id) : null;
    }

    public static function find(User $user, string $id): ?self
    {
        $review = Cache::store('redis')->get(self::prefix($user).':request:'.$id);

        return $review instanceof self && $review->expiresAt->isFuture() ? $review : null;
    }

    public static function get(User $user, People $person, string $id): ?self
    {
        $review = self::find($user, $id);

        return $review?->recordId === $person->id && ! $review->closed() ? $review : null;
    }

    public function closed(): bool
    {
        return in_array($this->status, ['applied', 'dismissed', 'failed'], true);
    }

    /** @param list<LinkedInSuggestion> $suggestions */
    public function transition(User $user, string $status, array $suggestions = [], ?string $error = null, ?string $selection = null): self
    {
        $next = new self($this->id, $this->recordId, $this->fingerprint, $this->expiresAt, $status, $suggestions, $error, $selection);
        $next->store($user);

        return $next;
    }

    public static function discard(User $user, People $person, string $id): void
    {
        if (self::get($user, $person, $id) instanceof LinkedInReview) {
            Cache::store('redis')->forget(self::prefix($user).':request:'.$id);
        }
    }

    private function store(User $user): void
    {
        throw_unless($this->expiresAt->isFuture() && Cache::store('redis')->put(self::prefix($user).':request:'.$this->id, $this, $this->expiresAt), DomainException::class, 'expired');
    }

    private static function prefix(User $user): string
    {
        return implode(':', ['enrichment', resolve(CurrentWorkspace::class)->get()?->getKey(), $user->id, EnrichmentAccess::connection($user), EnrichmentKind::PeopleLinkedIn->value]);
    }
}
