<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Livewire;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Management\Schemas\FieldForm;
use Relaticle\CustomAttributes\Livewire\Concerns\AuthorizesFieldManagement;
use Relaticle\CustomAttributes\Livewire\Concerns\CreatesCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Support\SettingsMerger;

/**
 * Livewire component for managing custom fields in a flat table layout.
 *
 * Shows ALL fields for the entity type with search, reordering, and inline editing.
 */
final class ManageFieldsTable extends Component implements HasActions, HasForms
{
    use AuthorizesFieldManagement;
    use CreatesCustomFields;
    use InteractsWithActions;
    use InteractsWithForms;

    #[Locked]
    public string $entityType;

    public string $search = '';

    public function mount(): void
    {
        abort_unless(
            Entities::globallyManaged()->contains(fn (EntityConfigurationData $entity): bool => $entity->getAlias() === $this->entityType),
            404,
        );
    }

    /** @return Collection<int, CustomField> */
    #[Computed]
    public function activeFields(): Collection
    {
        return $this->getFieldsQuery()->where('active', true)->get();
    }

    /** @return Collection<int, CustomField> */
    #[Computed]
    public function inactiveFields(): Collection
    {
        return $this->getFieldsQuery()->where('active', false)->get();
    }

    private function getFieldsQuery(): Builder
    {
        return CustomFields::newCustomFieldModel()
            ->newQuery()
            ->withDeactivated()
            ->where('entity_type', $this->entityType)
            ->when($this->search, fn (Builder $q, string $s): Builder => $q->where('name', 'like', sprintf('%%%s%%', $s)))
            ->orderBy('sort_order');
    }

    private function findField(string|int $fieldId): ?CustomField
    {
        return CustomFields::newCustomFieldModel()
            ->newQuery()
            ->withDeactivated()
            ->find($fieldId);
    }

    private function countRecordsHoldingAValue(string|int $fieldId): int
    {
        $field = $this->findField($fieldId);

        if (! $field instanceof CustomField) {
            return 0;
        }

        $column = $field->getValueColumn();

        return $field->values()->getQuery()
            ->whereNotNull($column)
            ->when(in_array($column, ['string_value', 'text_value'], true), fn (Builder $query): Builder => $query->where($column, '!=', ''))
            ->when($column === 'json_value', fn (Builder $query): Builder => $query->whereRaw("json_value::text not in ('[]', 'null')"))
            ->count();
    }

    private function resetFieldsCache(): void
    {
        unset($this->activeFields, $this->inactiveFields);
    }

    public function updateFieldsOrder(array $order): void
    {
        foreach ($order as $index => $id) {
            CustomFields::newCustomFieldModel()
                ->where('id', $id)
                ->update(['sort_order' => $index]);
        }

        $this->resetFieldsCache();
    }

    public function updatedSearch(): void
    {
        $this->resetFieldsCache();
    }

    public function editFieldAction(): Action
    {
        return Action::make('editField')
            ->label(__('filament-actions::edit.single.label'))
            ->modalHeading(__('custom-fields::custom-fields.field.actions.edit_modal_heading'))
            ->icon('heroicon-o-pencil-square')
            ->model(CustomFields::customFieldModel())
            ->record(fn (array $arguments): ?CustomField => $this->findField($arguments['fieldId']))
            ->schema(FieldForm::schema(withOptionsRelationship: true))
            ->fillForm(fn (CustomField $record): array => $record->toArray())
            ->action(function (array $data, CustomField $record): void {
                if (isset($data['settings'])) {
                    $data['settings'] = SettingsMerger::merge($record->settings->toArray(), $data['settings']);
                }

                $record->update(Arr::except($data, ['entity_type']));
                $this->resetFieldsCache();
            })
            ->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
            ->slideOver()
            ->modalWidth(Width::ThreeExtraLarge)
            ->stickyModalFooter();
    }

    public function activateFieldAction(): Action
    {
        return Action::make('activateField')
            ->label(__('custom-fields::custom-fields.field.actions.activate'))
            ->icon('heroicon-o-archive-box')
            ->action(function (array $arguments): void {
                $this->findField($arguments['fieldId'])?->activate();
                $this->resetFieldsCache();
            });
    }

    public function deactivateFieldAction(): Action
    {
        return Action::make('deactivateField')
            ->label(__('custom-fields::custom-fields.field.actions.deactivate'))
            ->icon('heroicon-o-archive-box-x-mark')
            ->action(function (array $arguments): void {
                $field = $this->findField($arguments['fieldId']);
                if ($field?->isSystemDefined() === false) {
                    $field->deactivate();
                }

                $this->resetFieldsCache();
            });
    }

    public function deleteFieldAction(): Action
    {
        return Action::make('deleteField')
            ->label(__('filament-actions::delete.single.label'))
            ->modalHeading(fn (array $arguments): string => __('custom-fields::custom-fields.field.actions.delete_modal_heading', ['name' => $this->findField($arguments['fieldId'])?->name]))
            ->modalDescription(function (array $arguments): string {
                $holders = $this->countRecordsHoldingAValue($arguments['fieldId']);

                return trans_choice('custom-fields::custom-fields.field.actions.delete_modal_description', $holders, ['count' => Number::format($holders)]);
            })
            ->modalSubmitActionLabel(__('custom-fields::custom-fields.field.actions.delete_submit'))
            ->requiresConfirmation()
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->action(function (array $arguments): void {
                $field = $this->findField($arguments['fieldId']);
                if ($field?->isSystemDefined() === false && ! $field->isActive()) {
                    $field->delete();
                }

                $this->resetFieldsCache();
            });
    }

    #[On(['field-created', 'field-deleted', 'fields-reordered'])]
    public function refreshFields(): void
    {
        $this->resetFieldsCache();
    }

    public function createFieldAction(): Action
    {
        return Action::make('createField')
            ->size(Size::Small)
            ->label(__('custom-fields::custom-fields.field.form.add_field'))
            ->icon('heroicon-s-plus')
            ->color('gray')
            ->button()
            ->outlined()
            ->extraAttributes([
                'class' => 'flex justify-center items-center rounded-lg border-gray-300 hover:border-gray-400 border-dashed',
            ])
            ->model(CustomFields::customFieldModel())
            ->schema(FieldForm::schema(withOptionsRelationship: false))
            ->mutateDataUsing(fn (array $data): array => $this->mutateFieldData($data, $this->entityType))
            ->action(function (array $data): void {
                $this->storeField($data);
                $this->resetFieldsCache();
            })
            ->modalSubmitActionLabel(__('filament-actions::create.single.modal.actions.create.label'))
            ->slideOver()
            ->modalWidth(Width::ThreeExtraLarge)
            ->stickyModalFooter();
    }

    public function render(): View
    {
        return view('custom-fields::livewire.manage-fields-table');
    }
}
