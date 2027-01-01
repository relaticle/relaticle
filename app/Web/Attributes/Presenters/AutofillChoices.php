<?php

declare(strict_types=1);

namespace App\Web\Attributes\Presenters;

use App\Models\CustomAttribute;
use App\Support\IconPath;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Queries\RecordFactsQuery;

/**
 * What a member picks from while AI autofill is set up.
 *
 * @phpstan-type Variable array{path: string, label: string, icon: string}
 */
final readonly class AutofillChoices
{
    public function __construct(private RecordFactsQuery $facts) {}

    /**
     * @param  list<AutofillType>  $types
     * @return array<string, mixed>
     */
    public function of(CustomAttribute $attribute, array $types): array
    {
        return [
            'types' => array_map(static fn (AutofillType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'description' => $type->description(),
                'icon' => IconPath::for($type->icon()),
                'placeholder' => $type->placeholder(),
                'help' => $type->help(),
            ], $types),
            'variables' => array_map(fn (array $variable): array => [
                ...$this->drawn($variable),
                'children' => array_map($this->drawn(...), $variable['children'] ?? []),
            ], $this->facts->tree($attribute)),
            'limits' => ['prompt' => AutofillSetting::MAX_PROMPT, 'fallback' => AutofillSetting::MAX_FALLBACK],
        ];
    }

    /**
     * @param  Variable  $variable
     * @return Variable
     */
    private function drawn(array $variable): array
    {
        return ['path' => $variable['path'], 'label' => $variable['label'], 'icon' => IconPath::for($variable['icon'])];
    }
}
