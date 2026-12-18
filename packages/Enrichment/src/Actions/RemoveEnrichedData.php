<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributeMerger;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Kinds\PeopleLinkedIn;
use Relaticle\Enrichment\LinkedInUrl;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Suppressions;

final readonly class RemoveEnrichedData
{
    private const array FOUND_BY_ADDRESS_OR_LINK = ['email', 'finder', 'link', 'link_renamed'];

    public function __construct(private Suppressions $suppressions, private PeopleLinkedIn $people) {}

    public function execute(User $user, Model $record): void
    {
        abort_unless($record instanceof People || $record instanceof Company, 403);

        resolve(CurrentWorkspace::class)->within($record->workspace_id, function () use ($user, $record): void {
            abort_unless($user->can('update', $record), 403);
            $images = DB::transaction(fn (): array => $this->clear($user, $record));

            // Only the files enrichment stored go, so a logo the favicon job fetched stays.
            foreach ($images as $target => $uuids) {
                $record->media()->where('collection_name', Enrichment::IMAGES[$target]->value)->whereIn('uuid', $uuids)
                    ->get()
                    ->each->delete();
            }
        });
    }

    /** @return array<string, list<string>> */
    private function clear(User $user, People|Company $record): array
    {
        // Rows before the record, in the order the lookup job and apply take them, or two writers deadlock.
        $rows = Enrichment::query()->forRecord($record)->orderBy('id')->lockForUpdate()->get();
        $locked = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
        $locked->setRelation('customAttributeValues', $locked->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
        $entries = $rows->flatMap(static fn (Enrichment $row): array => $row->written ?? [])->all();
        if ($locked instanceof People && $rows->contains(static fn (Enrichment $row): bool => in_array($row->kind, EnrichmentKind::lookups(), true))) {
            $this->block($locked, $rows, $entries);
        }

        $this->undo($user, $locked, $entries);
        $this->restrict($locked, $rows);

        $images = [];
        foreach ($entries as $entry) {
            if (isset(Enrichment::IMAGES[$entry['target']]) && is_string($entry['after'])) {
                $images[$entry['target']][] = $entry['after'];
            }
        }

        return $images;
    }

    /**
     * @param  Collection<int, Enrichment>  $rows
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function block(People $person, Collection $rows, array $entries): void
    {
        $found = $rows->flatMap(static fn (Enrichment $row): array => $row->candidates ?? [])
            ->filter(static fn (array $candidate): bool => in_array($candidate['evidence'][0]['key'] ?? null, self::FOUND_BY_ADDRESS_OR_LINK, true))
            ->all();

        $this->suppressions->suppress(...$this->people->identity($person), ...array_map(LinkedInUrl::profile(...), [
            ...array_column(array_filter($entries, static fn (array $entry): bool => $entry['target'] === 'linkedin'), 'after'),
            ...array_map(static fn (array $candidate): mixed => $candidate['values']['linkedin'] ?? null, $found),
        ]));
    }

    /** @param array<int, array<string, mixed>> $entries */
    private function undo(User $user, People|Company $record, array $entries): void
    {
        $data = [];
        foreach ($entries as $entry) {
            $target = $entry['target'];
            $column = WriteEnrichedValues::COLUMNS[$target] ?? null;
            if ($column !== null && $record->getAttribute($column) === $entry['after']) {
                $data[$column] = $entry['before'];
            } elseif ($column === null && ! isset(Enrichment::IMAGES[$target]) && $this->holds($record, $target, $entry['after'])) {
                $data['custom_attributes'][$target] = $entry['before'];
            }
        }

        if ($data !== []) {
            CustomAttributes::writing(WriteSource::User, static fn (): bool => $record->update(CustomAttributeMerger::merge($record, $data)), $user);
        }
    }

    private function holds(People|Company $record, string $code, mixed $after): bool
    {
        $attribute = $record->customAttributeValues->pluck('customAttribute')
            ->first(static fn (mixed $attribute): bool => $attribute instanceof CustomAttribute && $attribute->code === $code);
        $current = $attribute instanceof CustomAttribute ? $record->getCustomAttributeValue($attribute) : null;
        $current = $current instanceof CarbonInterface ? $current->toDateString() : $current;

        return $current === $after || (is_array($current) && array_values($current) === [$after]);
    }

    /** @param Collection<int, Enrichment> $rows */
    private function restrict(People|Company $record, Collection $rows): void
    {
        foreach ($rows as $row) {
            EnrichmentUsage::release($row->id);
        }

        Enrichment::query()->forRecord($record)->whereKey($rows->modelKeys())->update([
            'status' => EnrichmentStatus::Restricted, 'error' => 'removed', 'candidates' => null, 'profile' => null, 'written' => null,
        ]);
    }
}
