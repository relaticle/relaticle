<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Actions;

use App\Models\People;
use App\Models\User;
use DomainException;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Support\Facades\Cache;
use Relaticle\Cloud\Enrichment\Data\LookupInputs;
use Relaticle\Cloud\Enrichment\LinkedInDiscovery;
use Relaticle\Cloud\Enrichment\LinkedInPilot;
use Relaticle\Cloud\Enrichment\LinkedInReview;
use Relaticle\Cloud\Enrichment\SimulatedTreg;
use UnexpectedValueException;

final readonly class RunLinkedInLookup
{
    public function __construct(
        private LinkedInPilot $pilot,
        private LinkedInDiscovery $discovery,
        private SimulatedTreg $client,
    ) {}

    public function execute(User $user, People $person, string $id): LinkedInReview
    {
        $lock = LinkedInReview::lock($person);
        throw_unless($lock->get(), DomainException::class, 'busy');

        try {
            $run = LinkedInReview::get($user, $person, $id);
            throw_if(! $run instanceof LinkedInReview || $run->suggestions !== [], DomainException::class, 'expired');

            LinkedInReview::discard($user, $person, $id);
            $inputs = $this->recheck($user, $person, $run);
            $responses = $this->pilot->fixture($person)['responses'] ?? [];
            $this->reserve($person);
            $deadline = hrtime(true) + 30_000_000_000;
            $suggestions = $this->discovery->suggest($inputs->email, $inputs->name, $inputs->company,
                function (string $endpoint, array $params) use ($user, $person, $run, $responses, $deadline): ?array {
                    throw_if(hrtime(true) >= $deadline, DomainException::class, 'failed');

                    return $this->client->request($responses, $this->recheck($user, $person, $run), $endpoint, $params);
                });

            $this->recheck($user, $person, $run);
            throw_if($suggestions === [], DomainException::class, 'empty');

            foreach ($suggestions as $suggestion) {
                throw_if($this->pilot->suppressed($suggestion->url), DomainException::class, 'restricted');
            }

            return LinkedInReview::start($user, $person, $inputs, $suggestions);
        } catch (UnexpectedValueException) {
            throw new DomainException('failed');
        } finally {
            $lock->release();
        }
    }

    private function recheck(User $user, People $person, LinkedInReview $run): LookupInputs
    {
        $fresh = People::query()->whereKey($person->getKey())->first();
        $inputs = $fresh ? $this->pilot->inputs($user, $fresh) : null;
        throw_if(! $inputs instanceof LookupInputs || $inputs->fingerprint() !== $run->fingerprint, DomainException::class, 'changed');

        return $inputs;
    }

    private function reserve(People $person): void
    {
        $cache = Cache::store('database');
        $key = $this->pilot->usageKey($person);
        /** @var DatabaseStore $store */
        $store = $cache->getStore();
        $reserved = $store->lock($key.':lock', 5)->get(function () use ($cache, $key): bool {
            $used = $cache->get($key, 0);
            throw_if($used >= LinkedInPilot::LIMIT, DomainException::class, 'limit');

            return $cache->put($key, $used + 1, now('UTC')->addMonthNoOverflow()->startOfMonth());
        });
        throw_unless($reserved, DomainException::class, 'busy');
    }
}
