<?php

declare(strict_types=1);

namespace Relaticle\Chat\Data;

use Spatie\LaravelData\Data;

/**
 * What the approval card remembers between two clicks. It comes back from the browser, so every reader checks an id
 * or an index in it against the member's own proposals.
 */
final class ProposalDockState extends Data
{
    /**
     * @param  list<string>  $excludedFields
     * @param  list<string>  $leftOutSteps
     * @param  array<string, list<int>>  $leftOutRows
     * @param  list<string>  $shownOverwrites
     */
    public function __construct(
        public ?string $pendingActionId = null,
        public ?string $activeStepId = null,
        public ?string $model = null,
        public int $cursor = 0,
        public array $excludedFields = [],
        public array $leftOutSteps = [],
        public array $leftOutRows = [],
        public ?string $editingFieldCode = null,
        public ?string $editingStepId = null,
        public array $shownOverwrites = [],
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'excludedFields' => ['array'],
            'excludedFields.*' => ['string'],
            'leftOutSteps' => ['array'],
            'leftOutSteps.*' => ['string'],
            'leftOutRows' => ['array'],
            'leftOutRows.*' => ['array'],
            'leftOutRows.*.*' => ['integer'],
            'shownOverwrites' => ['array'],
            'shownOverwrites.*' => ['string'],
        ];
    }
}
