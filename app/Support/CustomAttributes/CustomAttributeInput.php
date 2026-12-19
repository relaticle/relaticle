<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Queries\Operand;
use App\Queries\ViewerZone;
use App\Support\ChecklistHtml;
use App\Support\Media\RichContentAttachments;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelMarkdown\MarkdownRenderer;

final readonly class CustomAttributeInput
{
    public function __construct(private CustomAttributeOptionMap $optionMap, private MarkdownRenderer $markdown) {}

    /**
     * @param  array<array-key, mixed>  $customAttributes
     * @param  Collection<string, CustomAttribute>|null  $definitions
     * @return array<array-key, mixed>
     */
    public function normalize(string $workspaceId, string $entityType, array $customAttributes, ?ViewerZone $viewerZone = null, ?Collection $definitions = null, bool $writeReadOnly = false): array
    {
        if ($customAttributes === []) {
            return [];
        }

        $fields = $definitions?->toBase()->only(array_keys($customAttributes)) ?? CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', $entityType)
            ->active()
            ->whereIn('code', array_keys($customAttributes))
            ->with('options')
            ->get()
            ->keyBy('code');

        $optionMap = $this->optionMap->fromFields($fields);
        $normalized = [];

        foreach ($customAttributes as $code => $value) {
            $field = $fields->get($code);

            if ($field instanceof CustomAttribute && $field->settings->read_only && ! $writeReadOnly) {
                $this->fail($field, __('validation.custom_attribute.read_only', ['field' => $field->name]));
            }

            if (! $field instanceof CustomAttribute || $value === null) {
                $normalized[$code] = $value;

                continue;
            }

            $normalized[$code] = $this->normalizeValue($field, $value, $optionMap[(string) $code] ?? ['ids' => [], 'labels' => []], $viewerZone);
        }

        return $normalized;
    }

    /**
     * @param  array{ids: array<string, list<string>>, labels: list<string>}  $entry
     */
    private function normalizeValue(CustomAttribute $field, mixed $value, array $entry, ?ViewerZone $viewerZone): mixed
    {
        return match (CustomAttributeType::from($field->type)) {
            CustomAttributeType::SELECT,
            CustomAttributeType::STATUS,
            CustomAttributeType::RADIO,
            CustomAttributeType::TOGGLE_BUTTONS => $this->singleOption($field, $value, $entry),
            CustomAttributeType::MULTI_SELECT,
            CustomAttributeType::CHECKBOX_LIST => $this->optionList($field, $value, $entry),
            CustomAttributeType::RICH_EDITOR => $this->richText($field, $value),
            CustomAttributeType::DATE_TIME => $this->isBlankString($value) ? null : $this->utcDateTime($field, $value, $viewerZone),
            CustomAttributeType::DATE => $this->isBlankString($value) ? null : $value,
            CustomAttributeType::TEXT,
            CustomAttributeType::NUMBER,
            CustomAttributeType::EMAIL,
            CustomAttributeType::PHONE,
            CustomAttributeType::LINK,
            CustomAttributeType::DOMAIN,
            CustomAttributeType::TEXTAREA,
            CustomAttributeType::CHECKBOX,
            CustomAttributeType::TAGS_INPUT,
            CustomAttributeType::COLOR_PICKER,
            CustomAttributeType::TOGGLE,
            CustomAttributeType::CURRENCY,
            CustomAttributeType::FILE_UPLOAD,
            CustomAttributeType::RECORD,
            CustomAttributeType::RELATIONSHIP => $value,
        };
    }

    /**
     * @param  array{ids: array<string, list<string>>, labels: list<string>}  $entry
     */
    private function singleOption(CustomAttribute $field, mixed $value, array $entry): mixed
    {
        if (! $this->optionMap->translates($field)) {
            return $value;
        }

        if ($this->isBlankString($value)) {
            return null;
        }

        if (! is_string($value) && ! is_int($value)) {
            $this->fail($field, __('validation.custom_attribute.single_option', ['field' => $field->name]));
        }

        return $this->resolveOption($field, (string) $value, $entry);
    }

    /**
     * @param  array{ids: array<string, list<string>>, labels: list<string>}  $entry
     */
    private function optionList(CustomAttribute $field, mixed $value, array $entry): mixed
    {
        if (! $this->optionMap->translates($field)) {
            return $value;
        }

        if ($this->isBlankString($value)) {
            return null;
        }

        if (! is_array($value)) {
            $this->fail($field, __('validation.custom_attribute.option_list', ['field' => $field->name]));
        }

        return array_values(array_map(
            function (mixed $item) use ($field, $entry): string {
                if (! is_string($item) && ! is_int($item)) {
                    $this->fail($field, __('validation.custom_attribute.option_list', ['field' => $field->name]));
                }

                return $this->resolveOption($field, (string) $item, $entry);
            },
            $value,
        ));
    }

    /**
     * @param  array{ids: array<string, list<string>>, labels: list<string>}  $entry
     */
    private function resolveOption(CustomAttribute $field, string $value, array $entry): string
    {
        $id = $this->optionMap->idFor($entry, $value);

        if ($id !== null) {
            return $id;
        }

        if ($this->optionMap->isAmbiguous($entry, $value)) {
            $this->fail($field, __('validation.custom_attribute.ambiguous_option', ['field' => $field->name, 'value' => $value]));
        }

        $this->fail($field, __('validation.custom_attribute.unknown_option', [
            'field' => $field->name,
            'value' => $value,
            'labels' => implode(', ', $entry['labels']),
        ]));
    }

    private function richText(CustomAttribute $field, mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $isHtml = str_starts_with(ltrim($value), '<');
        $html = $isHtml ? $value : $this->markdown->toHtml($value);

        if ($field->holdsChecklists()) {
            $html = $isHtml ? ChecklistHtml::normalize($html) : ChecklistHtml::fromMarkdownHtml($html);
        }

        return RichContentAttachments::forWorkspace((string) $field->tenant_id)->canonicalize($html);
    }

    private function utcDateTime(CustomAttribute $field, mixed $value, ?ViewerZone $viewerZone): mixed
    {
        if (! is_string($value) || Validator::make(['value' => $value], ['value' => ['date']])->fails()) {
            return $value;
        }

        if ($viewerZone?->requiresOffset === true && Operand::lacksOffset($value)) {
            $this->fail($field, Operand::offsetRequired($field->code, $value, $viewerZone->name));
        }

        $zone = $viewerZone instanceof ViewerZone && Operand::isBareDate($value) ? $viewerZone->name : null;

        return Date::parse($value, $zone)->utc()->toDateTimeString();
    }

    private function isBlankString(mixed $value): bool
    {
        return is_string($value) && blank($value);
    }

    private function fail(CustomAttribute $field, string $message): never
    {
        throw ValidationException::withMessages(["custom_attributes.{$field->code}" => $message]);
    }
}
