<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Enums\CrmEntity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Data;

final class EnrollmentInput extends Data
{
    /** @param array<string, array<string, mixed>> $overrides */
    public function __construct(
        public readonly CrmEntity $sourceType,
        public readonly string $sourceId,
        public readonly ?string $target = null,
        public readonly ?string $recipientId = null,
        public readonly ?string $address = null,
        public readonly ?string $ownerId = null,
        public readonly array $overrides = [],
    ) {}

    public static function checked(CrmEntity $type, string $id, mixed $row): self
    {
        $validated = Validator::make(['row' => $row], [
            'row' => ['array:ownerId,recipientId,address,target,overrides'],
            'row.ownerId' => ['nullable', 'string'],
            'row.recipientId' => ['nullable', 'string'],
            'row.target' => ['nullable', 'string'],
            'row.address' => ['nullable', 'string'],
            'row.overrides' => ['array'],
        ])->validate();

        return self::from(['sourceType' => $type, 'sourceId' => $id, ...$validated['row']]);
    }

    /** @return list<Step> */
    public function steps(Definition $definition): array
    {
        if ($this->overrides === []) {
            return $definition->steps;
        }

        Validator::make(['edits' => $this->overrides], [
            'edits' => ['array:'.implode(',', array_column($definition->steps, 'id'))],
            'edits.*' => ['array:title,notes,gap,unit'],
            'edits.*.title' => ['sometimes', 'required', 'string', 'max:255'],
            'edits.*.notes' => ['string', 'max:10000'],
            'edits.*.gap' => ['sometimes', 'required', 'integer', 'between:0,365'],
            'edits.*.unit' => ['sometimes', 'required', 'string', Rule::in(Step::UNITS)],
        ])->validate();

        return array_map(fn (Step $step): Step => isset($this->overrides[$step->id])
            ? Step::from([...$step->toArray(), ...$this->overrides[$step->id]])
            : $step, $definition->steps);
    }
}
