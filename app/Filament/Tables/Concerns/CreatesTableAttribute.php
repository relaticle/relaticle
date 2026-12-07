<?php

declare(strict_types=1);

namespace App\Filament\Tables\Concerns;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\CustomAttributeDefinitionValidator;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ClosureValidationRule;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Facades\Entities;

trait CreatesTableAttribute
{
    abstract protected function attributeEntity(): CrmEntity;

    abstract protected function attributeCreated(CustomAttribute $field): void;

    public function createTableAttributeAction(): Action
    {
        return $this->attributeAction('createTableAttribute', null, $this->attributeCreated(...));
    }

    /**
     * @param  Closure(CustomAttribute): void  $created
     */
    protected function attributeAction(string $name, ?CustomAttributeType $type, Closure $created): Action
    {
        return Action::make($name)
            ->label(__('filament/panel.tables.views.create_attribute'))
            ->modalHeading(__('filament/panel.tables.views.create_attribute'))
            ->modalWidth('md')
            ->modalSubmitActionLabel(__('filament/panel.tables.views.create_attribute_submit'))
            ->authorize(fn (): bool => $this->canCreateTableAttribute())
            ->mountUsing(fn (Schema $schema): Schema => $schema->fill())
            ->schema(fn (array $arguments): array => $this->tableAttributeFields($type, $this->presetAttributeType($arguments)))
            ->action(fn (array $data, Schema $schema) => $created($this->createTableAttribute($type instanceof CustomAttributeType ? [...$data, 'type' => $type->value] : $data, $schema)));
    }

    protected function canCreateTableAttribute(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::FieldsManage);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function presetAttributeType(array $arguments): ?CustomAttributeType
    {
        $type = $arguments['type'] ?? null;

        return in_array($type, CustomAttributeDefinitionValidator::creatableTypes(), true) ? CustomAttributeType::tryFrom($type) : null;
    }

    /**
     * @return list<Select|TextInput|Repeater>
     */
    private function tableAttributeFields(?CustomAttributeType $type, ?CustomAttributeType $preset = null): array
    {
        return [
            TextInput::make('name')
                ->label(__('filament/panel.tables.views.attribute_name'))
                ->required()
                ->maxLength(CustomAttributeDefinitionValidator::NAME_MAX_LENGTH)
                ->autofocus(),
            Select::make('type')
                ->label(__('filament/panel.tables.views.attribute_type'))
                ->options($this->tableAttributeTypeOptions())
                ->allowHtml()
                ->native(false)
                ->default(($type ?? $preset ?? CustomAttributeType::TEXT)->value)
                ->disabled($type instanceof CustomAttributeType)
                ->required()
                ->selectablePlaceholder(false)
                ->position('bottom')
                ->live(),
            Repeater::make('options')
                ->label(__('filament/panel.tables.views.attribute_options'))
                ->schema([TextInput::make('name')->hiddenLabel()->placeholder(__('filament/panel.tables.views.attribute_option_placeholder'))->required()->maxLength(255)])
                ->addActionLabel(__('filament/panel.tables.views.attribute_add_option'))
                ->minItems(1)
                ->maxItems(CustomAttributeDefinitionValidator::maxOptions())
                ->visible(fn (Get $get): bool => in_array($type->value ?? $get('type'), CreateCustomAttribute::CHOICE_TYPES, true)),
            Select::make('lookup_type')
                ->label(__('filament/panel.tables.views.attribute_lookup'))
                ->options(Entities::getLookupOptions())
                ->native(false)
                ->required()
                ->visible(fn (Get $get): bool => $this->typeRequiresLookup((string) ($type->value ?? $get('type')))),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function tableAttributeTypeOptions(): array
    {
        return array_map(
            fn (array $type): string => $type['icon'] === null ? e($type['label']) : $this->typeOptionHtml($type['icon'], $type['label'])->toHtml(),
            $this->tableAttributeTypes(),
        );
    }

    /**
     * @return array<string, array{label: string, icon: ?string}>
     */
    protected function tableAttributeTypes(): array
    {
        $types = [];

        foreach (CustomAttributeDefinitionValidator::creatableTypes() as $key) {
            $types[$key] = ['label' => CustomAttributesType::getFieldType($key)->label, 'icon' => CustomAttributeType::tryFrom($key)?->icon()];
        }

        return $types;
    }

    private function typeOptionHtml(string $icon, string $label): Htmlable
    {
        return new HtmlString('<span class="flex items-center gap-2">'.svg($icon, 'size-4 shrink-0')->toHtml().'<span>'.e($label).'</span></span>');
    }

    private function typeRequiresLookup(string $type): bool
    {
        return in_array($type, CustomAttributeDefinitionValidator::creatableTypes(), true)
            && CustomAttributesType::getFieldType($type)?->requiresRelationship === true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createTableAttribute(array $data, Schema $schema): CustomAttribute
    {
        try {
            return resolve(CreateCustomAttribute::class)->execute($this->attributeCreator(), [
                ...$this->tableAttributePayload($data),
                'entity_type' => $this->attributeEntity()->value,
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($this->tableAttributeErrors($exception, $schema, $data));
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function tableAttributePayload(array $data): array
    {
        $payload = [
            'name' => $data['name'] ?? '',
            'type' => $data['type'] ?? '',
        ];

        if (filled($data['options'] ?? null)) {
            $payload['options'] = array_values($data['options']);
        }

        if (filled($data['lookup_type'] ?? null)) {
            $payload['lookup_type'] = $data['lookup_type'];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, array<int, string>>
     */
    private function tableAttributeErrors(ValidationException $exception, Schema $schema, array $data): array
    {
        $statePath = $schema->getStatePath();
        $rowKeys = array_keys((array) data_get($schema->getRawState(), 'options', []));
        $failed = $exception->validator->failed();
        $errors = [];

        foreach ($exception->errors() as $key => $messages) {
            [$path, $messages] = $this->tableAttributeError($key, $messages, $failed, $data, $rowKeys);

            $errors["{$statePath}.{$path}"] = [...($errors["{$statePath}.{$path}"] ?? []), ...$messages];
        }

        return $errors;
    }

    /**
     * @param  array<int, string>  $messages
     * @param  array<string, array<string, mixed>>  $failed
     * @param  array<string, mixed>  $data
     * @param  list<int|string>  $rowKeys
     * @return array{0: string, 1: array<int, string>}
     */
    private function tableAttributeError(string $key, array $messages, array $failed, array $data, array $rowKeys): array
    {
        $segments = explode('.', $key);

        return match (true) {
            $key === 'name' && isset($failed['name'][ClosureValidationRule::class]) => ['name', [__('filament/panel.tables.views.attribute_name_taken', ['name' => (string) ($data['name'] ?? '')])]],
            $key === 'entity_type' && isset($failed['entity_type'][ClosureValidationRule::class]) => ['name', [__('filament/panel.tables.views.attribute_limit_reached', ['max' => CustomAttributeDefinitionValidator::maxFields()])]],
            $segments[0] === 'options' && isset($segments[1]) => [$this->tableAttributeOptionPath($segments, $rowKeys), isset($failed[$key]['Distinct']) ? [__('filament/panel.tables.views.attribute_option_repeated')] : $messages],
            in_array($segments[0], ['name', 'type', 'options', 'lookup_type'], true) => [$key, $messages],
            default => ['name', $messages],
        };
    }

    /**
     * @param  list<string>  $segments
     * @param  list<int|string>  $rowKeys
     */
    private function tableAttributeOptionPath(array $segments, array $rowKeys): string
    {
        $segments[1] = (string) ($rowKeys[(int) $segments[1]] ?? $segments[1]);

        return implode('.', $segments);
    }

    protected function notifyTableAttributeAdded(CustomAttribute $field): void
    {
        Notification::make()->success()->title(__('filament/panel.tables.views.attribute_added', ['name' => e($field->name)]))->send();
    }

    private function attributeCreator(): User
    {
        /** @var User */
        return auth()->user();
    }
}
