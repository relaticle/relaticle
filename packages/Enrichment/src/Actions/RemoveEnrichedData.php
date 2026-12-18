<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\MediaCollection;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Support\CustomAttributeMerger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Kinds\PeopleLinkedIn;
use Relaticle\Enrichment\LinkedInUrl;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Suppressions;

final readonly class RemoveEnrichedData
{
    public function __construct(private Suppressions $suppressions, private PeopleLinkedIn $people) {}

    public function execute(User $user, Model $record): void
    {
        abort_unless($record instanceof People && $user->can('update', $record), 403);

        $photos = DB::transaction(function () use ($user, $record): array {
            $person = People::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $person->setRelation('customAttributeValues', $person->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
            $rows = Enrichment::query()->forRecord($person)->lockForUpdate()->get();
            $entries = $rows->flatMap(static fn (Enrichment $row): array => $row->written ?? [])->all();

            $this->suppressions->suppress(...$this->people->identity($person), ...array_map(
                LinkedInUrl::profile(...),
                array_column(array_filter($entries, static fn (array $entry): bool => $entry['target'] === 'linkedin'), 'after'),
            ));
            $this->undo($user, $person, $entries);
            $this->restrict($person, $rows);

            return array_column(array_filter($entries, static fn (array $entry): bool => $entry['target'] === 'photo'), 'after');
        });

        $record->media()->where('collection_name', MediaCollection::Avatar->value)->whereIn('uuid', array_filter($photos, is_string(...)))
            ->get()
            ->each->delete();
    }

    /** @param array<int, array<string, mixed>> $entries */
    private function undo(User $user, People $person, array $entries): void
    {
        $data = [];
        foreach ($entries as $entry) {
            $target = $entry['target'];
            $column = WriteEnrichedValues::COLUMNS[$target] ?? null;
            if ($column !== null && $person->getAttribute($column) === $entry['after']) {
                $data[$column] = $entry['before'];
            } elseif ($column === null && $target !== 'photo' && $this->holds($person, $target, $entry['after'])) {
                $data['custom_attributes'][$target] = $entry['before'];
            }
        }

        if ($data !== []) {
            CustomAttributes::writing(WriteSource::User, static fn (): bool => $person->update(CustomAttributeMerger::merge($person, $data)), $user);
        }
    }

    private function holds(People $person, string $code, mixed $after): bool
    {
        $attribute = $person->customAttributeValues->pluck('customAttribute')
            ->first(static fn (mixed $attribute): bool => $attribute instanceof CustomAttribute && $attribute->code === $code);
        $current = $attribute instanceof CustomAttribute ? $person->getCustomAttributeValue($attribute) : null;

        return $current === $after || (is_array($current) && array_values($current) === [$after]);
    }

    /** @param Collection<int, Enrichment> $rows */
    private function restrict(People $person, Collection $rows): void
    {
        foreach ($rows as $row) {
            EnrichmentUsage::release($row->id);
        }

        Enrichment::query()->forRecord($person)->whereKey($rows->modelKeys())->update([
            'status' => EnrichmentStatus::Restricted, 'error' => 'restricted', 'candidates' => null, 'profile' => null, 'written' => null,
        ]);
    }
}
