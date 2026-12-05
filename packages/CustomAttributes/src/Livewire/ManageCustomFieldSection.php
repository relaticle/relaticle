<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Livewire;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\CustomFieldsPlugin;
use Relaticle\CustomAttributes\Filament\Management\Schemas\FieldForm;
use Relaticle\CustomAttributes\Filament\Management\Schemas\SectionForm;
use Relaticle\CustomAttributes\Livewire\Concerns\AuthorizesFieldManagement;
use Relaticle\CustomAttributes\Livewire\Concerns\CreatesCustomFields;
use Relaticle\CustomAttributes\Livewire\Concerns\ManagesFields;
use Relaticle\CustomAttributes\Models\CustomFieldSection;
use Relaticle\CustomAttributes\Support\SettingsMerger;

final class ManageCustomFieldSection extends Component implements HasActions, HasForms
{
    use AuthorizesFieldManagement;
    use CreatesCustomFields;
    use InteractsWithActions;
    use InteractsWithForms;
    use ManagesFields;

    /** @var ?Closure(CustomFieldSection): ?Closure */
    private static ?Closure $uniqueRuleModifierResolver = null;

    public string $entityType;

    public CustomFieldSection $section;

    public static function resolveUniqueRuleModifierUsing(?Closure $callback): void
    {
        self::$uniqueRuleModifierResolver = $callback;
    }

    public function updateFieldsOrder(int|string $sectionId, array $fields): void
    {
        $model = CustomFields::newCustomFieldModel();

        /*
         * Before the unique key was relaxed to include custom_field_section_id, two fields
         * could never share a code anywhere in the entity type, so a drop target could never
         * already hold a colliding code. Now it can. Check before writing, or the second
         * update() in the loop below throws an unhandled QueryException.
         */
        if ($this->fieldsHaveDuplicateCode($model, $fields)) {
            Notification::make()
                ->danger()
                ->title(__('custom-fields::custom-fields.section.notifications.duplicate_field_code'))
                ->send();

            return;
        }

        foreach ($fields as $index => $field) {
            $model->query()
                ->withDeactivated()
                ->where($model->getKeyName(), $field)
                ->update([
                    'custom_field_section_id' => $sectionId,
                    'sort_order' => $index,
                ]);
        }

        // Broadcast to all section components to refresh their fields
        $this->dispatch('fields-reordered')->to('manage-custom-field-section');
    }

    /**
     * @param  array<int, int|string>  $fieldIds
     */
    private function fieldsHaveDuplicateCode(Model $model, array $fieldIds): bool
    {
        return $model->query()
            ->withDeactivated()
            ->whereIn($model->getKeyName(), $fieldIds)
            ->select('code')
            ->groupBy('code')
            ->havingRaw('count(*) > 1')
            ->exists();
    }

    public function actions(): ?ActionGroup
    {
        if ($this->section->hasSystemDefinedFields()) {
            return null;
        }

        return ActionGroup::make([
            $this->editAction(),
            $this->activateAction(),
            $this->deactivateAction(),
            $this->deleteAction(),
        ])
            ->dropdownPlacement('bottom-end');
    }

    public function editAction(): Action
    {
        $sectionForm = SectionForm::entityType($this->entityType)
            ->scopeVisibilityToSection($this->section);

        if (self::$uniqueRuleModifierResolver instanceof Closure) {
            $modifier = (self::$uniqueRuleModifierResolver)($this->section);

            if ($modifier) {
                $sectionForm->modifyUniqueRuleUsing($modifier);
            }
        }

        return Action::make('edit')
            ->label(__('filament-actions::edit.single.label'))
            ->modalHeading(__('custom-fields::custom-fields.section.actions.edit_modal_heading'))
            ->icon('heroicon-o-pencil-square')
            ->model(CustomFields::sectionModel())
            ->slideOver(false)
            ->record($this->section)
            ->schema($sectionForm->schema())
            ->fillForm($this->section->toArray())
            ->action(function (array $data): bool {
                if ($this->section->hasSystemDefinedFields()) {
                    return false;
                }

                if (isset($data['settings'])) {
                    $data['settings'] = SettingsMerger::merge($this->section->settings->toArray(), $data['settings']);
                }

                return $this->section->update($data);
            })
            ->visible(fn (CustomFieldSection $record): bool => ! $record->hasSystemDefinedFields())
            ->modalWidth(CustomFieldsPlugin::get()->getSectionModalWidth());
    }

    public function activateAction(): Action
    {
        return Action::make('activate')
            ->label(__('custom-fields::custom-fields.section.actions.activate'))
            ->icon('heroicon-o-archive-box')
            ->model(CustomFields::sectionModel())
            ->record($this->section)
            ->visible(fn (CustomFieldSection $record): bool => ! $record->isActive())
            ->action(fn (): bool => $this->section->activate());
    }

    public function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label(__('custom-fields::custom-fields.section.actions.deactivate'))
            ->icon('heroicon-o-archive-box-x-mark')
            ->model(CustomFields::sectionModel())
            ->record($this->section)
            ->visible(fn (CustomFieldSection $record): bool => $record->isActive() && ! $record->hasSystemDefinedFields())
            ->action(fn (): bool => ! $this->section->hasSystemDefinedFields() && $this->section->deactivate());
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->label(__('filament-actions::delete.single.label'))
            ->modalHeading(__('custom-fields::custom-fields.section.actions.delete_modal_heading'))
            ->modalDescription(__('custom-fields::custom-fields.section.actions.delete_modal_description'))
            ->requiresConfirmation()
            ->icon('heroicon-o-trash')
            ->model(CustomFields::sectionModel())
            ->defaultColor('danger')
            ->record($this->section)
            ->visible(fn (CustomFieldSection $record): bool => ! $record->isActive() && ! $record->isSystemDefined())
            ->disabled(fn (CustomFieldSection $record): bool => $record->hasSystemDefinedFields())
            ->tooltip(fn (CustomFieldSection $record): string => $record->hasSystemDefinedFields()
                    ? __('custom-fields::custom-fields.section.form.contains_system_fields_cannot_delete')
                    : ''
            )
            ->action(function (): bool {
                if ($this->section->isSystemDefined()) {
                    $this->addError('system_defined', __('custom-fields::custom-fields.section.form.system_defined_cannot_delete'));

                    return false;
                }

                if ($this->section->hasSystemDefinedFields()) {
                    $this->addError('system_fields', __('custom-fields::custom-fields.section.form.contains_system_fields_cannot_delete'));

                    return false;
                }

                return $this->section->delete() && $this->dispatch('section-deleted');
            });
    }

    public function createFieldAction(): Action
    {
        return Action::make('createField')
            ->size(Size::ExtraSmall)
            ->label(__('custom-fields::custom-fields.field.form.add_field'))
            ->model(CustomFields::customFieldModel())
            ->schema(FieldForm::schema(withOptionsRelationship: false, section: $this->section))
            ->fillForm(['entity_type' => $this->entityType])
            ->mutateDataUsing(fn (array $data): array => $this->mutateFieldData($data, $this->entityType, $this->section->getKey()))
            ->action(fn (array $data) => $this->storeField($data))
            ->modalWidth(Width::ScreenLarge)
            ->slideOver();
    }

    public function render(): View
    {
        return view('custom-fields::livewire.manage-custom-field-section');
    }
}
