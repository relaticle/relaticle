<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Actions\People\UpdatePeople;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\People;
use App\Models\User;
use App\Rules\ValidCustomAttributes;
use App\Support\CurrentWorkspace;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Suppressions;

final readonly class ApplyEnrichments
{
    public function __construct(private Suppressions $suppressions, private UpdatePeople $update) {}

    /**
     * @param  list<array{id: string, candidate_id?: string|null}>  $items
     * @return list<array{id: string, row: Enrichment|null, error: string|null}>
     */
    public function execute(User $user, array $items): array
    {
        $workspaceId = resolve(CurrentWorkspace::class)->get()?->getKey();
        abort_unless(is_string($workspaceId) && EnrichmentAccess::offered($user, $workspaceId), 403);
        abort_if($items === [] || count($items) > RequestEnrichments::MAX_ITEMS, 422);

        return array_map(function (array $item) use ($user): array {
            try {
                $row = DB::transaction(fn (): Enrichment => $this->apply($user, $item['id'], $item['candidate_id'] ?? null));
            } catch (DomainException $error) {
                return ['id' => $item['id'], 'row' => Enrichment::query()->find($item['id']), 'error' => $error->getMessage()];
            }

            return ['id' => $item['id'], 'row' => $row, 'error' => null];
        }, $items);
    }

    private function apply(User $user, string $id, ?string $candidateId): Enrichment
    {
        $row = Enrichment::query()->whereKey($id)->lockForUpdate()->first();
        throw_unless($row instanceof Enrichment, DomainException::class, 'not_found');
        if ($row->status === EnrichmentStatus::Applied) {
            throw_unless(in_array($candidateId, [null, $row->written[0]['candidate'] ?? null], true), DomainException::class, 'stale');

            return $row;
        }

        throw_if($row->status === EnrichmentStatus::Restricted, DomainException::class, 'restricted');
        throw_unless($row->status === EnrichmentStatus::Review, DomainException::class, 'stale');
        $person = People::query()->whereKey($row->record_id)->lockForUpdate()->first();
        throw_unless($person instanceof People, DomainException::class, 'record_missing');
        throw_if($user->cannot('update', $person), DomainException::class, 'forbidden');

        $candidate = $this->candidate($row, $candidateId);
        $url = $candidate->values['linkedin'];
        $person->setRelation('customAttributeValues', $person->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
        $inputs = $row->kind->handler()->inputs($user, $person);
        throw_unless($inputs instanceof LookupInputs && $inputs->matches($row->inputs_fingerprint), DomainException::class, 'stale');
        throw_if($this->suppressions->suppressed($url), DomainException::class, 'restricted');
        if ($this->linked($person)) {
            $row->update(['status' => EnrichmentStatus::Applied, 'candidates' => null, 'error' => null]);

            return $row;
        }

        $attributes = ['linkedin' => [$url]];
        $data = ['custom_attributes' => $attributes];
        $rules = new ValidCustomAttributes($person->workspace_id, CrmEntity::People->value, $person->getKey());
        throw_if(validator($data, $rules->toRules($attributes))->fails(), DomainException::class, 'stale');

        try {
            $this->update->execute($user, $person, $data);
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('stale');
        }

        $row->update(['status' => EnrichmentStatus::Applied, 'candidates' => null, 'error' => null, 'written' => [[
            'target' => 'linkedin', 'before' => null, 'after' => $url, 'rule' => 'review',
            'at' => now()->toIso8601ZuluString(), 'candidate' => $candidate->id,
        ]]]);

        return $row;
    }

    private function linked(People $person): bool
    {
        $field = $person->customAttributes()->active()->where('code', PeopleField::LINKEDIN->value)->first();

        return $field !== null && filled($person->getCustomAttributeValue($field));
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
