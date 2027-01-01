<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Data\EntityLink;
use Relaticle\ImportWizard\Data\MatchableField;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\NumberFormat;
use Relaticle\ImportWizard\Models\Import;

/**
 * Which column fills which attribute. A column names an attribute of the record, or the attribute that finds a linked record.
 */
final class ImportMappingRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(#[OpenedImport] Import $import): array
    {
        $importer = $import->getImporter();
        $fields = $importer->allFields();
        $links = $importer->entityLinks();

        return [
            'columns' => ['present', 'list'],
            'columns.*' => ['array:source,target,entityLink,dateFormat,numberFormat'],
            'columns.*.source' => ['required', 'string', 'distinct', Rule::in($import->headers)],
            'columns.*.entityLink' => ['nullable', 'string', Rule::in(array_keys($links))],
            'columns.*.target' => Rule::forEach(static function (mixed $target, string $attribute, array $data) use ($fields, $links): array {
                $link = $links[$data[str_replace('.target', '.entityLink', $attribute)] ?? ''] ?? null;

                return ['required', 'string', Rule::in($link instanceof EntityLink
                    ? array_map(static fn (MatchableField $matcher): string => $matcher->field, $link->matchableFields)
                    : $fields->pluck('key')->all())];
            }),
            'columns.*.dateFormat' => ['nullable', Rule::enum(DateFormat::class)],
            'columns.*.numberFormat' => ['nullable', Rule::enum(NumberFormat::class)],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->collect('columns')->whereNull('entityLink')->pluck('target')->duplicates()->isNotEmpty()) {
                $validator->errors()->add('columns', __('validation.distinct', ['attribute' => 'target']));
            }
        }];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function columns(): array
    {
        /** @var list<array<string, mixed>> */
        return $this->validated('columns');
    }
}
