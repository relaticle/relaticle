<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Kinds;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\EmailAddress;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Normalizer;
use Relaticle\Enrichment\Contracts\Kind;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Data\LookupOutcome;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Exceptions\BudgetSpent;
use Relaticle\Enrichment\LinkedInUsage;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Suppressions;
use Relaticle\Enrichment\TregClient;
use Throwable;
use UnexpectedValueException;

final readonly class PeopleLinkedIn implements Kind
{
    private const string ROLE_ADDRESS = '/^(?:admin|billing|contact|hello|help|helpdesk|info|invoices?|marketing|no-?reply|office|sales|support|team)(?:\+[^@]*)?@/i';

    public function __construct(private Suppressions $suppressions, private TregClient $client) {}

    public function destination(User $user, People $person): ?string
    {
        $workspace = resolve(CurrentWorkspace::class)->get()?->getKey();
        if ($workspace !== $person->workspace_id || ! EnrichmentAccess::offered($user, $person->workspace_id) || $user->cannot('update', $person)) {
            return null;
        }

        $person->loadMissing('customAttributeValues.customAttribute');
        $field = $person->customAttributes()->active()->where('code', PeopleField::LINKEDIN->value)
            ->where('type', PeopleField::LINKEDIN->getFieldType())->first();

        return $field && blank($person->getCustomAttributeValue($field)) ? $field->getKey() : null;
    }

    public function inputs(User $actor, Model $record, bool $automatic = false): ?LookupInputs
    {
        if (! $record instanceof People) {
            return null;
        }

        // The panel memoizes membership on the user, even across a multi-step lookup.
        $fresh = $actor->fresh();
        $destination = $fresh ? $this->destination($fresh, $record) : null;
        if ($destination === null) {
            return null;
        }

        $field = $record->customAttributes()->active()->where('code', PeopleField::EMAILS->value)->first();
        /** @var list<string>|null $addresses */
        $addresses = $field ? $record->getCustomAttributeValue($field) : [];
        $emails = array_map(EmailAddress::canonicalize(...), $addresses ?? []);
        $email = array_find($emails, fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL)
            && ! preg_match(self::ROLE_ADDRESS, $email));
        if ($email === null) {
            return null;
        }

        $name = ! str_contains($record->name, '@') && preg_match('/\pL.*\s+.*\pL/u', $record->name) ? $record->name : null;
        $company = $name ? $this->company($record) : null;
        if ($this->suppressions->suppressed($record->id, $name, $company, ...$emails)) {
            return null;
        }

        return new LookupInputs($record->id, $email, $name, $company, $destination);
    }

    public function preview(LookupInputs $inputs): array
    {
        $calls = [
            [TregEndpoint::DescovoIdentity, ['mode' => 'lite'], 1],
            [TregEndpoint::DescovoIdentity, ['mode' => 'standard'], 1],
        ];
        if ($inputs->name !== null) {
            $calls[] = [TregEndpoint::PilotHarvestSearch, [], $inputs->company === null ? 1 : 2];
            $calls[] = [TregEndpoint::PilotHarvestProfile, [], $inputs->company === null ? 3 : 4];
        }

        $recipients = [];
        $ceiling = 0;
        foreach ($calls as [$endpoint, $params, $times]) {
            $recipients[] = $endpoint->recipient();
            $ceiling += $endpoint->ceilingMicro($params) * $times;
        }

        return ['recipients' => array_values(array_unique($recipients)), 'ceiling_micro' => $ceiling, 'credits' => 1];
    }

    public function lookup(Enrichment $row, Model $record, LookupInputs $inputs, int $deadline): LookupOutcome
    {
        $this->client->assertReady($deadline);
        $usage = new LinkedInUsage($row->workspace_id, EnrichmentGate::allowance($row->workspace_id));
        $call = function (TregEndpoint $endpoint, array $params, int $n) use ($row, $record, $inputs, $deadline, $usage): ?array {
            $first = ($params['mode'] ?? null) === 'lite';
            $usage->reserve($first, function () use ($row, $record, $deadline): void {
                $this->recheck($row, $record);
                throw_if(hrtime(true) >= $deadline - 10_000_000, DomainException::class, 'failed');
            });

            try {
                $answer = $this->client->request($endpoint, $params, $deadline, $row->callKey($endpoint, $n));
            } catch (BudgetSpent $error) {
                if ($first) {
                    $usage->release();
                }

                throw $error;
            } catch (Throwable $error) {
                $this->account($row);
                if ($error instanceof DomainException && $error->getMessage() === 'restricted') {
                    $this->restrict($inputs, $params);
                }

                throw $error;
            }

            $this->account($row);

            return $answer;
        };

        $candidates = $this->discover($inputs, $call);
        throw_if(hrtime(true) >= $deadline, DomainException::class, 'failed');
        $this->recheck($row, $record);
        $kept = array_values(array_filter($candidates, fn (Candidate $candidate): bool => ! $this->withheld($row, $candidate->values['linkedin'])));

        return new LookupOutcome($kept === [] ? EnrichmentStatus::NoMatch : EnrichmentStatus::Review, $kept);
    }

    public function selfSaving(Model $record, Candidate $candidate): array
    {
        return [];
    }

    private function recheck(Enrichment $row, Model $record): void
    {
        $actor = $row->requested_by === null ? null : User::query()->find($row->requested_by);
        throw_unless($actor && EnrichmentAccess::offered($actor, $row->workspace_id), DomainException::class, 'forbidden');
        $fresh = $record->newQuery()->whereKey($record->getKey())->first();
        throw_unless($fresh, DomainException::class, 'record_missing');
        throw_if($this->inputs($actor, $fresh)?->fingerprint() !== $row->inputs_fingerprint, DomainException::class, 'stale');
    }

    private function account(Enrichment $row): void
    {
        $row->increment('lookups');
        if ($this->client->lastCost() > 0) {
            $row->increment('cost_micro', $this->client->lastCost());
        }
    }

    private function withheld(Enrichment $row, string $url): bool
    {
        return $this->suppressions->suppressed($url)
            || array_intersect($row->dismissed ?? [], $this->suppressions->digests($url)) !== [];
    }

    /** @param array<string, string> $params */
    private function restrict(LookupInputs $inputs, array $params): void
    {
        if (isset($params['url'])) {
            $this->suppressions->suppress($params['url']);

            return;
        }

        if (isset($params['email'])) {
            $this->suppressions->suppress($inputs->email);

            return;
        }

        $this->suppressions->suppress($inputs->personId, $inputs->email, $inputs->name);
    }

    private function company(People $person): ?string
    {
        $person->loadMissing('company');
        if (! $person->company) {
            return null;
        }

        $person->company->loadMissing('customAttributeValues.customAttribute');
        $field = $person->company->customAttributes()->active()->where('code', CompanyField::LINKEDIN->value)
            ->where('type', CompanyField::LINKEDIN->getFieldType())->first();
        $links = $field ? $person->company->getCustomAttributeValue($field) : [];
        foreach ($links ?? [] as $url) {
            if (preg_match('~^https://(?:www\.)?linkedin\.com/company/([a-z0-9][a-z0-9-]*)/?$~iD', $url, $match)) {
                return 'https://www.linkedin.com/company/'.Str::lower($match[1]);
            }
        }

        return null;
    }

    /**
     * @param  Closure(TregEndpoint, array<string, string>, int): ?array<array-key, mixed>  $call
     * @return list<Candidate>
     */
    private function discover(LookupInputs $inputs, Closure $call): array
    {
        throw_if(trim($inputs->email) === '', UnexpectedValueException::class);
        $company = $inputs->company === null ? null : $this->url($inputs->company, 'company');

        foreach (['lite', 'standard'] as $n => $mode) {
            $profile = $call(TregEndpoint::DescovoIdentity, ['email' => $inputs->email, 'mode' => $mode], $n);
            if ($profile !== null) {
                return [$this->rank($profile, $inputs->name, $company, null)['candidate']];
            }
        }

        if ($inputs->name === null || $this->nameTokens($inputs->name) === null) {
            return [];
        }

        $params = ['search' => $inputs->name, 'page' => '1'];
        $unfiltered = $this->shortlist($call(TregEndpoint::PilotHarvestSearch, $params, 0), 3);
        $filtered = $company === null ? [] : $this->shortlist($call(TregEndpoint::PilotHarvestSearch, $params + ['currentCompany' => $company], 1), 1);
        $ranked = [];
        foreach (array_values(array_unique([...$filtered, ...$unfiltered])) as $n => $url) {
            $profile = $this->suppressions->suppressed($url) ? null : $this->profile($call, $url, $n);
            if ($profile !== null) {
                $ranked[] = $this->rank($profile, $inputs->name, $company, $url);
            }
        }

        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_column(array_slice($ranked, 0, 3), 'candidate');
    }

    /**
     * @param  Closure(TregEndpoint, array<string, string>, int): ?array<array-key, mixed>  $call
     * @return array<array-key, mixed>|null
     */
    private function profile(Closure $call, string $url, int $n): ?array
    {
        try {
            return $call(TregEndpoint::PilotHarvestProfile, ['url' => $url], $n);
        } catch (DomainException $error) {
            throw_unless($error->getMessage() === 'restricted', $error);

            return null;
        }
    }

    /**
     * @param  array<array-key, mixed>|null  $urls
     * @return list<string>
     */
    private function shortlist(?array $urls, int $limit): array
    {
        if ($urls === null) {
            return [];
        }

        throw_if($urls === [] || ! array_is_list($urls), UnexpectedValueException::class);

        return array_map(fn (mixed $url): string => $this->url($url, 'in'), array_slice($urls, 0, $limit));
    }

    /**
     * @param  array<array-key, mixed>  $profile
     * @return array{score: int, candidate: Candidate}
     */
    private function rank(array $profile, ?string $name, ?string $company, ?string $requestedUrl): array
    {
        $url = $this->url($profile['url'] ?? null, 'in');
        throw_if($requestedUrl !== null && $url !== $requestedUrl, UnexpectedValueException::class);

        $score = 0;
        $evidence = $requestedUrl === null ? [['key' => 'email']] : [];
        $profileName = $this->text($profile['name'] ?? null);
        $expected = $this->nameTokens($name);
        if ($expected !== null) {
            $actual = $this->nameTokens($profileName);
            $score += (int) ($actual === $expected);
            $evidence[] = ['key' => match (true) {
                $actual === null => 'name_missing',
                $actual === $expected => 'name_match',
                default => 'name_conflict',
            }];
        }

        $current = isset($profile['company_url']) ? $this->url($profile['company_url'], 'company') : null;
        $past = $this->pastCompanies($profile['past_companies'] ?? []);
        if ($company !== null) {
            $score += $current === $company || array_key_exists($company, $past) ? 2 : 0;
            $evidence[] = match (true) {
                $current === $company => ['key' => 'company_current'],
                isset($past[$company]) => ['key' => 'company_former', 'company' => $past[$company]],
                array_key_exists($company, $past) => ['key' => 'company_former_unnamed'],
                default => ['key' => 'company_none'],
            };
        }

        return ['score' => $score, 'candidate' => new Candidate(
            id: (string) Str::uuid(),
            values: ['linkedin' => $url],
            profile: array_filter([
                'name' => $profileName,
                'title' => $this->text($profile['title'] ?? null),
                'company' => $this->text($profile['company'] ?? null),
            ], is_string(...)),
            evidence: $evidence,
        )];
    }

    /** @return array<string, string|null> */
    private function pastCompanies(mixed $companies): array
    {
        throw_if(! is_array($companies) || ! array_is_list($companies), UnexpectedValueException::class);
        $past = [];
        foreach ($companies as $company) {
            throw_unless(is_array($company), UnexpectedValueException::class);
            $past[$this->url($company['url'] ?? null, 'company')] = $this->text($company['name'] ?? null);
        }

        return $past;
    }

    private function text(mixed $value): ?string
    {
        throw_if($value !== null && (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')), UnexpectedValueException::class);

        return $value === null || trim($value) === '' ? null : trim($value);
    }

    /** @return array{string, string}|null */
    private function nameTokens(?string $name): ?array
    {
        $normalized = Normalizer::normalize(mb_convert_case($name ?? '', MB_CASE_FOLD, 'UTF-8'), Normalizer::NFKD);
        $plain = preg_replace('/\p{M}+/u', '', $normalized ?: '');
        preg_match_all('/[\p{L}\p{N}]+/u', $plain ?? '', $tokens);

        return count($tokens[0]) < 2 ? null : [$tokens[0][0], array_last($tokens[0])];
    }

    private function url(mixed $value, string $path): string
    {
        throw_unless(is_string($value), UnexpectedValueException::class);
        throw_unless(preg_match("~\Ahttps?://(?:www\.)?linkedin\.com/{$path}/([^/?#]+)/?(?:[?#][^\s\x00-\x1f]*)?\z~i", $value, $matches), UnexpectedValueException::class);
        $identifier = rawurldecode($matches[1]);
        throw_unless(preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}\p{M}-]*\z/u', $identifier), UnexpectedValueException::class);

        return "https://www.linkedin.com/{$path}/".rawurlencode(mb_convert_case($identifier, MB_CASE_FOLD, 'UTF-8'));
    }
}
