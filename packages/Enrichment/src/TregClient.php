<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use DomainException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Exceptions\AnswerLost;
use Relaticle\Enrichment\Exceptions\BudgetSpent;
use Relaticle\Enrichment\Exceptions\RateLimited;
use stdClass;
use UnexpectedValueException;

final class TregClient
{
    private ?int $cap = null;

    private int $lastCost = 0;

    public function __construct(private readonly Factory $http) {}

    public function lastCost(): int
    {
        return $this->lastCost;
    }

    public function assertReady(int $deadline): int
    {
        $this->cap = null;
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

        return $this->cap = $cap;
    }

    /**
     * @param  array<string, string>  $params
     * @return array<array-key, mixed>|null
     */
    public function request(TregEndpoint $endpoint, array $params, int $deadline, string $key): ?array
    {
        $this->lastCost = 0;
        $cap = $this->cap ?? $this->assertReady($deadline);
        $reserved = $endpoint->ceilingMicro($params);
        $request = $this->http($deadline)->withHeaders([
            'X-Treg-Route-Max-Cost' => (string) ($reserved / 1000000),
            'Idempotency-Key' => $key,
        ]);
        $budget = new DailyBudget;
        throw_unless($budget->reserve($reserved, $cap), BudgetSpent::class);

        $response = $endpoint->method() === 'POST' ? $request->post($endpoint->url(), $params) : $request->get($endpoint->url(), $params);
        $body = $response->object();
        throw_if($response->status() === 451 || ($body->status ?? null) === 451 || ($body->data->status ?? null) === 451,
            DomainException::class, 'restricted');

        $cost = $response->header('X-Treg-Cost-Micro');
        $priced = ctype_digit($cost) && strlen($cost) <= 12;
        if (in_array($response->status(), [409, 410, 429], true)) {
            $budget->settle($reserved, $this->lastCost = $priced ? (int) $cost : 0);
            throw $response->status() === 410 ? new AnswerLost : new RateLimited($this->retryAfter($response));
        }

        throw_unless($priced, UnexpectedValueException::class);
        $budget->settle($reserved, $this->lastCost = (int) $cost);
        throw_if((int) $cost > $reserved, DomainException::class, 'budget');

        $state = $response->header('X-Treg-Result-State');
        throw_unless($response->ok() && $body instanceof stdClass && $response->header('X-Treg-Upstream-Failed') === ''
            && ($body->success ?? true) === true && ! isset($body->errors)
            && in_array($state, ['', 'empty'], true), UnexpectedValueException::class);

        if ($endpoint === TregEndpoint::PilotHarvestProfile && ($body->status ?? null) === 404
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

    private function retryAfter(Response $response): int
    {
        $seconds = $response->object()->retry_after_s ?? $response->header('Retry-After');

        return is_numeric($seconds) ? max(0, (int) $seconds) : 0;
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
