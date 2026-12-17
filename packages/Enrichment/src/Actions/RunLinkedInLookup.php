<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\People;
use App\Models\User;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Exceptions\BudgetSpent;
use Relaticle\Enrichment\Exceptions\RateLimited;
use Relaticle\Enrichment\LinkedInDiscovery;
use Relaticle\Enrichment\LinkedInPilot;
use Relaticle\Enrichment\LinkedInReview;
use Relaticle\Enrichment\LinkedInUsage;
use Relaticle\Enrichment\TregClient;
use UnexpectedValueException;

final readonly class RunLinkedInLookup
{
    public function __construct(
        private LinkedInPilot $pilot,
        private LinkedInDiscovery $discovery,
        private TregClient $client,
    ) {}

    public function execute(User $user, People $person, string $id): LinkedInReview
    {
        $deadline = hrtime(true) + 30_000_000_000;
        $lock = LinkedInReview::lock($person);
        throw_unless($lock->get(), DomainException::class, 'busy');

        try {
            $run = LinkedInReview::get($user, $person, $id);
            throw_unless($run instanceof LinkedInReview, DomainException::class, 'expired');
            if ($run->status !== 'pending') {
                return $run;
            }

            $run = $run->transition($user, 'running');
            $inputs = $this->recheck($user, $person, $run);
            $this->client->assertReady($deadline);
            $usage = new LinkedInUsage($person->workspace_id, LinkedInPilot::allowance($person->workspace_id));
            $suggestions = $this->discovery->suggest($inputs->email, $inputs->name, $inputs->company,
                function (string $endpoint, array $params) use ($user, $person, $run, $inputs, $deadline, $usage): ?array {
                    $authorize = function () use ($user, $person, $run, $params, $deadline): void {
                        $this->recheck($user, $person, $run);
                        throw_if(isset($params['url']) && $this->pilot->suppressed($params['url']), DomainException::class, 'restricted');
                        throw_if(hrtime(true) >= $deadline - 10_000_000, DomainException::class, 'failed');
                    };

                    $first = ($params['mode'] ?? null) === 'lite';
                    $usage->reserve($first, $authorize);

                    return $this->answer($run, $inputs, $first ? $usage : null, $endpoint, $params, $deadline);
                });

            throw_if(hrtime(true) >= $deadline, DomainException::class, 'failed');
            $this->recheck($user, $person, $run);
            throw_if($suggestions === [], DomainException::class, 'empty');
            throw_if($this->pilot->suppressed(...array_column($suggestions, 'url')), DomainException::class, 'restricted');

            return $run->transition($user, 'review', $suggestions);
        } catch (ConnectionException|UnexpectedValueException|RateLimited) {
            $run->transition($user, 'failed', error: 'failed');
            throw new DomainException('failed');
        } catch (DomainException $error) {
            if (isset($run) && $run->status === 'running') {
                $run->transition($user, 'failed', error: $error->getMessage());
            }

            throw $error;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, string>  $params
     * @return array<array-key, mixed>|null
     */
    private function answer(LinkedInReview $run, LookupInputs $inputs, ?LinkedInUsage $counted, string $endpoint, array $params, int $deadline): ?array
    {
        $key = hash('sha256', implode('|', [$run->id, $endpoint, json_encode($params, JSON_THROW_ON_ERROR)]));

        try {
            return $this->client->request(TregEndpoint::from($endpoint), $params, $deadline, $key);
        } catch (BudgetSpent $error) {
            $counted?->release();

            throw $error;
        } catch (DomainException $error) {
            if ($error->getMessage() === 'restricted') {
                $this->restrict($inputs, $params);
            }

            throw $error;
        }
    }

    private function recheck(User $user, People $person, LinkedInReview $run): LookupInputs
    {
        throw_if($run->expiresAt->isPast(), DomainException::class, 'expired');
        $fresh = People::query()->whereKey($person->getKey())->first();
        $inputs = $fresh ? $this->pilot->inputs($user, $fresh) : null;
        throw_if(! $inputs instanceof LookupInputs || $inputs->fingerprint() !== $run->fingerprint, DomainException::class, 'changed');

        return $inputs;
    }

    /** @param array<string, string> $params */
    private function restrict(LookupInputs $inputs, array $params): void
    {
        if (isset($params['url'])) {
            $this->pilot->suppress($params['url']);

            return;
        }

        if (isset($params['email'])) {
            $this->pilot->suppress($inputs->email);

            return;
        }

        $this->pilot->suppress($inputs->personId, $inputs->email, $inputs->name);
    }
}
