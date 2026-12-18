<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Rules\ValidCustomAttributes;
use App\Support\CustomAttributeMerger;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Jobs\StoreEnrichedPhoto;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class WriteEnrichedValues
{
    private const array COLUMNS = ['name' => 'name', 'company' => 'company_id'];

    private const string PHOTO = 'photo';

    /**
     * @param  array<string, string>  $targets
     * @return list<array{target: string, before: mixed, after: string|null, rule: string, at: string, candidate: string}>
     */
    public function execute(User $actor, Enrichment $row, Model $record, Candidate $candidate, array $targets, bool $allOrNothing = false): array
    {
        abort_unless($record instanceof People && $actor->can('update', $record), 403);
        $person = People::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
        $person->setRelation('customAttributeValues', $person->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
        $open = array_diff($row->kind->handler()->open($person, $candidate), $row->writtenTargets());
        $chosen = array_intersect_key($candidate->values, array_flip($open), $targets);
        $values = $this->valid($person, array_filter(
            $chosen,
            fn (string $value, string $target): bool => $target !== 'company' || $this->owned($person, $value),
            ARRAY_FILTER_USE_BOTH,
        ));
        throw_if($allOrNothing && count($values) !== count($chosen), DomainException::class, 'stale');
        if ($values === []) {
            return [];
        }

        $before = $this->current($person, array_keys($values));
        $data = $this->data($values);
        if ($data !== []) {
            CustomAttributes::writing(WriteSource::User, static fn (): mixed => DB::transaction(
                static fn (): bool => $person->update(CustomAttributeMerger::merge($person, $data)),
            ), $actor);
        }

        $at = now()->toIso8601ZuluString();
        $entries = array_map(static fn (string $target): array => [
            'target' => $target, 'before' => $before[$target], 'after' => $target === self::PHOTO ? null : $values[$target],
            'rule' => $targets[$target], 'at' => $at, 'candidate' => $candidate->id,
        ], array_keys($values));
        $row->update(['written' => [...$row->writtenEntries(), ...$entries]]);
        if (isset($values[self::PHOTO])) {
            dispatch(new StoreEnrichedPhoto($row->getKey(), $row->workspace_id, $candidate->id, $values[self::PHOTO]))->afterCommit();
        }

        return $entries;
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    private function data(array $values): array
    {
        $attributes = $this->attributes($values);
        $data = $attributes === [] ? [] : ['custom_attributes' => $attributes];
        foreach (array_intersect_key($values, self::COLUMNS) as $target => $value) {
            $data[self::COLUMNS[$target]] = $value;
        }

        return $data;
    }

    private function owned(People $person, string $company): bool
    {
        return Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $person->workspace_id)->whereKey($company)->exists();
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function valid(People $person, array $values): array
    {
        $attributes = $this->attributes($values);
        $rules = new ValidCustomAttributes($person->workspace_id, CrmEntity::People->value, $person->getKey())->toRules($attributes);
        $failed = validator(['custom_attributes' => $attributes], $rules)->errors()->keys();

        return array_diff_key($values, array_flip(array_map(static fn (string $key): string => explode('.', $key)[1] ?? '', $failed)));
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string|list<string>>
     */
    private function attributes(array $values): array
    {
        $attributes = [];
        foreach (array_diff_key($values, self::COLUMNS, [self::PHOTO => true]) as $target => $value) {
            $attributes[$target] = $target === 'linkedin' ? [$value] : $value;
        }

        return $attributes;
    }

    /**
     * @param  list<string>  $targets
     * @return array<string, mixed>
     */
    private function current(People $person, array $targets): array
    {
        $current = [];
        foreach ($targets as $target) {
            $current[$target] = isset(self::COLUMNS[$target]) ? $person->getAttribute(self::COLUMNS[$target]) : null;
        }

        return $current;
    }
}
