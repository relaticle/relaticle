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
    public const array COLUMNS = ['name' => 'name', 'company' => 'company_id'];

    /**
     * @param  array<string, string>  $targets
     * @return list<array{target: string, before: mixed, after: string|null, rule: string, at: string, candidate: string}>
     */
    public function execute(User $actor, Enrichment $row, Model $record, Candidate $candidate, array $targets, bool $allOrNothing = false): array
    {
        abort_unless(($record instanceof People || $record instanceof Company) && $actor->can('update', $record), 403);
        $locked = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
        $locked->setRelation('customAttributeValues', $locked->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
        $open = array_diff($row->kind->handler()->open($locked, $candidate), $row->writtenTargets());
        $chosen = array_intersect_key($candidate->values, array_flip($open), $targets);
        $values = $this->valid($locked, array_filter(
            $chosen,
            fn (string $value, string $target): bool => $target !== 'company' || $this->owned($locked, $value),
            ARRAY_FILTER_USE_BOTH,
        ));
        throw_if($allOrNothing && count($values) !== count($chosen), DomainException::class, 'stale');
        if ($values === []) {
            return [];
        }

        $before = $this->current($locked, array_keys($values));
        $data = $this->data($values);
        if ($data !== []) {
            CustomAttributes::writing(WriteSource::Enrichment, static fn (): mixed => DB::transaction(
                static fn (): bool => $locked->update(CustomAttributeMerger::merge($locked, $data)),
            ), $actor);
        }

        $at = now()->toIso8601ZuluString();
        $entries = array_map(static fn (string $target): array => [
            'target' => $target, 'before' => $before[$target], 'after' => isset(Enrichment::IMAGES[$target]) ? null : $values[$target],
            'rule' => $targets[$target], 'at' => $at, 'candidate' => $candidate->id,
        ], array_keys($values));
        $row->update(['written' => [...$row->writtenEntries(), ...$entries]]);
        foreach (array_intersect_key($values, Enrichment::IMAGES) as $target => $url) {
            dispatch(new StoreEnrichedPhoto($row->getKey(), $row->workspace_id, $candidate->id, $url, $target))->afterCommit();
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

    private function owned(People|Company $record, string $company): bool
    {
        return $record instanceof People
            && Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $record->workspace_id)->whereKey($company)->exists();
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function valid(People|Company $record, array $values): array
    {
        $attributes = $this->attributes($values);
        $entity = $record instanceof People ? CrmEntity::People : CrmEntity::Company;
        $rules = new ValidCustomAttributes($record->workspace_id, $entity->value, $record->getKey())->toRules($attributes);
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
        foreach (array_diff_key($values, self::COLUMNS, Enrichment::IMAGES) as $target => $value) {
            $attributes[$target] = $target === 'linkedin' ? [$value] : $value;
        }

        return $attributes;
    }

    /**
     * @param  list<string>  $targets
     * @return array<string, mixed>
     */
    private function current(People|Company $record, array $targets): array
    {
        $current = [];
        foreach ($targets as $target) {
            $current[$target] = isset(self::COLUMNS[$target]) ? $record->getAttribute(self::COLUMNS[$target]) : null;
        }

        return $current;
    }
}
