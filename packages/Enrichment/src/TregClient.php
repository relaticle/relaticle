<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use DomainException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use stdClass;
use UnexpectedValueException;

final readonly class TregClient
{
    public function __construct(private Factory $http) {}

    public function assertReady(int $deadline): int
    {
        $id = (int) config('enrichment.treg.org');
        $response = $this->http($deadline)->get("https://treg.to/orgs/{$id}/settings");
        $settings = $response->object();
        $cap = $settings->daily_cap_micro ?? null;
        $optOut = $settings->archive_opt_out_at ?? null;

        throw_unless($response->ok() && ! isset($settings->error) && ! isset($settings->errors)
            && ($settings->archive ?? null) === false && is_string($optOut)
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z?$/D', $optOut)
            && validator(['date' => $optOut], ['date' => ['date', 'before_or_equal:now']])->passes()
            && ($settings->own_key_fallback ?? null) === false && ($settings->platform_overflow ?? null) === false
            && is_int($cap) && $cap > 0 && $cap <= (int) config('enrichment.treg.daily_micro')
            && ($settings->daily_cap_set_by_team ?? null) === $cap, UnexpectedValueException::class);

        return $cap;
    }

    /** @param array<string, string> $params */
    public function maxCost(string $endpoint, array $params): int
    {
        return match ($endpoint) {
            'descovo.people.identity.resolve' => $params['mode'] === 'lite' ? 19800 : 39600,
            'harvestapi.linkedin.profile.search' => 4000,
            'harvestapi.linkedin.user.profile' => 6400,
            default => throw new UnexpectedValueException,
        };
    }

    /**
     * @param  array<string, string>  $params
     * @return array<array-key, mixed>|null
     */
    public function request(string $endpoint, array $params, int $deadline, LinkedInUsage $usage, int $reserved): ?array
    {
        $request = $this->http($deadline)->withHeader('X-Treg-Route-Max-Cost', (string) ($reserved / 1000000));
        $url = "https://treg.to/call/{$endpoint}";
        $response = isset($params['email']) ? $request->post($url, $params) : $request->get($url, $params);
        $body = $response->object();
        throw_if($response->status() === 451 || ($body->status ?? null) === 451 || ($body->data->status ?? null) === 451,
            DomainException::class, 'restricted');

        $cost = $response->header('X-Treg-Cost-Micro');
        throw_unless(ctype_digit($cost) && strlen($cost) <= 12, UnexpectedValueException::class);
        $usage->settle($reserved, (int) $cost);

        $state = $response->header('X-Treg-Result-State');
        throw_unless($response->ok() && $body instanceof stdClass && $response->header('X-Treg-Upstream-Failed') === ''
            && ($body->success ?? true) === true && ! isset($body->errors)
            && in_array($state, ['', 'empty'], true), UnexpectedValueException::class);

        if ($endpoint === 'harvestapi.linkedin.user.profile' && ($body->status ?? null) === 404
            && ($body->error ?? null) === 'Profile not found' && property_exists($body, 'element') && $body->element === null) {
            return null;
        }

        throw_if(isset($body->error), UnexpectedValueException::class);
        if (isset($params['email'])) {
            return $this->email($body, $state === 'empty');
        }

        throw_unless(($body->status ?? null) === 200, UnexpectedValueException::class);
        if (isset($params['search'])) {
            return $this->search($body, $state === 'empty');
        }

        throw_unless($state === '' && ($body->element ?? null) instanceof stdClass, UnexpectedValueException::class);

        return $this->profile($body->element);
    }

    private function http(int $deadline): PendingRequest
    {
        $seconds = ($deadline - hrtime(true)) / 1000000000;
        throw_if($seconds < 0.01, UnexpectedValueException::class);

        return $this->http->withoutRedirecting()->timeout($seconds)->connectTimeout(min(3, $seconds))
            ->acceptJson()->withHeader('X-Treg-Token', config('enrichment.treg.token'));
    }

    /** @return array<string, mixed>|null */
    private function email(stdClass $body, bool $empty): ?array
    {
        $rows = $body->data->data ?? null;
        throw_unless(is_array($rows) && ! isset($body->data->error) && ! isset($body->data->errors)
            && ($body->data->success ?? true) === true
            && ($body->status ?? 200) === 200 && ($body->data->status ?? 200) === 200
            && count($rows) === ($empty ? 0 : 1), UnexpectedValueException::class);
        if ($empty) {
            return null;
        }

        $person = $rows[0];
        $job = $person->current_job ?? null;
        $current = ($job->is_current ?? false) === true;

        return [
            'url' => $person->url ?? null, 'name' => $person->name ?? null,
            'title' => $current ? ($job->title ?? null) : null,
            'company' => $current ? ($job->company_name ?? null) : null,
        ];
    }

    /** @return list<string>|null */
    private function search(stdClass $body, bool $empty): ?array
    {
        throw_unless(is_array($body->elements ?? null) && (! $empty || $body->elements === []), UnexpectedValueException::class);
        $urls = [];
        foreach ($body->elements as $row) {
            if (($row->hidden ?? false) === true) {
                continue;
            }

            throw_unless(is_string($row->linkedinUrl ?? null), UnexpectedValueException::class);
            $urls[] = $row->linkedinUrl;
        }

        return $urls ?: null;
    }

    /** @return array<string, mixed> */
    private function profile(stdClass $person): array
    {
        $positions = $person->currentPosition ?? [];
        $history = $person->experience ?? [];
        throw_unless(is_array($positions) && is_array($history) && ! isset($person->error)
            && is_string($person->firstName ?? '') && is_string($person->lastName ?? ''), UnexpectedValueException::class);
        $current = $positions[0] ?? null;
        $past = [];
        foreach ($history as $job) {
            if (isset($job->companyLinkedinUrl) && is_int($job->endDate->year ?? null)) {
                $past[] = ['url' => $job->companyLinkedinUrl, 'name' => $job->companyName ?? null];
            }
        }

        return [
            'url' => $person->linkedinUrl ?? null,
            'name' => trim(($person->firstName ?? '').' '.($person->lastName ?? '')),
            'title' => $current->position ?? null, 'company' => $current->companyName ?? null,
            'company_url' => $current->companyLinkedinUrl ?? null, 'past_companies' => $past,
        ];
    }
}
