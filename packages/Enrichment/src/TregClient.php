<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Models\Company;
use DomainException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Locale;
use Relaticle\Enrichment\Enums\EmployeeRange;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Exceptions\AnswerLost;
use Relaticle\Enrichment\Exceptions\BudgetSpent;
use Relaticle\Enrichment\Exceptions\RateLimited;
use stdClass;
use UnexpectedValueException;

final class TregClient
{
    private const array PROFILE = [
        'url' => null, 'first_name' => null, 'last_name' => null, 'name' => null, 'title' => null, 'company' => null,
        'company_url' => null, 'company_domain' => null, 'headline' => null, 'about' => null, 'city' => null, 'region' => null,
        'country' => null, 'job_start_date' => null, 'seniority' => null, 'connections' => null, 'photo_url' => null,
        'past_companies' => [],
    ];

    private const array COMPANY = [
        'name' => null, 'linkedin_url' => null, 'logo_url' => null, 'description' => null, 'industry' => null, 'specialities' => [],
        'employee_range' => null, 'employee_count' => null, 'founded_year' => null, 'company_type' => null, 'city' => null,
        'region' => null, 'country' => null, 'followers' => null, 'revenue_range' => null,
    ];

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
     * @param  array<string, mixed>  $params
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
        $cost = $response->header('X-Treg-Cost-Micro');
        $priced = ctype_digit($cost) && strlen($cost) <= 12;
        if ($response->status() === 451 || ($body->status ?? null) === 451 || ($body->data->status ?? null) === 451) {
            // Without a readable charge the reservation stays spent.
            if ($priced) {
                $budget->settle($reserved, $this->lastCost = (int) $cost);
            }

            throw new DomainException('restricted');
        }

        if (in_array($response->status(), [409, 410, 422, 429], true)) {
            $budget->settle($reserved, $this->lastCost = $priced ? (int) $cost : 0);
            throw match (true) {
                $response->status() === 410 || $this->keyRefused($response) => new AnswerLost,
                $response->status() === 422 => new UnexpectedValueException,
                default => new RateLimited($this->retryAfter($response)),
            };
        }

        throw_unless($priced, UnexpectedValueException::class);
        $budget->settle($reserved, $this->lastCost = (int) $cost);
        throw_if((int) $cost > $reserved, DomainException::class, 'budget');

        $empty = $response->header('X-Treg-Result-State') === 'empty';
        throw_unless(($response->ok() || ($empty && $response->status() === 404)) && $body instanceof stdClass
            && $response->header('X-Treg-Upstream-Failed') === '' && ($body->success ?? true) === true && ! isset($body->errors)
            && ($empty || $response->header('X-Treg-Result-State') === ''), UnexpectedValueException::class);

        return match ($endpoint) {
            TregEndpoint::GetLeadsPerson => $this->lead($body, $params['items'][0]['email'] ?? null),
            TregEndpoint::DescovoIdentity => $this->identity($body, $empty),
            TregEndpoint::SerperSearch => $this->results($body),
            TregEndpoint::HarvestProfile => $this->profile($body, $empty),
            TregEndpoint::GetLeadsCompany => $empty ? null : $this->leadCompany($body, $params['domain'] ?? null),
            TregEndpoint::Crawl4AiCompany => $empty ? null : $this->crawledCompany($body, $params['domain'] ?? null),
            TregEndpoint::HarvestCompany => $empty ? null : $this->companyPage($body),
        };
    }

    private function keyRefused(Response $response): bool
    {
        // Only the gateway's own refusal names a reused key. A provider's 422 frees the key, so the next run sends it again.
        $error = $response->object()->error ?? null;

        return $response->status() === 422 && $response->header('X-Treg-Error') === '1'
            && is_string($error) && str_starts_with($error, 'idempotency_');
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
    private function lead(stdClass $body, mixed $asked): ?array
    {
        $rows = $body->results ?? null;
        throw_unless(! isset($body->error) && ($body->ok ?? null) === true && is_array($rows) && count($rows) <= 1
            && (($rows[0] ?? null) === null || $rows[0] instanceof stdClass), UnexpectedValueException::class);
        $person = $rows[0]->data ?? null;
        $email = $rows[0]->email ?? null;
        $url = LinkedInUrl::profile($person->linkedin_url ?? null);
        if (($rows[0]->success ?? null) !== true || ! $person instanceof stdClass || $url === null
            || ! is_string($email) || ! is_string($asked) || mb_strtolower($email) !== mb_strtolower($asked)) {
            return null;
        }

        return [
            ...self::PROFILE,
            'url' => $url, 'name' => $person->full_name ?? null,
            'title' => $person->current_title ?? null, 'company' => $person->current_company_name ?? null,
            'first_name' => $this->text($person->first_name ?? null), 'last_name' => $this->text($person->last_name ?? null),
            'company_domain' => $this->text($person->org_domain ?? null), 'city' => $this->text($person->location_city ?? null),
            'region' => $this->text($person->location_state ?? null), 'country' => $this->text($person->location_country ?? null),
        ];
    }

    /** @return array<string, mixed>|null */
    private function identity(stdClass $body, bool $empty): ?array
    {
        $rows = $body->data->data ?? null;
        throw_unless(is_array($rows) && ! isset($body->error) && ! isset($body->data->error) && ! isset($body->data->errors)
            && ($body->data->success ?? true) === true
            && ($body->status ?? 200) === 200 && ($body->data->status ?? 200) === 200
            && count($rows) === ($empty ? 0 : 1), UnexpectedValueException::class);
        if ($empty) {
            return null;
        }

        $person = $rows[0];
        $url = LinkedInUrl::profile($person->url ?? null);
        if ($url === null) {
            return null;
        }

        $job = $person->current_job ?? null;
        $current = ($job->is_current ?? false) === true;
        $started = $current && is_string($job->start_date ?? null) && preg_match('/\A\d{4}-\d{2}-\d{2}/', $job->start_date, $date);

        return [
            ...self::PROFILE,
            'url' => $url,
            'name' => $person->name ?? null,
            'title' => $current ? ($job->title ?? null) : null,
            'company' => $current ? ($job->company_name ?? null) : null,
            'first_name' => $this->text($person->first_name ?? null), 'last_name' => $this->text($person->last_name ?? null),
            'headline' => $this->text($person->headline ?? null),
            'job_start_date' => $started ? $date[0] : null,
            'seniority' => $current ? $this->text($job->seniority ?? null) : null,
            'connections' => is_int($person->connection_count ?? null) ? $person->connection_count : null,
        ];
    }

    /** @return list<string>|null */
    private function results(stdClass $body): ?array
    {
        $organic = $body->organic ?? [];
        throw_unless(! isset($body->error) && is_array($organic), UnexpectedValueException::class);
        $urls = [];
        foreach ($organic as $result) {
            $url = LinkedInUrl::profile($result->link ?? null);
            if ($url !== null) {
                $urls[] = $url;
            }
        }

        return $urls ?: null;
    }

    /** @return array<string, mixed>|null */
    private function profile(stdClass $body, bool $empty): ?array
    {
        if (($body->status ?? null) === 404 && ($body->error ?? null) === 'Profile not found'
            && property_exists($body, 'element') && $body->element === null) {
            return null;
        }

        $person = $body->element ?? null;
        throw_unless(! isset($body->error) && ($body->status ?? null) === 200 && ! $empty && $person instanceof stdClass, UnexpectedValueException::class);
        $positions = $person->currentPosition ?? [];
        $history = $person->experience ?? [];
        throw_unless(is_array($positions) && is_array($history) && ! isset($person->error)
            && is_string($person->firstName ?? '') && is_string($person->lastName ?? ''), UnexpectedValueException::class);
        $current = $positions[0] ?? null;
        $past = [];
        foreach ($history as $job) {
            $employer = LinkedInUrl::company($job->companyLinkedinUrl ?? null);
            if ($employer !== null && is_int($job->endDate->year ?? null)) {
                $past[] = ['url' => $employer, 'name' => $job->companyName ?? null];
            }
        }

        $slug = $this->text($person->publicIdentifier ?? null);
        $place = $person->location->parsed ?? null;

        return [
            ...self::PROFILE,
            'url' => LinkedInUrl::profile($person->linkedinUrl ?? null) ?? LinkedInUrl::profile("linkedin.com/in/{$slug}"),
            'name' => $this->text(($person->firstName ?? '').' '.($person->lastName ?? '')),
            'title' => $current->position ?? null, 'company' => $current->companyName ?? null,
            'company_url' => LinkedInUrl::company($current->companyLinkedinUrl ?? null), 'past_companies' => $past,
            'first_name' => $this->text($person->firstName ?? null), 'last_name' => $this->text($person->lastName ?? null),
            'headline' => $this->text($person->headline ?? null), 'about' => $this->text($person->about ?? null),
            'city' => $this->text($place->city ?? null), 'region' => $this->text($place->state ?? null),
            'country' => $this->text($place->country ?? null),
            'job_start_date' => $this->month($current->startDate ?? null),
            'connections' => is_int($person->connectionsCount ?? null) ? $person->connectionsCount : null,
            'photo_url' => $this->text($person->photo ?? null) ?? $this->text($person->profilePicture->url ?? null),
        ];
    }

    /** @return array<string, mixed>|null */
    private function leadCompany(stdClass $body, mixed $asked): ?array
    {
        $company = $body->company ?? null;
        throw_unless(! isset($body->error) && ($body->ok ?? null) === true && is_bool($body->found ?? null)
            && ($company === null || $company instanceof stdClass), UnexpectedValueException::class);
        if (! $body->found || ! $company instanceof stdClass || ! $this->echoes($company->org_domain ?? null, $asked)) {
            return null;
        }

        return [
            ...self::COMPANY,
            'name' => $this->text($company->co_name ?? null),
            'linkedin_url' => LinkedInUrl::company($company->current_company_linkedin_url ?? null),
            'description' => $this->text($company->co_description ?? null),
            'industry' => $this->text($company->current_company_industry ?? null) ?? $this->text($company->main_industry ?? null),
            'employee_range' => EmployeeRange::fromProvider($this->text($company->employee_count_range ?? null))?->value,
            'city' => $this->text($company->company_hq_city ?? null), 'country' => $this->text($company->company_hq_country ?? null),
            'revenue_range' => $this->text($company->org_revenue_range ?? null),
        ];
    }

    /** @return array<string, mixed>|null */
    private function crawledCompany(stdClass $body, mixed $asked): ?array
    {
        $company = $body->data ?? null;
        throw_unless(! isset($body->error) && $company instanceof stdClass, UnexpectedValueException::class);
        if (! $this->echoes($company->domain ?? null, $asked)) {
            return null;
        }

        return [
            ...self::COMPANY,
            'name' => $this->text($company->name ?? null),
            'linkedin_url' => LinkedInUrl::company($company->linkedin_url ?? null),
            'description' => $this->text($company->description ?? null),
            'industry' => $this->text($company->industry ?? null),
            'founded_year' => $this->year($company->founded ?? null),
            'country' => $this->country($company->country ?? null),
        ];
    }

    /** @return array<string, mixed>|null */
    private function companyPage(stdClass $body): ?array
    {
        if (($body->status ?? null) === 404 && property_exists($body, 'element') && $body->element === null) {
            return null;
        }

        $company = $body->element ?? null;
        throw_unless(! isset($body->error) && ($body->status ?? null) === 200 && $company instanceof stdClass
            && is_array($company->locations ?? []) && is_array($company->industries ?? []) && is_array($company->specialities ?? []),
            UnexpectedValueException::class);
        $locations = $company->locations ?? [];
        $place = (array_find($locations, static fn (mixed $at): bool => ($at->headquarter ?? null) === true) ?? $locations[0] ?? null)->parsed ?? null;
        $count = is_int($company->employeeCount ?? null) ? $company->employeeCount : null;
        $range = $company->employeeCountRange ?? null;

        return [
            ...self::COMPANY,
            'name' => $this->text($company->name ?? null),
            'linkedin_url' => LinkedInUrl::company($company->linkedinUrl ?? null),
            'logo_url' => $this->text($company->logo ?? null),
            'description' => $this->text($company->description ?? null),
            'industry' => $this->text(($company->industries ?? [])[0]->name ?? null),
            'specialities' => array_values(array_filter(array_map($this->text(...), $company->specialities ?? []), is_string(...))),
            'employee_range' => (EmployeeRange::fromProvider($range instanceof stdClass ? (array) $range : null) ?? EmployeeRange::fromProvider($count))?->value,
            'employee_count' => $count, 'founded_year' => $this->year($company->foundedOn->year ?? null),
            'company_type' => $this->text($company->companyType ?? null),
            'city' => $this->text($place->city ?? null), 'region' => $this->text($place->state ?? null),
            'country' => $this->text($place->country ?? null),
            'followers' => is_int($company->followerCount ?? null) ? $company->followerCount : null,
        ];
    }

    private function echoes(mixed $answered, mixed $asked): bool
    {
        $host = is_string($answered) ? Company::domainFrom($answered) : null;

        return $host !== null && is_string($asked) && $host === Company::domainFrom($asked);
    }

    private function country(mixed $code): ?string
    {
        // The other providers name the country, so a two-letter code is spelled out the same way.
        $code = $this->text($code);

        return $code !== null && preg_match('/\A[A-Za-z]{2}\z/', $code) === 1 ? Locale::getDisplayRegion('-'.$code, 'en') ?: $code : $code;
    }

    private function year(mixed $year): ?int
    {
        return is_int($year) && $year >= 1600 && $year <= now()->year ? $year : null;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function month(mixed $date): ?string
    {
        $year = $date->year ?? null;
        $month = $date->month ?? null;
        $number = is_string($month) && ! is_numeric($month) ? date_parse("1 {$month} 2000")['month'] : $month;

        return is_int($year) && $year >= 1900 && $year <= 2100 && is_numeric($number) && (int) $number >= 1 && (int) $number <= 12
            ? sprintf('%04d-%02d', $year, (int) $number)
            : null;
    }
}
