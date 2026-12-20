<?php

declare(strict_types=1);

namespace App\Filament\CustomAttributes;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\CustomAttributes\DeleteCustomAttribute;
use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Actions\CustomAttributes\UpdateCustomAttribute;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\User;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Contracts\FieldWriter;
use Relaticle\CustomAttributes\Models\CustomAttribute as PackageCustomAttribute;
use Relaticle\Enrichment\Data\AutofillSetting;

use function Illuminate\Support\enum_value;

final readonly class ActionsFieldWriter implements FieldWriter
{
    private const array TYPE_SETTINGS = ['currency_code', 'display_type', 'decimal_places'];

    public function __construct(
        private CreateCustomAttribute $createField,
        private UpdateCustomAttribute $updateField,
        private SetCustomAttributeOptions $setOptions,
        private DeleteCustomAttribute $deleteField,
    ) {}

    public function create(string $entityType, array $data): void
    {
        $relationship = $this->relationship($data);

        $this->asForm(fn (): CustomAttribute => $this->createField->execute($this->user(), [
            'entity_type' => $entityType,
            'type' => $data['type'] ?? null,
            'name' => $data['name'] ?? null,
            ...filled($relationship['target_entity_type'] ?? null) ? ['lookup_type' => $relationship['target_entity_type']] : [],
            ...array_filter(['relationship' => Arr::only($relationship, ['allow_multiple', 'cardinality', 'is_symmetric', 'paired_field_name'])]),
            'settings' => $this->settings($data),
            ...isset($data['options']) ? ['options' => array_map(fn (array $option): array => array_filter([
                'name' => $option['name'] ?? '',
                'color' => $option['settings']['color'] ?? null,
                'category' => $option['settings']['category'] ?? null,
            ], filled(...)), array_values($data['options']))] : [],
        ]));
    }

    public function update(PackageCustomAttribute $field, array $data): void
    {
        $field = $this->appField($field);
        $attributes = [
            ...Arr::only($data, ['name']),
            ...array_filter([
                'settings' => $this->settings($data),
                'relationship' => Arr::only($this->relationship($data), ['cardinality', 'allow_multiple', 'keep_first']),
            ]),
        ];

        $this->asForm(function () use ($field, $attributes, $data): void {
            if ($attributes !== []) {
                $field = $this->updateField->execute($this->user(), $field, $attributes);
            }

            if (isset($data['options'])) {
                $this->writeOptions($field->load('options'), array_values($data['options']));
            }
        });
    }

    public function setActive(PackageCustomAttribute $field, bool $active): void
    {
        $this->updateField->execute($this->user(), $this->appField($field), ['active' => $active]);
    }

    public function delete(PackageCustomAttribute $field): void
    {
        $this->deleteField->execute($this->user(), $this->appField($field));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function writeOptions(CustomAttribute $field, array $items): void
    {
        $current = $field->options->keyBy(fn (CustomAttributeOption $option): string => (string) $option->getKey());
        $options = array_map(fn (array $item): array => $this->optionEntry($current->get((string) ($item['id'] ?? '')), $item), $items);
        $removed = $current->keys()->diff(array_column($options, 'id'))->values()->all();

        $unchanged = $removed === []
            && array_map(fn (array $option): ?string => $option['id'] ?? null, $options) === $current->keys()->all()
            && array_all($options, fn (array $option): bool => ! isset($option['color']) && ! array_key_exists('category', $option) && $option['name'] === ($option['was'] ?? null));

        if ($unchanged) {
            return;
        }

        // Removing an option on this page clears it from records, as deleting a board stage does.
        $this->setOptions->execute($this->user(), $field, [
            'options' => $options,
            'removed' => $removed,
            'replacements' => array_fill_keys($removed, null),
        ], capsClears: false);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{id?: string, was?: string, name: string, color?: string, category?: ?string}
     */
    private function optionEntry(?CustomAttributeOption $option, array $item): array
    {
        $name = trim((string) ($item['name'] ?? ''));
        $color = $item['settings']['color'] ?? null;
        $category = filled($item['settings']['category'] ?? null) ? (string) enum_value($item['settings']['category']) : null;

        if (! $option instanceof CustomAttributeOption) {
            return ['name' => $name, ...filled($color) ? ['color' => $color] : [], ...$category !== null ? ['category' => $category] : []];
        }

        // An unchanged color is left out, so one stored before the palette survives a save.
        $recolored = filled($color) && strtolower((string) $color) !== strtolower((string) $option->settings->color);

        return [
            'id' => (string) $option->getKey(),
            'was' => (string) ($item['was'] ?? $option->name),
            'name' => $name,
            ...$recolored ? ['color' => $color] : [],
            ...array_key_exists('category', $item['settings'] ?? []) && $category !== $option->settings->category?->value ? ['category' => $category] : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function relationship(array $data): array
    {
        return is_array($data['relationship'] ?? null) ? $data['relationship'] : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function settings(array $data): array
    {
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];

        return [...Arr::except($settings, 'additional'), ...Arr::only($settings['additional'] ?? [], [...self::TYPE_SETTINGS, AutofillSetting::KEY])];
    }

    private function asForm(Closure $write): void
    {
        try {
            $write();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(Arr::mapWithKeys(
                $exception->errors(),
                fn (array $messages, string $key): array => [$this->formPath($key) => $messages],
            ));
        }
    }

    private function formPath(string $key): string
    {
        $setting = Str::after($key, 'settings.');

        return match (true) {
            in_array($key, ['entity_type', 'code'], true) => 'name',
            $key === 'settings' => 'type',
            str_starts_with($key, 'options') => 'options',
            $key === 'cardinality' => 'relationship.keep_first',
            in_array(Str::before($setting, '.'), [...self::TYPE_SETTINGS, AutofillSetting::KEY], true) => "settings.additional.{$setting}",
            default => $key,
        };
    }

    private function appField(PackageCustomAttribute $field): CustomAttribute
    {
        abort_unless($field instanceof CustomAttribute, 404);

        return $field;
    }

    private function user(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
