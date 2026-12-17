<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Console\Commands;

use App\Actions\Company\CreateCompany;
use App\Actions\People\CreatePeople;
use App\Actions\People\UpdatePeople;
use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributes\CustomAttributeInput;
use App\Support\CustomAttributes\CustomAttributeOptionMap;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Relaticle\Cloud\Admin\Metrics\GoodUserFacts;
use Relaticle\Cloud\Admin\Metrics\GoodUsersQuery;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\EmailIntegration\Support\CompanyDomainMatcher;
use Relaticle\EmailIntegration\Support\PersonEmailMatcher;
use Relaticle\EmailIntegration\Support\PublicSuffixList;

#[Signature('cloud:sync-good-users {--force : Write the changes; without it the command only reports them}')]
#[Description('Copy every good user into the Relaticle HQ workspace as a person')]
final class SyncGoodUsersCommand extends Command
{
    public const string OUTREACH = 'outreach';

    public const string RELATIONSHIP = 'relationship';

    private Workspace $hq;

    /** @var array<string, string> */
    private array $planLabels = [];

    /** @var array{ids: array<string, list<string>>, labels: list<string>} */
    private array $planOptions;

    public function __construct(
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly PersonEmailMatcher $people,
        private readonly CompanyDomainMatcher $companies,
        private readonly PublicSuffixList $publicSuffixList,
        private readonly CustomAttributeInput $customAttributeInput,
        private readonly CustomAttributeOptionMap $optionMap,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $hq = Workspace::query()->find(config('hq.workspace_id'));

        if (! $hq instanceof Workspace || ! $hq->owner instanceof User) {
            $this->components->error('Set RELATICLE_HQ_WORKSPACE_ID to the Relaticle HQ workspace.');

            return self::FAILURE;
        }

        [$missing, $options] = $this->missingFields($hq);

        if ($missing !== []) {
            $this->components->error('Create these custom attributes in HQ first: '.implode(', ', $missing).'.');

            return self::FAILURE;
        }

        if ($options !== []) {
            $this->components->warn('Add or disambiguate these HQ options: '.implode(', ', $options).'.');

            if ($this->option('force')) {
                return self::FAILURE;
            }
        }

        $this->hq = $hq;
        $owner = $hq->owner;
        $owner->setRelation('currentWorkspace', $hq);
        $users = GoodUsersQuery::make($hq, CarbonImmutable::parse((string) config('hq.signed_up_since')))->get();

        Auth::setUser($owner);

        try {
            $rows = $this->currentWorkspace->within($hq, fn (): array => $this->byPerson($users)
                ->map(fn (array $group): array => $this->sync($group['person'], $group['accounts'], $owner, $options !== []))
                ->values()
                ->all());
        } finally {
            Auth::forgetUser();
        }

        $this->table(['Accounts', 'Person', 'Company', 'Plan'], $rows);
        if ($options !== []) {
            $this->components->warn('Plan preview only. Nothing was written.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('%d good %s. %s', $users->count(), Str::plural('user', $users->count()), $this->option('force') ? 'HQ is up to date.' : 'Nothing was written. Run with --force to write.'));

        return self::SUCCESS;
    }

    /**
     * @return array{list<string>, list<string>}
     */
    private function missingFields(Workspace $hq): array
    {
        $expected = [
            (new People)->getMorphClass() => [PeopleField::EMAILS->value, ...GoodUserFacts::CODES, self::OUTREACH],
            (new Company)->getMorphClass() => [CompanyField::DOMAINS->value, self::RELATIONSHIP],
        ];

        $requiredOptions = [
            (new People)->getMorphClass() => [...GoodUserFacts::options(), self::OUTREACH => ['Not contacted']],
            (new Company)->getMorphClass() => [self::RELATIONSHIP => ['Customer', 'User']],
        ];
        $missing = [];
        $options = [];

        foreach ($expected as $entityType => $codes) {
            $present = CustomAttribute::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $hq->getKey())
                ->where('entity_type', $entityType)
                ->active()
                ->whereIn('code', $codes)
                ->with('options')
                ->get()
                ->keyBy('code');

            foreach (array_diff($codes, $present->keys()->all()) as $code) {
                $missing[] = "{$entityType}.{$code}";
            }

            $map = $this->optionMap->fromFields($present);
            foreach ($requiredOptions[$entityType] as $code => $labels) {
                foreach ($labels as $label) {
                    if (isset($map[$code]) && $this->optionMap->idFor($map[$code], $label) === null) {
                        $options[] = "{$entityType}.{$code}: {$label}";
                    }
                }
            }

            if ($present->has(GoodUserFacts::PLAN)) {
                $this->planOptions = $map[GoodUserFacts::PLAN];
                $this->planLabels = $present[GoodUserFacts::PLAN]->options->pluck('name', 'id')->all();
            }
        }

        return [$missing, $options];
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<string, array{person: ?People, accounts: Collection<int, User>}>
     */
    private function byPerson(Collection $users): Collection
    {
        $groups = collect();

        foreach ($users as $user) {
            $person = $this->people->firstMatching($user->email, $this->hq->getKey());
            $key = $person instanceof People ? (string) $person->getKey() : 'new:'.Str::lower($user->email);
            $group = $groups->get($key, ['person' => $person, 'accounts' => collect()]);
            $group['accounts']->push($user);
            $groups->put($key, $group);
        }

        return $groups;
    }

    /**
     * @param  Collection<int, User>  $accounts
     * @return array{string, string, string, string}
     */
    private function sync(?People $person, Collection $accounts, User $owner, bool $previewOnly): array
    {
        $facts = GoodUserFacts::of($accounts);
        $emails = $accounts->pluck('email')->implode(', ');
        $plan = (string) $facts[GoodUserFacts::PLAN];
        $current = $person instanceof People ? $this->currentFields($person) : [];
        $previousId = $current[GoodUserFacts::PLAN] ?? null;
        $previous = $this->planLabels[$previousId] ?? null;
        $change = $previous !== null && $previousId !== $this->optionMap->idFor($this->planOptions, $plan) ? "{$previous} -> {$plan}" : $plan;

        if ($previewOnly) {
            return [$emails, $person instanceof People ? 'existing' : 'new', '', $change];
        }

        $fields = $this->normalize((new People)->getMorphClass(), $facts);
        $user = $accounts->sortByDesc(fn (User $account): string => (string) $account->created_at)->first();

        if (! $person instanceof People) {
            [$company, $companyNote] = $this->companyFor($user, $accounts, $owner);

            if ($this->option('force')) {
                resolve(CreatePeople::class)->execute($owner, [
                    'name' => trim($user->name),
                    'company_id' => $company?->getKey(),
                    'custom_attributes' => [
                        ...$fields,
                        ...$this->normalize((new People)->getMorphClass(), [PeopleField::EMAILS->value => [$user->email], self::OUTREACH => 'Not contacted']),
                    ],
                ]);
            }

            return [$emails, 'new', $companyNote, $change];
        }

        $changed = array_filter(
            $fields,
            fn (mixed $value, string $code): bool => $this->comparable($value) !== ($current[$code] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );
        $name = $this->nameFor($person, $user);
        $updates = [...($name === null ? [] : ['name' => $name]), ...($changed === [] ? [] : ['custom_attributes' => $changed])];

        if ($updates !== [] && $this->option('force')) {
            resolve(UpdatePeople::class)->execute($owner, $person, $updates);
        }

        $updated = [...($name === null ? [] : ["name to {$name}"]), ...array_keys($changed)];

        return [$emails, $updated === [] ? 'unchanged' : 'updates '.implode(', ', $updated), 'kept', $change];
    }

    private function nameFor(People $person, User $user): ?string
    {
        $name = trim($user->name);

        if (filter_var(trim($person->name), FILTER_VALIDATE_EMAIL) === false || $name === '' || filter_var($name, FILTER_VALIDATE_EMAIL) !== false) {
            return null;
        }

        return $name;
    }

    /**
     * @param  Collection<int, User>  $accounts
     * @return array{?Company, string}
     */
    private function companyFor(User $user, Collection $accounts, User $owner): array
    {
        $host = $this->companies->host(Str::after($user->email, '@'));

        if ($host === '' || $this->companies->skippedHosts($this->hq->getKey())->contains($host)) {
            return [null, 'none (personal email)'];
        }

        $existing = $this->companies->firstMatching($host, $this->hq->getKey());

        if ($existing instanceof Company) {
            return [$existing, $existing->name];
        }

        $name = ucfirst($this->publicSuffixList->registrableLabel($host) ?? Str::before($host, '.'));

        if (! $this->option('force')) {
            return [null, "new: {$name} ({$host})"];
        }

        $company = resolve(CreateCompany::class)->execute($owner, [
            'name' => $name,
            'custom_attributes' => $this->normalize((new Company)->getMorphClass(), [
                CompanyField::DOMAINS->value => [$host],
                self::RELATIONSHIP => $accounts->contains(fn (User $account): bool => (bool) $account->getAttribute('pays')) ? 'Customer' : 'User',
            ]),
        ]);

        return [$company, "new: {$name} ({$host})"];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function normalize(string $entityType, array $fields): array
    {
        return $this->customAttributeInput->normalize($this->hq->getKey(), $entityType, $fields, writeReadOnly: true);
    }

    /** @return array<string, mixed> */
    private function currentFields(People $person): array
    {
        return $person->customAttributeValues()
            ->whereHas('customAttribute', fn (Builder $field): Builder => $field->whereIn('code', GoodUserFacts::CODES))
            ->with('customAttribute')
            ->get()
            ->mapWithKeys(fn (CustomAttributeValue $value): array => [$value->customAttribute->code => $this->comparable($value->getValue())])
            ->all();
    }

    private function comparable(mixed $value): mixed
    {
        return match (true) {
            $value === null, $value === '', $value === [] => null,
            $value instanceof Collection => $this->comparable($value->all()),
            is_array($value) => collect($value)->map(fn (mixed $item): string => (string) $item)->sort()->values()->all(),
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            default => (string) $value,
        };
    }
}
