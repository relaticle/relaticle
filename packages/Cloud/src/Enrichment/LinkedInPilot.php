<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Relaticle\Cloud\Enrichment\Data\LookupInputs;

final readonly class LinkedInPilot
{
    public const int LIMIT = 500;

    public function usageKey(People $person): string
    {
        return 'linkedin:'.$person->workspace_id.':'.now('UTC')->format('Y-m');
    }

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing') && config('relaticle.cloud') && config('hq.linkedin_simulation') === true
            && filled(config('hq.workspace_id')) && resolve(CurrentWorkspace::class)->get()?->getKey() === config('hq.workspace_id');
    }

    public function destination(User $user, People $person): ?string
    {
        if (! self::enabled() || config('hq.workspace_id') !== $person->workspace_id || $user->cannot('update', $person)) {
            return null;
        }

        $person->loadMissing('customAttributeValues.customAttribute');
        $field = $person->customAttributes()->active()->where('code', PeopleField::LINKEDIN->value)
            ->where('type', PeopleField::LINKEDIN->getFieldType())->first();

        return $field && blank($person->getCustomAttributeValue($field)) ? $field->getKey() : null;
    }

    public function inputs(User $user, People $person): ?LookupInputs
    {
        // The panel memoizes membership on the user, even across a multi-step lookup.
        $actor = $user->fresh();
        $destination = $actor ? $this->destination($actor, $person) : null;
        if ($destination === null) {
            return null;
        }

        $approval = $this->fixture($person);
        if (($approval['purpose'] ?? null) !== 'linkedin' || ! is_int($approval['expires'] ?? null) || $approval['expires'] <= now()->timestamp
            || blank($approval['participant'] ?? null) || blank($approval['evidence'] ?? null)) {
            return null;
        }

        $field = $person->customAttributes()->active()->where('code', PeopleField::EMAILS->value)->first();
        /** @var list<string>|null $addresses */
        $addresses = $field ? $person->getCustomAttributeValue($field) : [];
        $email = collect($addresses)->map(EmailAddress::canonicalize(...))->first(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) && $this->approved($email, $approval['email'] ?? null)
            && ! preg_match('/^(?:admin|billing|contact|hello|help|info|marketing|no-?reply|office|sales|support|team)(?:\+[^@]*)?@/i', $email));
        if ($email === null) {
            return null;
        }

        $name = $this->approved($person->name, $approval['name'] ?? null)
            && ! str_contains($person->name, '@') && preg_match('/\pL.*\s+.*\pL/u', $person->name) ? $person->name : null;

        $company = $name ? $this->company($person, $approval['company'] ?? null) : null;
        if ($this->suppressed($approval['participant'], $email, $name, $company)) {
            return null;
        }

        return new LookupInputs($approval['participant'], $approval['evidence'], $email, $name, $company, $destination);
    }

    /** @return array<string, mixed> */
    public function fixture(People $person): array
    {
        $file = Storage::disk(config('hq.linkedin_simulation_disk'))->json('private/linkedin-simulation.json');
        $approval = $file[$person->workspace_id][$person->getKey()] ?? [];
        if (! is_array($approval) || in_array($approval['participant'] ?? null, $file['withdrawn'] ?? [], true)) {
            return [];
        }

        return $approval;
    }

    public function suppressed(?string ...$values): bool
    {
        $keys = array_map($this->suppressionKey(...), array_filter($values, is_string(...)));

        return in_array(true, Cache::store('database')->many($keys), true);
    }

    public function suppress(string $value): void
    {
        Cache::store('database')->forever($this->suppressionKey($value), true);
    }

    private function suppressionKey(string $value): string
    {
        return 'linkedin:blocked:'.hash_hmac('sha256', $value, config('app.key'));
    }

    private function approved(?string $value, ?string $digest): bool
    {
        return $value !== null && $digest !== null && hash_equals($digest, hash_hmac('sha256', $value, config('app.key')));
    }

    private function company(People $person, ?string $digest): ?string
    {
        if (! $digest || ! $person->company) {
            return null;
        }

        $person->company->loadMissing('customAttributeValues.customAttribute');
        $field = $person->company->customAttributes()->active()->where('code', CompanyField::LINKEDIN->value)->first();
        $links = $field ? $person->company->getCustomAttributeValue($field) : [];
        foreach ($links ?? [] as $url) {
            if ($this->approved($url, $digest) && preg_match('~^https://(?:www\.)?linkedin\.com/company/([\w-]+)/?$~iD', $url, $match)) {
                return 'https://www.linkedin.com/company/'.Str::lower($match[1]);
            }
        }

        return null;
    }
}
