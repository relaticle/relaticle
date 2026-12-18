<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Actions\Company\CreateCompany;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Suppressions;

final readonly class ApplyEnrichments
{
    public function __construct(
        private Suppressions $suppressions,
        private WriteEnrichedValues $write,
        private CreateCompany $createCompany,
        private FillMappedAttributes $fillMapped,
    ) {}

    /**
     * @param  list<array{id: string, candidate_id?: string|null, fields?: list<string>, company?: array{action: string, id?: string}}>  $items
     * @return list<array{id: string, row: Enrichment|null, error: string|null}>
     */
    public function execute(User $user, array $items): array
    {
        $workspaceId = resolve(CurrentWorkspace::class)->get()?->getKey();
        abort_unless(is_string($workspaceId) && EnrichmentAccess::offered($user, $workspaceId), 403);
        abort_if($items === [] || count($items) > RequestEnrichments::MAX_ITEMS, 422);

        return array_map(function (array $item) use ($user): array {
            try {
                $row = DB::transaction(fn (): Enrichment => $this->apply($user, $item))->refresh();
            } catch (DomainException $error) {
                return ['id' => $item['id'], 'row' => Enrichment::query()->lookups()->find($item['id']), 'error' => $error->getMessage()];
            }

            return ['id' => $item['id'], 'row' => $row, 'error' => null];
        }, $items);
    }

    /** @param array{id: string, candidate_id?: string|null, fields?: list<string>, company?: array{action: string, id?: string}} $item */
    private function apply(User $user, array $item): Enrichment
    {
        $row = Enrichment::query()->lookups()->whereKey($item['id'])->lockForUpdate()->first();
        throw_unless($row instanceof Enrichment, DomainException::class, 'not_found');
        if ($row->status === EnrichmentStatus::Applied) {
            return $row;
        }

        throw_if($row->status === EnrichmentStatus::Restricted, DomainException::class, 'restricted');
        throw_unless($row->status === EnrichmentStatus::Review, DomainException::class, 'stale');
        $person = $row->kind->model()::query()->whereKey($row->record_id)->lockForUpdate()->first();
        throw_unless($person instanceof People || $person instanceof Company, DomainException::class, 'record_missing');
        throw_if($user->cannot('update', $person), DomainException::class, 'forbidden');

        $candidate = $this->candidate($row, $item['candidate_id'] ?? null);
        $person->setRelation('customAttributeValues', $person->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
        $handler = $row->kind->handler();
        $inputs = $handler->inputs($user, $person);
        throw_unless($inputs instanceof LookupInputs && $inputs->matches($row->inputs_fingerprint), DomainException::class, 'stale');
        throw_if($this->suppressions->suppressed($candidate->values['linkedin'] ?? null), DomainException::class, 'restricted');

        $waiting = array_values(array_diff($handler->open($person, $candidate), $row->writtenTargets()));
        $choice = $item['company'] ?? null;
        $decided = array_values(array_intersect($waiting, [...($item['fields'] ?? $waiting), ...($choice === null ? [] : ['company'])]));
        if ($choice === null && ($candidate->values['company'] ?? null) === '') {
            $decided = array_values(array_diff($decided, ['company']));
        }

        $candidate = $this->company($user, $candidate, $decided, $choice);
        $writing = ($choice['action'] ?? null) === 'none' ? array_diff($decided, ['company']) : $decided;

        try {
            $entries = $this->write->execute($user, $row, $person, $candidate, array_fill_keys($writing, 'review'), isset($item['fields']));
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('stale');
        }

        $refused = array_values(array_diff($writing, array_column($entries, 'target')));
        $left = array_values(array_unique([...array_diff($waiting, $decided), ...$refused]));
        $row->update([
            'status' => $left === [] ? EnrichmentStatus::Applied : EnrichmentStatus::Review,
            'candidates' => $left === [] ? null : [$candidate->withValues(array_intersect_key($candidate->values, array_flip(['linkedin', ...$left])))->toArray()],
            'profile' => EnrichmentField::stored($row->kind, $candidate->fields),
            'error' => $refused === [] ? null : 'invalid',
            ...($left === [] ? [] : ['inputs_fingerprint' => $handler->inputs($user, $person->fresh() ?? $person)?->fingerprint() ?? $row->inputs_fingerprint]),
        ]);
        $this->fillMapped->execute($row, $person);

        return $row;
    }

    /**
     * @param  list<string>  $decided
     * @param  array{action: string, id?: string}|null  $choice
     */
    private function company(User $user, Candidate $candidate, array $decided, ?array $choice): Candidate
    {
        if ($choice === null || $choice['action'] === 'none' || ! in_array('company', $decided, true)) {
            return $candidate;
        }

        $id = $choice['action'] === 'create'
            ? $this->createdCompany($user, $candidate)
            : (Company::query()->whereKey($choice['id'] ?? '')->value('id') ?? throw new DomainException('not_found'));

        return $candidate->withValues([...$candidate->values, 'company' => $id]);
    }

    private function createdCompany(User $user, Candidate $candidate): string
    {
        throw_if($user->cannot('create', Company::class), DomainException::class, 'forbidden');
        $name = $candidate->profile['company'] ?? null;
        throw_unless(is_string($name) && $name !== '', DomainException::class, 'stale');

        return $this->createCompany->execute($user, ['name' => $name])->getKey();
    }

    private function candidate(Enrichment $row, ?string $id): Candidate
    {
        $candidates = $row->candidates ?? [];
        $chosen = $id === null && count($candidates) === 1
            ? $candidates[0]
            : array_find($candidates, static fn (array $candidate): bool => $candidate['id'] === $id);
        throw_unless(is_array($chosen), DomainException::class, 'stale');

        return Candidate::from($chosen);
    }
}
