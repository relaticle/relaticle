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
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Relaticle\Cloud\Admin\Enums\UserPlan;
use Relaticle\Cloud\Admin\Enums\UserSignal;
use Relaticle\Cloud\Admin\Metrics\GoodUsersQuery;
use Relaticle\Cloud\Admin\Metrics\UsageLine;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\EmailIntegration\Support\CompanyDomainMatcher;
use Relaticle\EmailIntegration\Support\PersonEmailMatcher;
use Relaticle\EmailIntegration\Support\PublicSuffixList;

#[Signature('cloud:sync-good-users {--force : Write the changes; without it the command only reports them}')]
#[Description('Copy every good user into the Relaticle HQ workspace as a person')]
final class SyncGoodUsersCommand extends Command
{
    public const string SIGNED_UP = 'signed_up';

    public const string LAST_ACTIVE = 'last_active';

    public const string PLAN = 'plan';

    public const string SIGNALS = 'signals';

    public const string USAGE = 'usage';

    public const string OUTREACH = 'outreach';

    public const string RELATIONSHIP = 'relationship';

    private Workspace $hq;

    /** @var array<string, string> */
    private array $syncedPeople = [];

    public function __construct(
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly PersonEmailMatcher $people,
        private readonly CompanyDomainMatcher $companies,
        private readonly PublicSuffixList $publicSuffixList,
        private readonly CustomAttributeInput $customAttributeInput,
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

        $missing = $this->missingFields($hq);

        if ($missing !== []) {
            $this->components->error('Create these custom attributes in HQ first: '.implode(', ', $missing).'.');

            return self::FAILURE;
        }

        $this->hq = $hq;
        $this->syncedPeople = [];
        $owner = $hq->owner;
        $owner->setRelation('currentWorkspace', $hq);
        $users = GoodUsersQuery::make(CarbonImmutable::parse((string) config('hq.signed_up_since')))->get()
            ->sortByDesc(fn (User $user): string => (string) $user->getAttribute('last_active'));

        Auth::setUser($owner);

        try {
            $rows = $this->currentWorkspace->within($hq, fn (): array => $users->map(fn (User $user): array => $this->sync($user, $owner))->all());
        } finally {
            Auth::forgetUser();
        }

        $this->table(['Email', 'Person', 'Company', 'Signals'], $rows);
        $this->components->info(sprintf('%d good %s. %s', count($rows), Str::plural('user', count($rows)), $this->option('force') ? 'HQ is up to date.' : 'Nothing was written. Run with --force to write.'));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function missingFields(Workspace $hq): array
    {
        $expected = [
            (new People)->getMorphClass() => [PeopleField::EMAILS->value, self::SIGNED_UP, self::LAST_ACTIVE, self::PLAN, self::SIGNALS, self::USAGE, self::OUTREACH],
            (new Company)->getMorphClass() => [CompanyField::DOMAINS->value, self::RELATIONSHIP],
        ];

        $missing = [];

        foreach ($expected as $entityType => $codes) {
            $present = CustomAttribute::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $hq->getKey())
                ->where('entity_type', $entityType)
                ->active()
                ->pluck('code')
                ->all();

            foreach (array_diff($codes, $present) as $code) {
                $missing[] = "{$entityType}.{$code}";
            }
        }

        return $missing;
    }

    /**
     * @return array{string, string, string, string}
     */
    private function sync(User $user, User $owner): array
    {
        $signals = implode(', ', array_map(fn (UserSignal $signal): string => $signal->getLabel(), UserSignal::of($user)));
        $fields = $this->normalize((new People)->getMorphClass(), $this->syncedFields($user));
        $person = $this->people->firstMatching($user->email, $this->hq->getKey());

        if (! $person instanceof People) {
            [$company, $companyNote] = $this->companyFor($user, $owner);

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

            return [$user->email, 'new', $companyNote, $signals];
        }

        if (isset($this->syncedPeople[$person->getKey()])) {
            return [$user->email, "skipped: same person as {$this->syncedPeople[$person->getKey()]}, active more recently", 'kept', $signals];
        }

        $this->syncedPeople[$person->getKey()] = $user->email;
        $changed = $this->changedFields($person, $fields);
        $name = $this->nameFor($person, $user);
        $updates = [...($name === null ? [] : ['name' => $name]), ...($changed === [] ? [] : ['custom_attributes' => $changed])];

        if ($updates !== [] && $this->option('force')) {
            resolve(UpdatePeople::class)->execute($owner, $person, $updates);
        }

        $updated = [...($name === null ? [] : ["name to {$name}"]), ...array_keys($changed)];

        return [$user->email, $updated === [] ? 'unchanged' : 'updates '.implode(', ', $updated), 'kept', $signals];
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
     * @return array<string, mixed>
     */
    private function syncedFields(User $user): array
    {
        $lastActive = $user->getAttribute('last_active');

        return [
            self::SIGNED_UP => $user->created_at?->toDateString(),
            self::LAST_ACTIVE => $lastActive === null ? null : CarbonImmutable::parse((string) $lastActive)->toDateString(),
            self::PLAN => UserPlan::of($user)->getLabel(),
            self::SIGNALS => array_map(fn (UserSignal $signal): string => $signal->getLabel(), UserSignal::of($user)),
            self::USAGE => UsageLine::describe($user),
        ];
    }

    /**
     * @return array{?Company, string}
     */
    private function companyFor(User $user, User $owner): array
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
                self::RELATIONSHIP => (bool) $user->getAttribute('pays') ? 'Customer' : 'User',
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
        return $this->customAttributeInput->normalize($this->hq->getKey(), $entityType, $fields);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function changedFields(People $person, array $fields): array
    {
        $current = $person->customAttributeValues()
            ->whereHas('customAttribute', fn (Builder $field): Builder => $field->whereIn('code', array_keys($fields)))
            ->with('customAttribute')
            ->get()
            ->mapWithKeys(fn (CustomAttributeValue $value): array => [$value->customAttribute->code => $this->comparable($value->getValue())]);

        return array_filter(
            $fields,
            fn (mixed $value, string $code): bool => $this->comparable($value) !== $current->get($code),
            ARRAY_FILTER_USE_BOTH,
        );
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
