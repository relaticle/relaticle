<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Management\Forms\Components;

use Filament\Forms\Components\Select;
use Relaticle\CustomAttributes\Collections\FieldTypeCollection;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class TypeField extends Select
{
    /**
     * Set up the component with a custom configuration.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->native(false)
            ->allowHtml()
            ->searchable()
            ->selectablePlaceholder(false)
            ->searchDebounce(300)
            ->searchPrompt(__('custom-attributes::custom-attributes.field.form.type_search_prompt'))
            ->noSearchResultsMessage(__('custom-attributes::custom-attributes.field.form.type_no_results'))
            ->searchingMessage(__('custom-attributes::custom-attributes.common.searching'))
            ->getSearchResultsUsing(fn (string $search): array => $this->getSearchResults($search))
            ->options(fn (): array => $this->getAllFormattedOptions());
    }

    /**
     * Get all formatted options.
     *
     * @return array<string, string>
     */
    protected function getAllFormattedOptions(): array
    {
        return $this->selectableTypes()
            ->mapWithKeys(fn (FieldTypeData $data): array => [$data->key => $this->getHtmlOption($data)])
            ->toArray();
    }

    /**
     * Get search results for the field types.
     *
     * @param  string  $search  The search query
     * @return array<string, string> The filtered and formatted options
     */
    public function getSearchResults(string $search): array
    {
        if (blank($search)) {
            return $this->getAllFormattedOptions();
        }

        $searchLower = mb_strtolower(trim($search));

        return $this->selectableTypes()
            ->filter(fn (FieldTypeData $data): bool => str_contains(mb_strtolower($data->label), $searchLower) ||
                   str_contains(mb_strtolower($data->key), $searchLower))
            ->mapWithKeys(fn (FieldTypeData $data): array => [$data->key => $this->getHtmlOption($data)])
            ->toArray();
    }

    /**
     * Render an HTML option for the select field.
     *
     * @return string The rendered HTML for the option
     */
    public function getHtmlOption(FieldTypeData $data): string
    {
        /** @var view-string $viewName */
        $viewName = 'custom-attributes::filament.forms.type-field';

        return view($viewName, [
            'label' => $data->label,
            'icon' => $data->icon,
        ])->render();
    }

    private function selectableTypes(): FieldTypeCollection
    {
        $record = $this->getRecord();

        return CustomAttributesType::toCollection()->selectable($record instanceof CustomAttribute ? $record->type : null);
    }
}
