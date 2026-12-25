<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Enums\CrmEntity;
use App\Support\EmailAddress;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        public readonly ?int $previewAt = null,
        public readonly ?string $approval = null,
        public readonly ?string $restartAfter = null,
        public readonly ?string $mailboxId = null,
        public readonly ?string $startsOn = null,
    ) {}

    public static function checked(CrmEntity $type, string $id, mixed $row, ?int $previewAt = null, ?string $approval = null, ?string $restartAfter = null): self
    {
        $validated = Validator::make(['row' => $row], [
            'row' => ['array:ownerId,recipientId,address,target,overrides,mailboxId,startsOn'],
            'row.mailboxId' => ['nullable', 'ulid'],
            'row.startsOn' => ['nullable', 'date_format:Y-m-d'],
            'row.ownerId' => ['nullable', 'string'],
            'row.recipientId' => ['nullable', 'string'],
            'row.target' => ['nullable', 'string'],
            'row.address' => ['nullable', 'string'],
            'row.overrides' => ['array'],
        ])->validate();

        return self::from(['sourceType' => $type, 'sourceId' => $id, ...$validated['row'],
            'previewAt' => $previewAt, 'approval' => $approval, 'restartAfter' => $restartAfter]);
    }

    public function intent(string $versionId): string
    {
        $input = $this->toArray();
        $input['address'] = filled($this->address) ? EmailAddress::canonicalize($this->address) : null;
        $input['recipientId'] = $this->recipientId ?: null;
        $input['mailboxId'] = $this->mailboxId ?: null;
        $input['startsOn'] = $this->startsOn ?: null;
        foreach ($this->overrides as $id => $values) {
            if (isset($values['gap']) && filter_var($values['gap'], FILTER_VALIDATE_INT) !== false) {
                $input['overrides'][$id]['gap'] = (int) $values['gap'];
            }
        }

        return hash('sha256', json_encode([$versionId, Arr::sortRecursive($input)], JSON_THROW_ON_ERROR));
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
            'edits.*.gap' => ['sometimes', 'required', 'integer', 'between:0,'.Definition::MAX_WAIT_DAYS],
            'edits.*.unit' => ['sometimes', 'required', 'string', Rule::in(Step::UNITS)],
        ])->validate();

        return array_map(function (Step $step): Step {
            $edited = isset($this->overrides[$step->id]) ? Step::from([...$step->toArray(), ...$this->overrides[$step->id]]) : $step;
            if ($step->isUnattended() && $edited->toArray() !== $step->toArray()) {
                throw ValidationException::withMessages(['unattended' => __('sequences::authority.override')]);
            }

            return $edited;
        }, $definition->steps);
    }
}
