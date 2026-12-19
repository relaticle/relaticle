<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use Closure;
use Filament\Forms\Components\Concerns\CanBeLengthConstrained;
use Filament\Forms\Components\Concerns\HasPlaceholder;
use Filament\Forms\Components\Field;

final class PromptEditor extends Field
{
    use CanBeLengthConstrained;
    use HasPlaceholder;

    protected string $view = 'enrichment::prompt-editor';

    /** @var list<array{path: string, label: string, icon: string, children?: list<array{path: string, label: string, icon: string}>}>|Closure */
    private array|Closure $variables = [];

    /** @param list<array{path: string, label: string, icon: string, children?: list<array{path: string, label: string, icon: string}>}>|Closure $variables */
    public function variables(array|Closure $variables): static
    {
        $this->variables = $variables;

        return $this;
    }

    /** @return list<array{path: string, label: string, icon: string, children?: list<array{path: string, label: string, icon: string}>}> */
    public function getVariables(): array
    {
        /** @var list<array{path: string, label: string, icon: string, children?: list<array{path: string, label: string, icon: string}>}> */
        return $this->evaluate($this->variables);
    }

    /** @return list<array{path: string, label: string, icon: string, children?: list<array{path: string, label: string, icon: string}>}> */
    public function getVariablesWithIcons(): array
    {
        $leaf = static fn (array $node): array => [
            'path' => $node['path'],
            'label' => $node['label'],
            'icon' => svg($node['icon'], 'fi-icon fi-size-md size-menu-icon')->toHtml(),
        ];

        return array_map(static fn (array $node): array => [
            ...$leaf($node),
            ...(isset($node['children']) ? ['children' => array_map($leaf, $node['children'])] : []),
        ], $this->getVariables());
    }

    /** @return array<string, string> */
    public function getTexts(): array
    {
        return [
            'useVariable' => __('enrichment::enrichment.autofill.use_variable'),
            'search' => __('enrichment::enrichment.autofill.search_variables'),
            'noMatches' => __('enrichment::enrichment.autofill.no_variables'),
            'settings' => __('enrichment::enrichment.autofill.variable.settings'),
            'fallback' => __('enrichment::enrichment.autofill.variable.fallback'),
            'example' => __('enrichment::enrichment.autofill.variable.example'),
            'change' => __('enrichment::enrichment.autofill.variable.change'),
            'remove' => __('enrichment::enrichment.autofill.variable.remove'),
            'noFallback' => __('enrichment::enrichment.autofill.variable.no_fallback'),
            'unknown' => __('enrichment::enrichment.autofill.variable.unknown'),
            'back' => __('enrichment::enrichment.autofill.variable.back'),
        ];
    }
}
