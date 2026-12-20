<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\Company;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentPreview;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class EnrollmentPreviewQuery
{
    public function __construct(private StepSchedule $schedule) {}

    public function preview(User $user, SequenceVersion $version, EnrollmentInput $input): EnrollmentPreview
    {
        return $this->previewMany($user, $version, [$input->sourceId => $input])[$input->sourceId];
    }

    /**
     * @param  array<string, EnrollmentInput>  $inputs
     * @return array<string, EnrollmentPreview>
     */
    public function previewMany(User $user, SequenceVersion $version, array $inputs): array
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $user->can('viewAny', Sequence::class) && $user->can('create', Task::class), 403);
        abort_unless($version->workspace_id === $workspace->id && $version->exists, 404);
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspace->id)->findOrFail($version->sequence_id);
        $definition = $version->definition;
        $members = User::query()->memberOf($workspace)->get()->keyBy('id');
        $issues = [];
        if ($sequence->published_version_id !== $version->id) {
            $issues[] = __('sequences::enroll.stale');
        } elseif (! $sequence->enabled) {
            $issues[] = __('sequences::enroll.disabled');
        }
        foreach ($definition->steps as $index => $step) {
            if ($step->assigneeId && ! $members->has($step->assigneeId)) {
                $issues[] = __('sequences::editor.invalid_member', ['position' => $index + 1]);
            }
        }

        $sources = $this->sources($user, $inputs);
        $outreach = array_diff(array_column($definition->steps, 'kind'), ['task']) !== [];
        $targets = $choices = [];
        foreach ($inputs as $key => $input) {
            $choices[$key] = $this->choices($user, $sources[$key] ?? null);
            $target = $input->target ?? (count($choices[$key]) === 1 ? array_key_first($choices[$key]) : null);
            $targets[$key] = $choices[$key][$target] ?? null;
        }

        $options = $outreach ? $this->recipients($user, $targets) : [];
        $records = array_merge($sources, ...array_values($choices), ...array_values($options));
        [$labels, $addresses] = $this->recordDetails($user, $records);
        $anchor = now();
        $previews = [];
        foreach ($inputs as $key => $input) {
            $target = $targets[$key];
            $people = $options[$target?->getKey()] ?? [];
            $previews[$key] = $this->row($input, $sources[$key] ?? null, $choices[$key], $target, $people, $labels, $addresses,
                $members->get($input->ownerId ?? $user->id), $definition, $anchor, $issues, $outreach);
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
        $counts = array_count_values($labels);
        $duplicates = $records->filter(static fn (Model $record): bool => $counts[$labels[$record->getKey()]] > 1);
        if ($duplicates->isEmpty()) {
            return [$labels, $addresses];
        }

        $companies = Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace->id)
            ->whereKey($duplicates->pluck('company_id')->filter()->all())->get()
            ->filter(static fn (Company $company): bool => $user->can('view', $company))->pluck('name', 'id');
        foreach ($duplicates as $id => $record) {
            $detail = $addresses[$id][0] ?? $companies->get($record->company_id ?? null);
            if ($detail) {
                $labels[$id] .= ' · '.$detail;
            }
        }
        $counts = array_count_values($labels);
        foreach ($duplicates as $id => $record) {
            if ($counts[$labels[$id]] > 1) {
                $labels[$id] .= ' · #'.substr($id, -6);
            }
        }

        return [$labels, $addresses];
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
     */
    private function row(EnrollmentInput $input, ?Model $source, array $choices, Company|People|Opportunity|null $target,
        array $people, array $labels, array $addresses, ?User $owner, Definition $definition, CarbonImmutable $anchor, array $issues, bool $outreach): EnrollmentPreview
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
        $recipientId = $input->recipientId ?? ($outreach && $target instanceof People ? $target->id : null);
        $recipient = $people[$recipientId] ?? null;
        if (! $recipient && (filled($recipientId) || ($outreach && ($target instanceof Company || $target instanceof People)))) {
            $issues[] = __('sequences::enroll.'.($target instanceof Company && ! $people ? 'no_person' : 'person'));
        }
        $options = $addresses[$recipient?->id] ?? [];
        $address = filled($input->address) ? EmailAddress::canonicalize($input->address) : null;
        if ($address && ! in_array($address, $options, true)) {
            $issues[] = __('sequences::enroll.address_changed');
            $address = null;
        }
        $dates = [];
        try {
            $steps = $input->steps($definition);
            foreach ($steps as $step) {
                $anchor = $this->schedule->next($anchor, $step, $definition);
                $dates[$step->id] = $anchor;
            }
        } catch (ValidationException) {
            $steps = $definition->steps;
            $issues[] = __('sequences::enroll.invalid');
        }

        return new EnrollmentPreview(
            $source instanceof Model ? $labels[$source->getKey()] : __('sequences::enroll.unavailable'),
            $target, $recipient, $address, $owner,
            array_map(static fn (Model $record): string => CrmEntity::from($record->getMorphClass())->label().' · '.$labels[$record->getKey()], $choices),
            array_map(static fn (People $person): string => $labels[$person->id], $people), $options, $dates, $steps, $issues,
        );
    }
}
