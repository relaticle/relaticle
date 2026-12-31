<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Livewire;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Js;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Relaticle\CustomAttributes\Contracts\FieldWriter;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Support\ShortcutFooter;
use Relaticle\CustomAttributes\Filament\Management\Schemas\FieldForm;
use Relaticle\CustomAttributes\Livewire\Concerns\AuthorizesFieldManagement;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeOption;

/**
 * @property-read Collection<int, CustomAttribute> $activeFields
 * @property-read Collection<int, CustomAttribute> $inactiveFields
 */
final class ManageFieldsTable extends Component implements HasActions, HasForms
{
    use AuthorizesFieldManagement;
    use InteractsWithActions;
    use InteractsWithForms;

    #[Locked]
    public string $entityType;

    public string $search = '';

    // A URL with ?action=editField&actionComponent=fields opens a field's edit form, as the column menu's settings item does.
    #[Unexposed]
    public function getDefaultActionUrlIdentifier(): string
    {
        return 'fields';
    }

    public function mount(): void
    {
        abort_unless(
            Entities::globallyManaged()->contains(fn (EntityConfigurationData $entity): bool => $entity->getAlias() === $this->entityType),
            404,
        );
    }

    /** @return Collection<int, CustomAttribute> */
    #[Computed]
    public function activeFields(): Collection
    {
        return $this->getFieldsQuery()->where('active', true)->get();
    }

    /** @return Collection<int, CustomAttribute> */
    #[Computed]
    public function inactiveFields(): Collection
    {
        return $this->getFieldsQuery()->where('active', false)->get();
    }

    private function getFieldsQuery(): Builder
    {
        return CustomAttributes::newCustomAttributeModel()
            ->newQuery()
            ->withDeactivated()
            ->where('entity_type', $this->entityType)
            ->when($this->search, fn (Builder $q, string $s): Builder => $q->where('name', 'like', sprintf('%%%s%%', $s)))
            ->orderBy('sort_order');
    }

    private function findField(string|int $fieldId): ?CustomAttribute
    {
        return $this->activeFields->find($fieldId)
            ?? $this->inactiveFields->find($fieldId)
            ?? CustomAttributes::newCustomAttributeModel()
                ->newQuery()
                ->withDeactivated()
                ->find($fieldId);
    }

    private function countRecordsHoldingAValue(string|int $fieldId): int
    {
        $field = $this->findField($fieldId);

        if (! $field instanceof CustomAttribute) {
            return 0;
        }

        $column = $field->getValueColumn();

        return $field->values()->getQuery()
            ->whereNotNull($column)
            ->when(in_array($column, ['string_value', 'text_value'], true), fn (Builder $query): Builder => $query->where($column, '!=', ''))
            ->when($column === 'json_value', fn (Builder $query): Builder => $query->whereRaw("json_value::text not in ('[]', 'null')"))
            ->count();
    }

    private function writer(): FieldWriter
    {
        return resolve(FieldWriter::class);
    }

    private function writeForm(Schema $schema, Closure $write): void
    {
        try {
            $write();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(Arr::mapWithKeys(
                $exception->errors(),
                // The form keys its options by row, so what is wrong with one stands under the list.
                fn (array $messages, string $key): array => [$schema->getStatePath().'.'.(str_starts_with($key, 'options') ? 'options' : $key) => $messages],
            ));
        }
    }

    /**
     * @param  Closure(CustomAttribute): void  $write
     */
    private function writeOrNotify(string|int $fieldId, Closure $write): bool
    {
        $field = $this->findField($fieldId);

        if (! $field instanceof CustomAttribute) {
            return false;
        }

        try {
            $write($field);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(Arr::first(Arr::flatten($exception->errors())))->send();

            return false;
        }

        return true;
    }

    private function resetFieldsCache(): void
    {
        unset($this->activeFields, $this->inactiveFields);
    }

    public function updateFieldsOrder(array $order): void
    {
        $this->writer()->reorder($this->entityType, array_values(array_filter($order, is_string(...))));

        $this->resetFieldsCache();
    }

    public function moveFieldUpAction(): Action
    {
        return $this->moveAction('moveFieldUp', 'move_up', 'lucide-arrow-up', -1);
    }

    public function moveFieldDownAction(): Action
    {
        return $this->moveAction('moveFieldDown', 'move_down', 'lucide-arrow-down', 1);
    }

    private function moveAction(string $name, string $label, string $icon, int $step): Action
    {
        return Action::make($name)
            ->label(__("custom-attributes::custom-attributes.field.actions.{$label}"))
            ->icon($icon)
            ->extraAttributes(['class' => 'lg:hidden!'])
            ->action(function (array $arguments) use ($step): void {
                $order = $this->activeFields->modelKeys();
                $from = array_search($arguments['fieldId'] ?? null, $order, false);

                if (filled($this->search) || $from === false || ! isset($order[$from + $step])) {
                    return;
                }

                [$order[$from], $order[$from + $step]] = [$order[$from + $step], $order[$from]];

                $this->updateFieldsOrder($order);
            });
    }

    public function updatedSearch(): void
    {
        $this->resetFieldsCache();
        $this->dispatch('fields-search-updated', searching: filled($this->search));
    }

    public function editFieldAction(): Action
    {
        return $this->dialog(Action::make('editField')
            ->label(__('filament-actions::edit.single.label'))
            ->modalHeading(__('custom-attributes::custom-attributes.field.actions.edit_modal_heading'))
            ->icon('lucide-square-pen')
            ->model(CustomAttributes::customAttributeModel())
            ->record(function (array $arguments): CustomAttribute {
                $fieldId = $arguments['fieldId'] ?? null;
                $field = is_string($fieldId) || is_int($fieldId) ? $this->findField($fieldId) : null;

                abort_if(! $field instanceof CustomAttribute || CustomAttributes::locked($field), 403);

                return $field;
            })
            ->schema(FieldForm::schema())
            ->fillForm(function (CustomAttribute $record): array {
                $options = $record->loadMissing('options')->options->map(fn (CustomAttributeOption $option): array => [
                    'id' => (string) $option->getKey(),
                    'was' => $option->name,
                    'name' => $option->name,
                    'settings' => ['color' => $option->settings->color, 'category' => $option->settings->category?->value],
                ])->all();

                return [
                    ...$record->toArray(),
                    'options' => $options,
                    'option_sections' => FieldForm::optionSectionsState($options),
                    'relationship' => FieldForm::relationshipState($record),
                ];
            })
            ->action(function (array $data, CustomAttribute $record, Schema $schema): void {
                $data = FieldForm::withOptionsFromSections([...$data, 'type' => $record->type]);
                $this->writeForm($schema, fn () => $this->writer()->update($record, $data));
                $this->resetFieldsCache();
            })
            ->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
            ->databaseTransaction());
    }

    private function dialog(Action $action): Action
    {
        return ShortcutFooter::apply($action->modalWidth(Width::ThreeExtraLarge)
            ->stickyModalHeader()
            ->stickyModalFooter());
    }

    public function copyFieldIdAction(): Action
    {
        return $this->copyAction('copyFieldId', 'copy_id', fn (CustomAttribute $field): string => (string) $field->getKey());
    }

    public function copyFieldCodeAction(): Action
    {
        return $this->copyAction('copyFieldCode', 'copy_code', fn (CustomAttribute $field): string => (string) $field->code);
    }

    /** @param  Closure(CustomAttribute): string  $value */
    private function copyAction(string $name, string $label, Closure $value): Action
    {
        return Action::make($name)
            ->label(__("custom-attributes::custom-attributes.field.actions.{$label}"))
            ->icon('lucide-copy')
            ->actionJs(function (array $arguments) use ($value): string {
                $field = $this->findField($arguments['fieldId']);

                return sprintf(
                    'navigator.clipboard.writeText(%s).then(() => new FilamentNotification().title(%s).success().send()); close()',
                    Js::from($field instanceof CustomAttribute ? $value($field) : ''),
                    Js::from(__('custom-attributes::custom-attributes.value_menu.copied')),
                );
            });
    }

    public function activateFieldAction(): Action
    {
        return Action::make('activateField')
            ->label(__('custom-attributes::custom-attributes.field.actions.activate'))
            ->icon('lucide-archive-restore')
            ->action(function (array $arguments): void {
                $this->writeOrNotify($arguments['fieldId'], fn (CustomAttribute $field) => $this->writer()->setActive($field, true));
                $this->resetFieldsCache();
            });
    }

    public function deactivateFieldAction(): Action
    {
        return Action::make('deactivateField')
            ->label(__('custom-attributes::custom-attributes.field.actions.deactivate'))
            ->icon('lucide-archive')
            ->action(function (array $arguments): void {
                $this->writeOrNotify($arguments['fieldId'], fn (CustomAttribute $field) => $this->writer()->setActive($field, false));
                $this->resetFieldsCache();
            });
    }

    public function deleteFieldAction(): Action
    {
        return Action::make('deleteField')
            ->label(__('filament-actions::delete.single.label'))
            ->modalHeading(fn (array $arguments): string => __('custom-attributes::custom-attributes.field.actions.delete_modal_heading', ['name' => $this->findField($arguments['fieldId'])?->name]))
            ->modalDescription(function (array $arguments): string {
                $holders = $this->countRecordsHoldingAValue($arguments['fieldId']);

                return trans_choice('custom-attributes::custom-attributes.field.actions.delete_modal_description', $holders, ['count' => Number::format($holders)]);
            })
            ->modalSubmitActionLabel(__('custom-attributes::custom-attributes.field.actions.delete_submit'))
            ->requiresConfirmation()
            ->icon('lucide-trash')
            ->color('danger')
            ->action(function (array $arguments): void {
                if ($this->writeOrNotify($arguments['fieldId'], fn (CustomAttribute $field) => $this->writer()->delete($field))) {
                    $this->dispatch('fields-changed');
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
        return $this->dialog(Action::make('createField')
            ->label(__('custom-attributes::custom-attributes.field.form.add_field'))
            ->icon('lucide-plus')
            ->model(CustomAttributes::customAttributeModel())
            ->schema(FieldForm::schema())
            ->action(function (array $data, Schema $schema): void {
                $data = FieldForm::withOptionsFromSections($data);
                $this->writeForm($schema, fn () => $this->writer()->create($this->entityType, $data));
                $this->resetFieldsCache();
                $this->dispatch('fields-changed');
            })
            ->modalSubmitActionLabel(__('filament-actions::create.single.modal.actions.create.label')));
    }

    public function render(): View
    {
        return view('custom-attributes::livewire.manage-fields-table');
    }
}
