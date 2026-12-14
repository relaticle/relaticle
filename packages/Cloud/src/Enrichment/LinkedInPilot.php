<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\EmailAddress;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Cloud\Enrichment\Data\LookupInputs;
use SensitiveParameter;

final readonly class LinkedInPilot
{
    public const int LIMIT = 500;

    public static function enabled(): bool
    {
        return self::configuredFor(resolve(CurrentWorkspace::class)->get()?->getKey());
    }

    public static function configuredFor(?string $workspaceId): bool
    {
        return $workspaceId === config('hq.workspace_id') && self::configured();
    }

    public static function configured(): bool
    {
        return app()->environment('production', 'testing')
            && config('relaticle.cloud') && config('hq.linkedin_live') === true
            && filled(config('hq.workspace_id'))
            && is_string(config('hq.treg_token')) && filled(config('hq.treg_token'))
            && filter_var(config('hq.treg_org'), FILTER_VALIDATE_INT) > 0
            && filter_var(config('hq.treg_daily_micro'), FILTER_VALIDATE_INT) > 0;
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
        if (EnrichmentAccess::connection($user) !== 'panel' && ! EnrichmentAccess::allowed($user)) {
            return null;
        }

        // The panel memoizes membership on the user, even across a multi-step lookup.
        $actor = $user->fresh();
        $destination = $actor ? $this->destination($actor, $person) : null;
        if ($destination === null) {
            return null;
        }

        $field = $person->customAttributes()->active()->where('code', PeopleField::EMAILS->value)->first();
        /** @var list<string>|null $addresses */
        $addresses = $field ? $person->getCustomAttributeValue($field) : [];
        $emails = array_map(EmailAddress::canonicalize(...), $addresses ?? []);
        $email = array_find($emails, fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL)
            && ! preg_match('/^(?:admin|billing|contact|hello|help|helpdesk|info|invoices?|marketing|no-?reply|office|sales|support|team)(?:\+[^@]*)?@/i', $email));
        if ($email === null || $this->withdrawn($person, $emails)) {
            return null;
        }

        $name = ! str_contains($person->name, '@') && preg_match('/\pL.*\s+.*\pL/u', $person->name) ? $person->name : null;
        $company = $name ? $this->company($person) : null;
        if ($this->suppressed($person->id, $name, $company, ...$emails)) {
            return null;
        }

        return new LookupInputs($person->id, $email, $name, $company, $destination);
    }

    /** @param list<string> $emails */
    private function withdrawn(People $person, array $emails): bool
    {
        $approvals = DB::table('linkedin_approvals')->where('workspace_id', $person->workspace_id);

        return (clone $approvals)->where(fn (Builder $query): Builder => $query->where('person_id', $person->id)
            ->orWhereIn('email', $this->digests($emails)))
            ->where(fn (Builder $query): Builder => $query->where('expires_at', '<=', now())
                ->orWhereIn('participant', $approvals->select('participant')->whereNotNull('withdrawn_at')))
            ->exists();
    }

    public function suppressed(?string ...$values): bool
    {
        return DB::table('linkedin_suppressions')->where('workspace_id', config('hq.workspace_id'))
            ->whereIn('digest', $this->digests(array_filter($values, is_string(...))))->exists();
    }

    /**
     * @param  array<array-key, string>  $values
     * @return list<string>
     */
    private function digests(array $values): array
    {
        $digests = [];
        foreach (Crypt::getAllKeys() as $key) {
            foreach ($values as $value) {
                $digests[] = $this->digest($value, $key);
            }
        }

        return $digests;
    }

    public function suppress(?string ...$values): void
    {
        DB::table('linkedin_suppressions')->insertOrIgnore(array_map(fn (string $value): array => [
            'workspace_id' => config('hq.workspace_id'), 'digest' => $this->digest($value, Crypt::getKey()),
        ], array_filter($values, is_string(...))));
    }

    private function digest(string $value, #[SensitiveParameter] string $appKey): string
    {
        $key = hash_hkdf('sha256', $appKey, 32, 'relaticle.linkedin.identity.v1');

        return hash_hmac('sha256', $value, $key);
    }

    private function company(People $person): ?string
    {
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
}
