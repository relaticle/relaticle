<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use App\Support\CurrentWorkspace;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Queries\EnrichmentsQuery;
use Relaticle\Enrichment\Suppressions;

final readonly class HandleEnrichment
{
    public function __construct(
        private RequestEnrichments $request,
        private RunEnrichments $run,
        private ApplyEnrichments $apply,
        private DismissEnrichments $dismiss,
        private EnrichmentsQuery $rows,
        private Suppressions $suppressions,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(User $user, EnrichmentOperation $operation, array $input, CreationSource $source): array
    {
        $workspaceId = resolve(CurrentWorkspace::class)->get()?->getKey();
        throw_unless(is_string($workspaceId), DomainException::class, 'forbidden');
        $rules = $operation->rules();
        $allowed = array_filter(array_keys($rules), static fn (string $key): bool => ! str_contains($key, '.'));
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['input' => __('enrichment::enrichment.unexpected')]);
        }

        $data = validator($input, $rules)->validate();
        if (($data['again'] ?? false) && count($data['ids']) !== 1) {
            throw ValidationException::withMessages(['again' => __('enrichment::enrichment.again_one')]);
        }

        return match ($operation) {
            EnrichmentOperation::Request => $this->items($user, $this->request->execute($user, EnrichmentKind::from($data['kind']), $data['record_ids'], $source)),
            EnrichmentOperation::Run => $this->items($user, $this->run->execute($user, $data['ids'], (bool) ($data['again'] ?? false))),
            EnrichmentOperation::Apply => $this->items($user, $this->apply->execute($user, $data['items'])),
            EnrichmentOperation::Dismiss => $this->items($user, $this->dismiss->execute($user, $data['ids'])),
            EnrichmentOperation::Get => $this->item($user, ['row' => $this->rows->find($user, $workspaceId, $data['id']) ?? throw new DomainException('not_found')]),
            EnrichmentOperation::List => $this->page($user, $workspaceId, $data),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function page(User $user, string $workspaceId, array $data): array
    {
        $page = $this->rows->paginate(
            $user,
            $workspaceId,
            isset($data['status']) ? EnrichmentStatus::from($data['status']) : null,
            isset($data['kind']) ? EnrichmentKind::from($data['kind']) : null,
            (int) ($data['per_page'] ?? 25),
            (int) ($data['page'] ?? 1),
        );

        return [
            ...$this->items($user, array_map(static fn (Enrichment $row): array => ['row' => $row], $page->items())),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'has_more' => $page->hasMorePages(),
        ];
    }

    /**
     * @param  array<int, array{row?: Enrichment|null, id?: string, record_id?: string, error?: string|null, inputs?: LookupInputs|null}>  $outcomes
     * @return array{items: list<array<string, mixed>>}
     */
    private function items(User $user, array $outcomes): array
    {
        return ['items' => array_map(fn (array $outcome): array => $this->item($user, $outcome), array_values($outcomes))];
    }

    /**
     * @param  array{row?: Enrichment|null, id?: string, record_id?: string, error?: string|null, inputs?: LookupInputs|null}  $outcome
     * @return array<string, mixed>
     */
    private function item(User $user, array $outcome): array
    {
        $row = $outcome['row'] ?? null;
        if (! $row instanceof Enrichment) {
            return array_filter(['id' => $outcome['id'] ?? null, 'record_id' => $outcome['record_id'] ?? null, 'error' => $outcome['error'] ?? null]);
        }

        $error = $outcome['error'] ?? $row->error;
        $item = [
            'id' => $row->id, 'kind' => $row->kind->value, 'record_id' => $row->record_id, 'status' => $row->status->value,
            ...($error === null ? [] : ['error' => $error]),
            ...($row->writtenTargets() === [] ? [] : ['written' => $row->writtenTargets()]),
        ];
        $settled = $row->status->inFlight() || $row->status === EnrichmentStatus::Restricted;
        if ($settled || in_array($outcome['error'] ?? null, ['not_eligible', 'record_missing', 'forbidden'], true)) {
            return $item;
        }

        $handler = $row->kind->handler();
        $inputs = array_key_exists('inputs', $outcome) ? $outcome['inputs'] : $this->inputs($user, $row);
        $current = $inputs instanceof LookupInputs && $inputs->matches($row->inputs_fingerprint);
        if ($row->status === EnrichmentStatus::Review) {
            return $current ? $this->withCandidates($item, $row) : ['error' => 'stale'] + $item;
        }

        if (! $current) {
            return $row->status->runnable() ? $item + ['error' => $inputs instanceof LookupInputs ? 'stale' : 'not_eligible'] : $item;
        }

        $allowance = EnrichmentGate::allowance($row->workspace_id, $user);

        return $item + ['disclosure' => array_filter([
            'notice' => __('enrichment::enrichment.live', ['limit' => $allowance]),
            'emails' => $inputs->emails ?: null, 'linkedin' => $inputs->linkedin, 'name' => $inputs->name, 'company' => $inputs->company,
            ...$handler->preview($inputs),
            'monthly_limit' => $allowance,
        ], static fn (mixed $value): bool => $value !== null)];
    }

    private function inputs(User $user, Enrichment $row): ?LookupInputs
    {
        $row->loadMissing('record');

        return $row->record instanceof Model ? $row->kind->handler()->inputs($user, $row->record) : null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function withCandidates(array $item, Enrichment $row): array
    {
        $candidates = array_filter(
            array_map(Candidate::from(...), $row->candidates ?? []),
            fn (Candidate $candidate): bool => ! $this->suppressions->suppressed(...array_values($candidate->values)),
        );
        if ($candidates === []) {
            return ['error' => 'restricted'] + $item;
        }

        return $item + ['candidates' => array_values(array_map(static fn (Candidate $candidate): array => [
            'id' => $candidate->id,
            'values' => array_diff_key($candidate->values, ['photo' => true]),
            'profile' => (object) $candidate->profile,
            'evidence' => array_map(
                static fn (array $evidence): string => __('enrichment::enrichment.evidence.'.$evidence['key'], $evidence),
                $candidate->evidence,
            ),
        ], $candidates))];
    }
}
