<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Support\EmailAddress;
use App\Support\LikePattern;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\Sequences\Data\Conversation;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentPreview;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\Variable;
use Relaticle\Sequences\Data\VariableContext;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class EnrollmentPreviewQuery
{
    public function __construct(private StepSchedule $schedule, private VariableValuesQuery $values, private MembersQuery $members, private AuthorityQuery $authority, private DeliveryQuery $delivery, private PlanTermsQuery $terms) {}

    public function preview(User $user, SequenceVersion $version, EnrollmentInput $input, ?AgentConnection $connection = null): EnrollmentPreview
    {
        return $this->previewMany($user, $version, [$input->sourceId => $input], $connection)[$input->sourceId];
    }

    public function matchesAudience(User $user, Enrollment $enrollment): bool
    {
        if ($user->currentWorkspace?->id !== $enrollment->workspace_id || $user->cannot('operate', Sequence::class)) {
            return false;
        }

        $id = $enrollment->target_id;
        $target = $this->sources($user, [$id => $enrollment->input()])[$id] ?? null;
        if (! $target instanceof Company && ! $target instanceof People && ! $target instanceof Opportunity) {
            return false;
        }
        $recipient = $enrollment->recipient_id;
        if ($recipient === null) {
            return $enrollment->address === null;
        }

        return isset($this->recipients($user, [$id => $target])[$id][$recipient])
            && ($enrollment->address === null || in_array($enrollment->address, $this->addresses($enrollment->workspace_id, [$recipient])[$recipient] ?? [], true));
    }

    /** @return array{Collection<string, User>, Collection<string, User>} */
    public function members(User $user): array
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $user->can('create', Task::class), 403);

        return $this->members->of($workspace);
    }

    /**
     * @param  array<string, EnrollmentInput>  $inputs
     * @return array<string, EnrollmentPreview>
     */
    public function previewMany(User $user, SequenceVersion $version, array $inputs, ?AgentConnection $connection = null): array
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $user->can('operate', Sequence::class), 403);
        abort_unless($version->workspace_id === $workspace->id && $version->exists, 404);
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspace->id)->findOrFail($version->sequence_id);
        abort_unless($user->can('enroll', $sequence), 403);
        $definition = $version->definition;
        [$members, $owners] = $this->members($user);
        $issues = $this->issues($sequence, $version, $members);

        $sources = $this->sources($user, $inputs);
        $targets = $choices = [];
        foreach ($inputs as $key => $input) {
            $choices[$key] = $this->choices($user, $sources[$key] ?? null);
            $target = $input->target ?? (count($choices[$key]) === 1 ? array_key_first($choices[$key]) : null);
            $targets[$key] = $target === null ? null : $choices[$key][$target] ?? null;
        }

        $options = $this->recipients($user, $targets);
        $fields = null;
        if (array_any($definition->steps, static fn (Step $step): bool => Variable::paths($step) !== [])) {
            $fields = $this->values->fields($workspace);
            $this->loadValues($inputs, $targets, $options);
        }
        $records = array_merge($sources, ...array_values($choices), ...array_values($options));
        [$labels, $addresses] = $this->recordDetails($user, $records);
        $starters = $this->starters($user, array_map(static fn (EnrollmentInput $input): array => ['owner' => $input->ownerId, 'mailbox' => $input->mailboxId], $inputs), $owners);
        $refusals = $this->authority->startRefusals($user, $version, $starters, $connection);
        $previews = [];
        foreach ($inputs as $key => $input) {
            $target = $targets[$key];
            $people = $target === null ? [] : $options[$target->getKey()] ?? [];
            $owner = $owners->get($starters[$key]['owner'] ?? '');
            $refused = array_map(static fn (string $reason): string => __("sequences::authority.$reason"), $refusals[$key] ?? []);
            $previews[$key] = $this->row($user, $input, $sources[$key] ?? null, $choices[$key], $target, $people, $labels, $addresses,
                $owner, $definition, $this->anchor($input, $definition), [...$issues, ...$refused], $fields);
        }

        return $this->withHistory($version, $inputs, $this->withDelivery($version, $previews));
    }

    // Mail leaves the mailbox of the run owner, so whoever holds the chosen mailbox owns the run.
    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, array{owner: ?string, mailbox: ?string}>  $chosen
     * @param  Collection<string, User>  $owners
     * @return array<TKey, array{owner: ?string, mailbox: ?string}>
     */
    private function starters(User $user, array $chosen, Collection $owners): array
    {
        $holders = $this->terms->holders($user->currentWorkspace->id, array_values(array_filter(array_column($chosen, 'mailbox'))));

        return array_map(static function (array $start) use ($user, $owners, $holders): array {
            $owner = $start['mailbox'] ? $holders[$start['mailbox']] ?? '' : $start['owner'] ?? $user->id;

            return ['owner' => $owners->has($owner) ? $owner : null, 'mailbox' => $start['mailbox'] ?: null];
        }, $chosen);
    }

    /**
     * What keeps everyone out, whoever they are.
     *
     * @return list<string>
     */
    public function refusals(User $user, SequenceVersion $version, ?string $mailboxId = null): array
    {
        [$members, $owners] = $this->members($user);
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $version->workspace_id)->findOrFail($version->sequence_id);
        $starters = $this->starters($user, [['owner' => null, 'mailbox' => $mailboxId]], $owners);
        $refused = $this->authority->startRefusals($user, $version, $starters, null)[0] ?? [];

        return [
            ...$this->issues($sequence, $version, $members),
            ...$starters[0]['owner'] === null ? [__('sequences::enroll.owner')] : [],
            ...array_map(static fn (string $reason): string => __("sequences::authority.$reason"), $refused),
        ];
    }

    /**
     * @param  Collection<string, User>  $members
     * @return list<string>
     */
    private function issues(Sequence $sequence, SequenceVersion $version, Collection $members): array
    {
        $issues = [];
        if ($sequence->published_version_id !== $version->id) {
            $issues[] = __('sequences::enroll.stale');
        } elseif (! $sequence->enabled) {
            $issues[] = __('sequences::enroll.disabled');
        }
        foreach ($version->definition->steps as $index => $step) {
            if ($step->assigneeId && ! $members->has($step->assigneeId)) {
                $issues[] = __('sequences::editor.invalid_member', ['position' => $index + 1]);
            }
        }

        return $issues;
    }

    private function anchor(EnrollmentInput $input, Definition $definition): CarbonImmutable
    {
        $now = now()->setTimestamp($input->previewAt ?? now()->getTimestamp());

        return blank($input->startsOn) ? $now : $now->max(Date::parse($input->startsOn, $definition->timezone));
    }

    /**
     * @param  array<string, EnrollmentInput>  $inputs
     * @param  array<string, Company|People|Opportunity|null>  $targets
     * @param  array<string, array<string, People>>  $options
     */
    private function loadValues(array $inputs, array $targets, array $options): void
    {
        $records = [];
        foreach (array_filter($targets) as $key => $target) {
            $records[$target::class][] = $target;
            $recipient = $options[$target->getKey()][$inputs[$key]->recipientId ?? ''] ?? null;
            if ($recipient instanceof People) {
                $records[People::class][] = $recipient;
            }
        }
        foreach ($records as $model => $rows) {
            new Collection($rows)->loadMissing(['customAttributeValues', ...($model === Company::class ? [] : ['company.customAttributeValues'])]);
        }
    }

    /**
     * @param  array<string, EnrollmentPreview>  $previews
     * @return array<string, EnrollmentPreview>
     */
    private function withDelivery(SequenceVersion $version, array $previews): array
    {
        $addresses = array_filter(array_column($previews, 'address'));
        $suppressed = $this->delivery->suppressed($version->workspace_id, $addresses);
        $unattended = $version->definition->sendsMail();
        $checks = $unattended ? $this->delivery->awaitingCheck($version->workspace_id, $addresses) : [];
        foreach ($previews as $key => $preview) {
            $isSuppressed = $preview->address !== null && isset($suppressed[$preview->address]);
            if (! $unattended) {
                $previews[$key] = $isSuppressed ? $preview->noticed(__('sequences::work.suppressed_notice')) : $preview;

                continue;
            }
            $previews[$key] = $preview->refused(...array_map(static fn (string $reason): string => __("sequences::authority.$reason"), array_filter([
                $isSuppressed ? 'suppressed' : null,
                in_array($preview->address, $checks, true) ? 'reply_check' : null,
            ])));
        }

        return $previews;
    }

    /**
     * @param  array<string, EnrollmentInput>  $inputs
     * @param  array<string, EnrollmentPreview>  $previews
     * @return array<string, EnrollmentPreview>
     */
    private function withHistory(SequenceVersion $version, array $inputs, array $previews): array
    {
        $history = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $version->workspace_id)
            ->where(function (Builder $query) use ($previews, $version): void {
                $targets = array_filter(array_column($previews, 'target'));
                $query->where('sequence_id', $version->sequence_id)->whereIn('target_id', array_column($targets, 'id'))
                    ->whereIn('target_type', array_unique(array_map(static fn (Model $target): string => $target->getMorphClass(), $targets)))
                    ->orWhere(static function (Builder $query) use ($previews): void {
                        $query->whereNull('ended_at')->where(static fn (Builder $query): Builder => $query
                            ->whereIn('recipient_id', array_column(array_column($previews, 'recipient'), 'id'))
                            ->orWhereIn('address', array_filter(array_column($previews, 'address'))));
                    });
            })->oldest('ended_at')->orderBy('id')->get();

        $open = $ended = $people = $addresses = [];
        foreach ($history as $row) {
            $key = "$row->sequence_id:$row->target_type:$row->target_id:$row->recipient_id";
            if ($row->ended_at) {
                $ended[$key] = $row->id;

                continue;
            }
            $open[$key] = $row->id;
            $people[(string) $row->recipient_id] = $addresses[(string) $row->address] = true;
        }
        foreach ($previews as $id => $preview) {
            $asked = $preview->lacksAddress() ? $preview->refused(__('sequences::enroll.choose_address')) : $preview;
            if ($preview->reasons || ! $preview->target) {
                $previews[$id] = $asked;

                continue;
            }
            $person = $preview->recipient?->id;
            // A run without a recipient follows the record itself, so it counts for everyone linked to the record.
            $record = $version->sequence_id.':'.$preview->target->getMorphClass().':'.$preview->target->getKey().':';
            $key = $record.$person;
            $running = $open[$key] ?? $open[$record] ?? null;
            $finished = $ended[$key] ?? $ended[$record] ?? null;
            if ($running !== null) {
                $previews[$id] = $preview->duplicate($running);
            } elseif ($finished !== $inputs[$id]->restartAfter) {
                $previews[$id] = $asked->needsRestart($finished);
            } elseif ($asked->reasons) {
                $previews[$id] = $asked;
            } else {
                $overlap = ($person && isset($people[$person])) || ($preview->address && isset($addresses[$preview->address]));
                $previews[$id] = $preview->withOverlap($overlap);
                $open[$key] = '';
                $people[(string) $person] = $addresses[(string) $preview->address] = true;
            }
        }

        return $previews;
    }

    /**
     * @param  list<string>  $excluded
     * @return array<string, array<string, string>>
     */
    public function search(User $user, string $term, array $excluded): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $matches = [];
        foreach (CrmEntity::cases() as $type) {
            if ($user->cannot('viewAny', $type->model())) {
                continue;
            }
            $title = $type->titleColumn();
            $records = $type->model()::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace->id)
                ->where($title, 'ilike', '%'.LikePattern::escape($term).'%')->whereNotIn('id', $excluded)->orderBy($title)->limit(5)->get();
            foreach ($records as $record) {
                if ($user->can('view', $record)) {
                    $matches[$type->value][$record->getKey()] = $record;
                }
            }
        }

        [$labels] = $this->recordDetails($user, array_merge(...array_values($matches)));

        return array_map(static fn (array $records): array => array_intersect_key($labels, $records), $matches);
    }

    /**
     * @param  array<string, EnrollmentInput>  $inputs
     * @return array<string, Model>
     */
    private function sources(User $user, array $inputs): array
    {
        $workspaceId = $user->currentWorkspace->id;
        $sources = [];
        foreach (CrmEntity::cases() as $type) {
            $rows = array_filter($inputs, static fn (EnrollmentInput $input): bool => $input->sourceType === $type);
            if (! $rows || $user->cannot('viewAny', $type->model())) {
                continue;
            }
            $query = $type->model()::query()->withoutGlobalScope(WorkspaceScope::class)
                ->where('workspace_id', $workspaceId)->whereKey(array_column($rows, 'sourceId'));
            if ($type === CrmEntity::People) {
                $query->with('media');
            }
            if (! in_array($type, CrmEntity::linkable(), true)) {
                foreach (CrmEntity::linkable() as $linked) {
                    $query->with([$linked->relationName() => static fn (Relation $relation): Builder => $relation->getQuery()
                        ->when($linked === CrmEntity::People, static fn (Builder $query): Builder => $query->with('media'))
                        ->withoutGlobalScope(WorkspaceScope::class)->where($linked->table().'.workspace_id', $workspaceId)]);
                }
            }
            $records = $query->get()->keyBy('id');
            foreach ($rows as $key => $input) {
                $source = $records->get($input->sourceId);
                if ($source && $user->can('view', $source)) {
                    $sources[$key] = $source;
                }
            }
        }

        return $sources;
    }

    /** @return array<string, Company|People|Opportunity> */
    private function choices(User $user, ?Model $source): array
    {
        if ($source instanceof People || $source instanceof Company || $source instanceof Opportunity) {
            return [$source->getMorphClass().':'.$source->getKey() => $source];
        }
        $choices = [];
        if ($source instanceof Task || $source instanceof Note) {
            foreach (CrmEntity::linkable() as $type) {
                foreach ($source->getRelation($type->relationName()) as $record) {
                    if ($user->can('view', $record)) {
                        $choices[$type->value.':'.$record->getKey()] = $record;
                    }
                }
            }
        }

        return $choices;
    }

    /**
     * @param  array<string, Company|People|Opportunity|null>  $targets
     * @return array<string, array<string, People>>
     */
    private function recipients(User $user, array $targets): array
    {
        $companies = $people = $opportunities = [];
        foreach ($targets as $target) {
            if ($target instanceof People) {
                $people[$target->id][$target->id] = $target;
            } elseif ($target instanceof Company) {
                $companies[] = $target->id;
            } elseif ($target instanceof Opportunity && $target->contact_id) {
                $opportunities[$target->contact_id][] = $target->id;
            }
        }
        if (! $companies && ! $opportunities) {
            return $people;
        }
        $matches = People::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace->id)
            ->where(fn (Builder $query): Builder => $query->whereIn('company_id', $companies)->orWhereIn('id', array_keys($opportunities)))
            ->with('media')->orderBy('name')->get();
        foreach ($matches as $person) {
            if ($user->cannot('view', $person)) {
                continue;
            }
            if (in_array($person->company_id, $companies, true)) {
                $people[$person->company_id][$person->id] = $person;
            }
            foreach ($opportunities[$person->id] ?? [] as $id) {
                $people[$id][$person->id] = $person;
            }
        }

        return $people;
    }

    /**
     * @param  array<string, Model>  $records
     * @return array{array<string, string>, array<string, list<string>>}
     */
    private function recordDetails(User $user, array $records): array
    {
        $records = collect($records)->keyBy('id');
        $addresses = $this->addresses($user->currentWorkspace->id, array_keys($records->whereInstanceOf(People::class)->all()));
        $labels = $records->map(static fn (Model $record): string => $record->getAttribute(CrmEntity::from($record->getMorphClass())->titleColumn()))->all();

        return [$this->distinguish($user, $labels, $records->pluck('company_id', 'id')->all(), $addresses), $addresses];
    }

    /**
     * @param  Collection<int, Enrollment>  $rows
     * @return array<string, string>
     */
    public function progressLabels(User $user, Collection $rows): array
    {
        $labels = $rows->pluck('protected_values.target', 'id')->all();
        if (count(array_unique($labels)) === count($labels)) {
            return $labels;
        }

        $opportunities = $rows->where('target_type', CrmEntity::Opportunity->value);
        $companies = Opportunity::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace->id)
            ->whereKey($opportunities->pluck('target_id')->all())->pluck('company_id', 'id');
        $companyIds = $opportunities->mapWithKeys(static fn (Enrollment $row): array => [$row->id => $companies->get($row->target_id)]);
        $targets = $rows->pluck('target_id', 'id');

        return $this->distinguish($user, $labels, $companyIds->all(), identities: $targets->diff($targets->duplicates())->all());
    }

    public function recipientLabel(User $user, Enrollment $row): ?string
    {
        $name = $row->protected_values['recipient'] ?? null;
        if ($name === null || ! $row->recipient_id || $row->recipient_id === $row->target_id) {
            return $name;
        }

        $namesake = Enrollment::query()->visibleTo($user)
            ->where('sequence_id', $row->sequence_id)
            ->where('target_type', $row->target_type)
            ->where('target_id', $row->target_id)
            ->whereNull('ended_at')
            ->whereRelation('run', 'state', '!=', 'pending')
            ->where('recipient_id', '!=', $row->recipient_id)
            ->where('protected_values->recipient', $name)
            ->where('address', $row->address)
            ->exists();

        return $namesake ? $this->withIdentity($name, $row->recipient_id) : $name;
    }

    /**
     * @param  array<string, string>  $labels
     * @param  array<string, string|null>  $companyIds
     * @param  array<string, list<string>>  $addresses
     * @param  array<string, string>  $identities
     * @return array<string, string>
     */
    private function distinguish(User $user, array $labels, array $companyIds, array $addresses = [], array $identities = []): array
    {
        $counts = array_count_values($labels);
        $duplicates = array_filter($labels, static fn (string $label): bool => $counts[$label] > 1);
        if ($duplicates === []) {
            return $labels;
        }

        $companies = Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace->id)
            ->whereKey(array_values(array_filter(array_intersect_key($companyIds, $duplicates))))->get()
            ->filter(static fn (Company $company): bool => $user->can('view', $company))->pluck('name', 'id');
        foreach ($duplicates as $id => $name) {
            $detail = $addresses[$id][0] ?? $companies->get($companyIds[$id] ?? null);
            if ($detail) {
                $labels[$id] .= ' · '.$detail;
            }
        }
        $counts = array_count_values($labels);
        foreach ($duplicates as $id => $name) {
            if ($counts[$labels[$id]] > 1) {
                $labels[$id] = $this->withIdentity($labels[$id], $identities[$id] ?? $id);
            }
        }

        return $labels;
    }

    private function withIdentity(string $label, string $id): string
    {
        return $label.' · #'.substr($id, -6);
    }

    /**
     * @param  list<string>  $personIds
     * @return array<string, list<string>>
     */
    private function addresses(string $workspaceId, array $personIds): array
    {
        if ($personIds === []) {
            return [];
        }
        $values = CustomAttributeValue::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $workspaceId)->where('entity_type', CrmEntity::People->value)
            ->whereIn('entity_id', $personIds)
            ->whereHas('customAttribute', static fn (Builder $field): Builder => $field
                ->where('tenant_id', $workspaceId)->where('entity_type', CrmEntity::People->value)
                ->where('code', PeopleField::EMAILS->value)->where('active', true))
            ->get(['entity_id', 'json_value']);
        $addresses = [];
        foreach ($values as $value) {
            $emails = [];
            foreach ($value->json_value ?? [] as $item) {
                if (is_string($item) && filter_var(trim($item), FILTER_VALIDATE_EMAIL)) {
                    $emails[] = EmailAddress::canonicalize($item);
                }
            }
            $addresses[$value->getAttribute('entity_id')] = array_values(array_unique($emails));
        }

        return $addresses;
    }

    /**
     * @param  array<string, Company|People|Opportunity>  $choices
     * @param  array<string, People>  $people
     * @param  array<string, string>  $labels
     * @param  array<string, list<string>>  $addresses
     * @param  list<string>  $issues
     * @param  array<string, CustomAttribute>|null  $fields
     */
    private function row(User $user, EnrollmentInput $input, ?Model $source, array $choices, Company|People|Opportunity|null $target,
        array $people, array $labels, array $addresses, ?User $owner, Definition $definition, CarbonImmutable $anchor, array $issues, ?array $fields): EnrollmentPreview
    {
        if (! $source instanceof Model) {
            $issues[] = __('sequences::enroll.unavailable');
        } elseif ($choices === []) {
            $issues[] = __('sequences::enroll.unlinked');
        } elseif (! $target) {
            $issues[] = __('sequences::enroll.follow');
        }
        if (! $owner instanceof User) {
            $issues[] = __('sequences::enroll.owner');
        }
        $recipientId = $input->recipientId ?? ($target instanceof People ? $target->id : null);
        $recipient = $recipientId === null ? null : $people[$recipientId] ?? null;
        if (! $recipient && (filled($recipientId) || ($definition->needsRecipient() && $target instanceof Company))) {
            $issues[] = __('sequences::enroll.'.($target instanceof Company && ! $people ? 'no_person' : 'person'));
        }
        $options = $recipient === null ? [] : $addresses[$recipient->id] ?? [];
        // Null is an address nobody chose, so the only one is taken. An empty string is the choice to have none.
        $address = $input->address ?? (count($options) === 1 ? $options[0] : null);
        $address = filled($address) ? EmailAddress::canonicalize($address) : null;
        if ($address && ! in_array($address, $options, true)) {
            $issues[] = __('sequences::enroll.address_changed');
            $address = null;
        }
        foreach ($definition->steps as $index => $step) {
            if ($step->kind === 'update' && $target && $step->entity !== $target->getMorphClass()) {
                $issues[] = __('sequences::record.wrong_entity', ['position' => $index + 1, 'entity' => __('sequences::record.a_'.$step->entity)]);
            }
        }
        $dates = [];
        try {
            $steps = Conversation::steps($definition, $input->steps($definition));
            $dates = $this->schedule->forecast($anchor, $steps, $definition);
        } catch (ValidationException $error) {
            $steps = Conversation::steps($definition, $definition->steps);
            $issues[] = $error->errors()['unattended'][0] ?? __('sequences::enroll.invalid');
        }
        [$rendered, $baselines] = $target && $owner instanceof User
            ? $this->personalized($user, new VariableContext($target, $recipient, $address, $owner, $definition->timezone, $dates), $steps, $fields)
            : [[], []];
        $choice = match (true) {
            $people && ! $recipient => ['recipient.', __('sequences::enroll.person')],
            $options && $address === null && blank($input->address) => ['recipient.email', __('sequences::enroll.choose_address')],
            default => null,
        };
        $issues = array_values(array_unique([...$issues, ...$this->missing($steps, $rendered, $choice)]));

        return new EnrollmentPreview(
            $source instanceof Model ? $labels[$source->getKey()] : __('sequences::enroll.unavailable'),
            $target, $recipient, $address, $owner,
            array_map(static fn (Model $record): string => CrmEntity::from($record->getMorphClass())->label().' · '.$labels[$record->getKey()], $choices),
            array_map(static fn (People $person): string => $labels[$person->id], $people), $options, $dates, $steps, $issues,
            rendered: $rendered, baselines: $baselines, mailboxId: $input->mailboxId ?: null, addressChosen: $input->address !== null,
        );
    }

    /**
     * @param  list<Step>  $steps
     * @param  array<string, CustomAttribute>|null  $fields
     * @return array{array<string, PreparedStep>, array<string, array{value: mixed, text: ?string}>}
     */
    public function personalized(User $user, VariableContext $context, array $steps, ?array $fields = null): array
    {
        $rendered = $baselines = [];
        $values = $this->values->values($user, $context, $steps, fields: $fields);
        foreach ($steps as $step) {
            if ($step->subject === '' && $step->body === '' && $step->attachments === []) {
                continue;
            }
            $rendered[$step->id] = PreparedStep::render($step, $values[$step->id] ?? []);
            $baselines += $rendered[$step->id]->values;
        }

        return [$rendered, $baselines];
    }

    /**
     * @param  list<Step>  $steps
     * @param  array<string, PreparedStep>  $rendered
     * @param  array{string, string}|null  $choice  the variables an open choice leaves empty, and the text that asks for it
     * @return list<string>
     */
    private function missing(array $steps, array $rendered, ?array $choice): array
    {
        $missing = [];
        foreach ($steps as $index => $step) {
            $texts = isset($rendered[$step->id]) ? $rendered[$step->id]->reasonTexts() : [];
            foreach ($texts as $key => $reason) {
                $missing[] = $choice && str_starts_with($rendered[$step->id]->reasons[$key]['path'], $choice[0])
                    ? $choice[1]
                    : __('sequences::variables.step_reason', ['position' => $index + 1, 'reason' => $reason]);
            }
        }

        return $missing;
    }
}
