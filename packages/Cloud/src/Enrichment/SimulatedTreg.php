<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment;

use DomainException;
use Relaticle\Cloud\Enrichment\Data\LookupInputs;
use UnexpectedValueException;

final readonly class SimulatedTreg
{
    public function __construct(private LinkedInPilot $pilot) {}

    /**
     * @param  array<string, mixed>  $responses
     * @param  array<string, string|int>  $params
     * @return array<array-key, mixed>|null
     */
    public function request(array $responses, LookupInputs $inputs, string $endpoint, array $params): ?array
    {
        $profile = $params['url'] ?? null;
        throw_if(is_string($profile) && $this->pilot->suppressed($profile), DomainException::class, 'restricted');

        $key = match ($endpoint) {
            'descovo.people.identity.resolve' => $params['mode'],
            'harvestapi.linkedin.profile.search' => isset($params['currentCompany']) ? 'filtered' : 'search',
            'harvestapi.linkedin.user.profile' => $profile,
            default => throw new UnexpectedValueException,
        };

        throw_unless(array_key_exists($key, $responses), UnexpectedValueException::class);

        $response = $responses[$key];
        if ($response === null) {
            return null;
        }

        throw_unless(is_array($response), UnexpectedValueException::class);

        if (($response['status'] ?? null) === 451) {
            if (is_string($profile)) {
                $this->pilot->suppress($profile);
            } elseif (isset($params['email'])) {
                $this->pilot->suppress($inputs->email);
            } else {
                foreach (array_filter([$inputs->participant, $inputs->email, $inputs->name, $inputs->company]) as $value) {
                    $this->pilot->suppress($value);
                }
            }

            throw new DomainException('restricted');
        }

        throw_if(array_key_exists('error', $response) || array_key_exists('status', $response), UnexpectedValueException::class);

        return $response;
    }
}
