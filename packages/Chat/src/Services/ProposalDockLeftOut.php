<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use Illuminate\Support\Arr;
use Relaticle\Chat\Enums\ProposalEntity;

/**
 * Which steps of a plan are left out, and why: a step that links to a left-out one goes with it and says so.
 *
 * @phpstan-type Named array{name: string, count: int, entities: string}
 */
final readonly class ProposalDockLeftOut
{
    /** @var array<string, array<string, mixed>> */
    private array $steps;

    /** @var array<string, list<string>> */
    private array $taken;

    /** @var array<string, string> */
    private array $links;

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    public function __construct(private ProposalDock $dock, array $steps)
    {
        $this->steps = array_column($steps, null, 'id');
        $this->taken = $dock->leftOutDependents();
        $this->links = $this->links();
    }

    /**
     * @return array{isLeftOut: bool, isOut: bool, taken: array{note: string, keep: string, steps: list<string>}|null}
     */
    public function of(string $stepId): array
    {
        $isLeftOut = $this->isLeftOut($stepId);
        $roots = $this->taken[$stepId] ?? [];

        return [
            'isLeftOut' => $isLeftOut,
            'isOut' => $isLeftOut || $roots !== [],
            'taken' => $roots === [] ? null : ['note' => $this->note($stepId, $roots), 'keep' => $this->keepLabel($roots), 'steps' => $roots],
        ];
    }

    /**
     * @param  non-empty-list<string>  $roots
     */
    private function note(string $stepId, array $roots): string
    {
        $linkedId = $this->links[$stepId] ?? $roots[0];
        $linked = $this->named($linkedId);
        $entity = $this->steps[$stepId]['entityNoun'];

        if ($this->isLeftOut($linkedId)) {
            return trans_choice(':name is left out, so this :entity is left out too. It links to :name.|These :count :entities are left out, so this :entity is left out too. It links to them.', $linked['count'], ['name' => $linked['name'], 'entity' => $entity, 'count' => $linked['count'], 'entities' => $linked['entities']]);
        }

        return trans_choice(':name is left out with :roots, so this :entity is left out too. It links to :name.|These :count :entities are left out with :roots, so this :entity is left out too. It links to them.', $linked['count'], ['name' => $linked['name'], 'roots' => $this->names($this->taken[$linkedId] ?? []), 'entity' => $entity, 'count' => $linked['count'], 'entities' => $linked['entities']]);
    }

    /**
     * @param  non-empty-list<string>  $roots
     */
    private function keepLabel(array $roots): string
    {
        if (count($roots) > 1) {
            return __('Keep :names', ['names' => $this->names($roots)]);
        }

        $kept = $this->named($roots[0]);

        return trans_choice('Keep :name|Keep these :count :entities', $kept['count'], ['name' => $kept['name'], 'count' => $kept['count'], 'entities' => $kept['entities']]);
    }

    /**
     * @param  list<string>  $ids
     */
    private function names(array $ids): string
    {
        return Arr::join(array_map(function (string $id): string {
            $named = $this->named($id);

            return $named['name'] !== '' ? $named['name'] : "{$named['count']} {$named['entities']}";
        }, $ids), ', ', ' '.__('and').' ');
    }

    /**
     * @return Named
     */
    private function named(string $stepId): array
    {
        $step = $this->steps[$stepId] ?? null;

        if ($step === null) {
            return ['name' => '', 'count' => 1, 'entities' => ''];
        }

        $count = $step['isBatch'] ? count($step['items']) : 1;

        return [
            'name' => match (true) {
                $count > 1 => '',
                $step['isBatch'] => (string) ($step['items'][0]['label'] ?? $step['summary']),
                default => (string) $step['name'],
            },
            'count' => $count,
            'entities' => ProposalEntity::from((string) $step['entity_type'])->plural($count),
        ];
    }

    private function isLeftOut(string $stepId): bool
    {
        return in_array($stepId, $this->dock->state->leftOutSteps, true);
    }

    /**
     * Each step a left-out step takes with it, mapped to the step it links to directly, which is
     * left out itself or taken in turn.
     *
     * @return array<string, string>
     */
    private function links(): array
    {
        $leftOut = $this->dock->state->leftOutSteps;
        $out = [...$leftOut, ...array_keys($this->taken)];
        $links = [];

        foreach ($this->dock->planSteps() as $step) {
            $stepId = (string) $step->getKey();

            if (! isset($this->taken[$stepId])) {
                continue;
            }

            $dependencyIds = resolve(ProposalPlanService::class)->dependencyIds($step);
            $direct = [...array_intersect($dependencyIds, $leftOut), ...array_intersect($dependencyIds, $out)];
            $links[$stepId] = $direct[0] ?? $this->taken[$stepId][0];
        }

        return $links;
    }
}
